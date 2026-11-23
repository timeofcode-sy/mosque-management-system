<?php

namespace App\Console\Commands;

use App\Actions\ImportInstitute;
use App\Actions\RefreshJuzProgress;
use App\Concerns\RunsInInstituteFiles;
use App\Enums\PrayerAnchor;
use App\Enums\ProgressStatus;
use App\Models\AbsenceExcuse;
use App\Models\Announcement;
use App\Models\AppInstall;
use App\Models\Attendance;
use App\Models\AttendanceSession;
use App\Models\CircleCumulativeStat;
use App\Models\CircleDailyStat;
use App\Models\Device;
use App\Models\Institute;
use App\Models\JuzExam;
use App\Models\MemorizationLog;
use App\Models\Student;
use App\Models\StudentCurriculumProgress;
use App\Models\StudentPoint;
use App\Models\StudentTrait;
use App\Models\SyncConflict;
use App\Models\SyncDevice;
use App\Models\TeacherAttendance;
use App\Support\InstituteDatabase;
use App\Support\PrayerTimes;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * يمحو نشاطَ التجربة قبل الإطلاق: جلساتُ التفقّد وحضورُها وملاحظاتُها، وتفقّدُ الأساتذة، والتسميعُ
 * والنقاطُ والسبر، وأعذارُ الغياب — ويُبقي الطلابَ والحلقاتِ والمحفوظاتِ المستوردة.
 *
 * بلا `--before` يمحو النشاطَ كلَّه ومعه الإعلاناتُ وصفاتُ الطلاب. وبـ `--before` يمحو ما قبل لحظةٍ
 * بعينها وحده: البيانات اليومية (لا الإعلانات ولا الصفات)، والأجهزةَ التي لم تتصل بعدها، والتعارضات.
 * و`--sunset` يجعل اللحظةَ مغربَ ذلك اليوم بمواقيت النظام — الإطلاقُ كان عند غروب 2026-10-20:
 *
 *   php artisan mousqe:purge-activity --before=2026-10-20 --sunset
 *
 * صفٌّ مؤرَّخٌ بيومٍ قبل يوم اللحظة يُمحى، وصفٌّ من يومها يُمحى إن أُنشئ قبلها: جلسةُ صباحِ يومِ الإطلاق
 * تجربة، وجلسةُ عشائه حقيقية. ولا يُمسّ «الحفظ السابق للالتحاق» الذي يكتبه الاستيراد بتاريخٍ قديم.
 *
 * الحذفُ نهائي (forceDelete) **عبر Eloquent لا استعلامٍ واحد**: كلُّ صفٍّ يُكتب حذفُه في change_log،
 * فتمحوه الأجهزةُ من مخازنها في مزامنتها التالية بدل أن تُبقي نشاطاً لم يعد في الخادم.
 * ثم تُعاد نسبُ الأجزاء من التسميع الباقي، ويُعاد حسابُ إحصاء الحلقات.
 */
class PurgeActivityCommand extends Command
{
    use RunsInInstituteFiles;

    protected $signature = 'mousqe:purge-activity
        {--institute= : معرّف المعهد (uuid)، وإلا فكل المعاهد}
        {--before= : يمحو ما قبل هذه اللحظة وحده (2026-10-20 أو "2026-10-20 18:00")}
        {--sunset : اللحظةُ مغربُ يوم --before بمواقيت النظام}
        {--dry-run : يعرض الأعداد ولا يمحو شيئاً}
        {--force : بلا سؤال تأكيد}';

    protected $description = 'محو نشاط التجربة: الجلسات والتفقّد والتسميع والنقاط وأعذار الغياب والسبر — كلّه أو ما قبل لحظة';

    /**
     * ✅ م.11.2c — في `per_institute` يعمل في ملف معهدٍ واحد يُسمّى صراحةً: محوٌ نهائيٌّ لا يمرّ على المعاهد كلّها.
     */
    public function handle(RefreshJuzProgress $refresh): int
    {
        if (! InstituteDatabase::isPerInstitute()) {
            return $this->purge($refresh);
        }

        if ($this->option('institute') === null) {
            $this->error('في تخطيط per_institute حدّد المعهد: --institute=<uuid>.');

            return self::FAILURE;
        }

        $institute = Institute::query()->where('uuid', $this->option('institute'))->firstOrFail();

        return $this->inInstituteFile($institute, fn (): int => $this->purge($refresh));
    }

    private function purge(RefreshJuzProgress $refresh): int
    {
        $institute = $this->option('institute') === null
            ? null
            : Institute::query()->where('uuid', $this->option('institute'))->firstOrFail();

        $cutoff = $this->cutoff($institute);

        if ($cutoff === false) {
            return self::FAILURE;
        }

        if ($cutoff !== null) {
            $this->info('يُمحى ما قبل: '.$cutoff->format('Y-m-d H:i').' ('.config('app.timezone').')');
        }

        $studentIds = Student::withTrashed()->when($institute, fn (Builder $query) => $query->where('institute_id', $institute->id))->pluck('id');
        $sessionIds = AttendanceSession::withTrashed()
            ->whereHas('courseCircle.circle', fn (Builder $query) => $query->when($institute, fn (Builder $query) => $query->where('institute_id', $institute->id)))
            ->when($cutoff, fn (Builder $query) => $this->dated($query, 'session_date', $cutoff))
            ->pluck('id');

        $targets = $this->targets($studentIds, $sessionIds, $institute, $cutoff);
        $extras = $cutoff === null ? [] : $this->unsyncedTargets($institute, $cutoff);

        $this->table(['ما يُمحى', 'العدد'], collect([...$targets, ...$extras])
            ->map(fn (Builder $query, string $label) => [$label, $query->count()])->values()->all());

        if ($this->option('dry-run')) {
            $this->comment('تجربة: لم يُمحَ شيء.');

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm('يُمحى هذا كلُّه نهائياً من الخادم ومن الأجهزة بعد مزامنتها. متابعة؟')) {
            return self::FAILURE;
        }

        $touched = (clone $targets['التسميع'])->distinct()->pluck('student_id')
            ->merge((clone $targets['السبر'])->distinct()->pluck('student_id'))
            ->unique();

        // السبرُ كتب علامتَه في إنجاز الجزء: صفٌّ أنشأه السبرُ يُمحى، وصفٌّ كان قبله تُرفع عنه العلامة.
        foreach ((clone $targets['السبر'])->get() as $exam) {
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

        DB::transaction(function () use ($targets, $extras, $sessionIds): void {
            foreach ($targets as $query) {
                $query->get()->each(fn (Model $model) => method_exists($model, 'forceDelete') ? $model->forceDelete() : $model->delete());
            }

            // الأجهزةُ والتعارضات لا تُزامَن: تُمحى بلا قيدٍ في change_log.
            foreach ($extras as $query) {
                $query->delete();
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

    /**
     * ما يُمحى ويُزامَن حذفُه، بترتيبٍ يمحو الأبناءَ قبل آبائهم.
     *
     * @param  Collection<int, int>  $studentIds
     * @param  Collection<int, int>  $sessionIds
     * @return array<string, Builder<Model>>
     */
    private function targets(Collection $studentIds, Collection $sessionIds, ?Institute $institute, ?CarbonImmutable $cutoff): array
    {
        $inSessionOr = fn (string $column) => fn (Builder $query) => $query->where(fn (Builder $query) => $query
            ->whereIn('attendance_session_id', $sessionIds)
            ->orWhere(fn (Builder $query) => $this->dated($query, $column, $cutoff)));

        $targets = [
            'نقاط الطلاب' => StudentPoint::withTrashed()->whereIn('student_id', $studentIds)
                ->when($cutoff, $inSessionOr('awarded_on')),
            'التسميع' => MemorizationLog::withTrashed()->whereIn('student_id', $studentIds)
                ->when($cutoff, $inSessionOr('date'))
                ->when($cutoff, fn (Builder $query) => $query->where(fn (Builder $query) => $query
                    ->whereNotNull('attendance_session_id')
                    ->orWhereNull('notes')
                    ->orWhere('notes', '!=', ImportInstitute::PRIOR_MEMORIZATION_NOTE))),
            'السبر' => JuzExam::withTrashed()->whereIn('student_id', $studentIds)
                ->when($cutoff, fn (Builder $query) => $this->dated($query, 'examined_on', $cutoff)),
            'أعذار الغياب' => AbsenceExcuse::withTrashed()->whereIn('student_id', $studentIds)
                ->when($cutoff, fn (Builder $query) => $query->where('created_at', '<', $cutoff)),
            'تفقّد الطلاب وملاحظاته' => Attendance::withTrashed()->whereIn('attendance_session_id', $sessionIds),
            'تفقّد الأساتذة' => TeacherAttendance::withTrashed()->whereIn('attendance_session_id', $sessionIds),
            'جلسات التفقّد' => AttendanceSession::withTrashed()->whereIn('id', $sessionIds),
        ];

        // الإعلاناتُ والصفاتُ ليست نشاطاً يومياً: تُمحى مع النشاط كلِّه لا قبل لحظة.
        if ($cutoff === null) {
            $targets['الإعلانات'] = Announcement::withTrashed()->when($institute, fn (Builder $query) => $query->where('institute_id', $institute->id));
            $targets['صفات الطلاب'] = StudentTrait::query()->whereIn('student_id', $studentIds);
        }

        return $targets;
    }

    /**
     * ما لا يُزامَن: الأجهزةُ التي لم تتصل منذ اللحظة، والتعارضاتُ قبلها.
     *
     * @return array<string, Builder<Model>>
     */
    private function unsyncedTargets(?Institute $institute, CarbonImmutable $cutoff): array
    {
        $before = fn (string ...$columns) => function (Builder $query) use ($columns, $cutoff): void {
            foreach ($columns as $column) {
                $query->where(fn (Builder $query) => $query->whereNull($column)->orWhere($column, '<', $cutoff));
            }
        };

        $targets = [
            'التعارضات' => SyncConflict::query()->where('created_at', '<', $cutoff)
                ->when($institute, fn (Builder $query) => $query->where('institute_id', $institute->id)),
        ];

        // الجهازُ لحسابٍ لا لمعهد: يُمحى حين يُمحى نشاطُ المعاهد كلِّها.
        if ($institute === null) {
            $targets['الأجهزة المزامِنة'] = SyncDevice::query()->where($before('last_pulled_at', 'last_pushed_at', 'updated_at'));
            $targets['أجهزة الإشعارات'] = Device::query()->where($before('last_seen_at', 'updated_at'));
            $targets['تثبيتات التطبيقات'] = AppInstall::query()->where($before('last_checked_at', 'updated_at'));
        }

        return $targets;
    }

    /**
     * يومٌ قبل يوم اللحظة، أو يومُها وقد أُنشئ الصفُّ قبلها.
     */
    private function dated(Builder $query, string $column, ?CarbonImmutable $cutoff): Builder
    {
        $day = $cutoff->toDateString();

        return $query->where(fn (Builder $query) => $query
            ->whereDate($column, '<', $day)
            ->orWhere(fn (Builder $query) => $query->whereDate($column, $day)->where('created_at', '<', $cutoff)));
    }

    private function cutoff(?Institute $institute): CarbonImmutable|false|null
    {
        $before = $this->option('before');

        if ($before === null) {
            if ($this->option('sunset')) {
                $this->error('--sunset يحتاج --before=<اليوم>.');

                return false;
            }

            return null;
        }

        try {
            $moment = CarbonImmutable::parse($before, config('app.timezone'));
        } catch (Throwable) {
            $this->error("تاريخٌ غير مفهوم: {$before}");

            return false;
        }

        if ($this->option('sunset')) {
            $minutes = PrayerTimes::for($institute)->minutesOf(PrayerAnchor::Maghrib, $moment->toDateString());
            $moment = $moment->startOfDay()->addMinutes($minutes);
        }

        return $moment;
    }
}
