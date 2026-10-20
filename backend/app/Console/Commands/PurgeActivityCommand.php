<?php

namespace App\Console\Commands;

use App\Actions\RefreshJuzProgress;
use App\Enums\ProgressStatus;
use App\Models\AbsenceExcuse;
use App\Models\Announcement;
use App\Models\Attendance;
use App\Models\AttendanceSession;
use App\Models\CircleCumulativeStat;
use App\Models\CircleDailyStat;
use App\Models\Institute;
use App\Models\JuzExam;
use App\Models\MemorizationLog;
use App\Models\Student;
use App\Models\StudentCurriculumProgress;
use App\Models\StudentPoint;
use App\Models\StudentTrait;
use App\Models\TeacherAttendance;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * يمحو نشاطَ التجربة قبل الإطلاق: جلساتُ التفقّد وحضورُها وملاحظاتُها، وتفقّدُ الأساتذة، والتسميعُ
 * والنقاطُ والسبر، وأعذارُ الغياب، والإعلانات، وصفاتُ الطلاب — ويُبقي الطلابَ والحلقاتِ والمحفوظاتِ المستوردة.
 *
 * الحذفُ نهائي (forceDelete) **عبر Eloquent لا استعلامٍ واحد**: كلُّ صفٍّ يُكتب حذفُه في change_log،
 * فتمحوه الأجهزةُ من مخازنها في مزامنتها التالية بدل أن تُبقي نشاطاً لم يعد في الخادم.
 * ثم تُعاد نسبُ الأجزاء من التسميع الباقي، ويُعاد حسابُ إحصاء الحلقات.
 */
class PurgeActivityCommand extends Command
{
    protected $signature = 'mousqe:purge-activity
        {--institute= : معرّف المعهد (uuid)، وإلا فكل المعاهد}
        {--force : بلا سؤال تأكيد}';

    protected $description = 'محو نشاط التجربة: الجلسات والتفقّد والتسميع والنقاط والملاحظات وأعذار الغياب والإعلانات والصفات والسبر';

    public function handle(RefreshJuzProgress $refresh): int
    {
        $institute = $this->option('institute') === null
            ? null
            : Institute::query()->where('uuid', $this->option('institute'))->firstOrFail();

        $students = Student::withTrashed()->when($institute, fn (Builder $query) => $query->where('institute_id', $institute->id));
        $studentIds = $students->pluck('id');
        $sessions = AttendanceSession::withTrashed()->whereHas('courseCircle.circle', fn (Builder $query) => $query
            ->when($institute, fn (Builder $query) => $query->where('institute_id', $institute->id)));
        $sessionIds = $sessions->pluck('id');

        $targets = [
            'نقاط الطلاب' => StudentPoint::withTrashed()->whereIn('student_id', $studentIds),
            'التسميع' => MemorizationLog::withTrashed()->whereIn('student_id', $studentIds),
            'السبر' => JuzExam::withTrashed()->whereIn('student_id', $studentIds),
            'الإعلانات' => Announcement::withTrashed()->when($institute, fn (Builder $query) => $query->where('institute_id', $institute->id)),
            'أعذار الغياب' => AbsenceExcuse::withTrashed()->whereIn('student_id', $studentIds),
            'تفقّد الطلاب وملاحظاته' => Attendance::withTrashed()->whereIn('attendance_session_id', $sessionIds),
            'تفقّد الأساتذة' => TeacherAttendance::withTrashed()->whereIn('attendance_session_id', $sessionIds),
            'جلسات التفقّد' => AttendanceSession::withTrashed()->whereIn('id', $sessionIds),
            'صفات الطلاب' => StudentTrait::query()->whereIn('student_id', $studentIds),
        ];

        $this->table(['ما يُمحى', 'العدد'], collect($targets)->map(fn (Builder $query, string $label) => [$label, $query->count()])->values()->all());

        if (! $this->option('force') && ! $this->confirm('يُمحى هذا كلُّه نهائياً من الخادم ومن الأجهزة بعد مزامنتها. متابعة؟')) {
            return self::FAILURE;
        }

        $touched = MemorizationLog::withTrashed()->whereIn('student_id', $studentIds)->distinct()->pluck('student_id')
            ->merge(JuzExam::withTrashed()->whereIn('student_id', $studentIds)->distinct()->pluck('student_id'))
            ->unique();

        // السبرُ كتب علامتَه في إنجاز الجزء: صفٌّ أنشأه السبرُ يُمحى، وصفٌّ كان قبله تُرفع عنه العلامة.
        foreach (JuzExam::withTrashed()->whereIn('student_id', $studentIds)->get() as $exam) {
            $row = StudentCurriculumProgress::query()
                ->where('student_id', $exam->student_id)
                ->where('curriculum_item_id', $exam->curriculum_item_id)
                ->first();

            if ($row === null) {
                continue;
            }

            $row->created_at >= $exam->created_at->copy()->subSecond()
                ? $row->forceDelete()
                : $row->update(['score' => null]);
        }

        DB::transaction(function () use ($targets, $sessionIds): void {
            foreach ($targets as $query) {
                $query->get()->each(fn (Model $model) => method_exists($model, 'forceDelete') ? $model->forceDelete() : $model->delete());
            }

            CircleDailyStat::query()->whereIn('course_circle_id', AttendanceSession::withTrashed()->whereIn('id', $sessionIds)->select('course_circle_id'))->delete();
        });

        // نسبُ الأجزاء كانت من التسميع الممحوّ: تُعاد من الباقي، وما صار «لم يبدأ» لا يبقى صفّاً فارغاً.
        foreach (Student::withTrashed()->whereIn('id', $touched)->get() as $student) {
            $refresh->handle($student);

            StudentCurriculumProgress::query()
                ->where('student_id', $student->id)
                ->where('status', ProgressStatus::NotStarted)
                ->get()
                ->each(fn (StudentCurriculumProgress $row) => $row->forceDelete());
        }

        CircleDailyStat::query()->whereNotIn('course_circle_id', AttendanceSession::query()->select('course_circle_id'))->delete();
        CircleCumulativeStat::query()->whereNotIn('course_circle_id', AttendanceSession::query()->select('course_circle_id'))->delete();
        $this->call('mousqe:recalculate-stats');

        $this->info('مُحي نشاطُ التجربة. تصل الأجهزةَ عمليّاتُ الحذف في مزامنتها التالية.');

        return self::SUCCESS;
    }
}
