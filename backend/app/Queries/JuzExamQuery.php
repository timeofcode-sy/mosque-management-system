<?php

namespace App\Queries;

use App\Models\Institute;
use App\Models\JuzExam;
use App\Models\Student;
use App\Support\ArabicSearch;
use App\Support\SabrSettings;
use App\Support\TeacherCircles;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * سجلُّ السبر كما يقرؤه كلُّ سطح: الأستاذُ لطلاب حلقاته، والطالبُ ووليُّ أمره لسجلّه وحده،
 * والإدارةُ في التطبيق واللوحة للمعهد كلِّه — الأحدثُ أولاً، وبعقدٍ واحد للصفّ.
 *
 * والنجاحُ يُحكم بعلامة المعهد الحالية لا بعلامة يوم السبر ([SabrSettings]).
 */
class JuzExamQuery
{
    public const STUDENT_LIMIT = 200;

    public const RECENT_LIMIT = 50;

    /**
     * سجلُّ طالبٍ بعينه — ما يقرؤه هو ووليُّ أمره.
     *
     * @return array{data: array<int, array<string, mixed>>, pass_mark: int}
     */
    public function forStudent(Student $student): array
    {
        return $this->payload(
            JuzExam::query()->where('student_id', $student->id),
            SabrSettings::for($student->institute),
            self::STUDENT_LIMIT,
        );
    }

    /**
     * سجلُّ المعهد: أحدثُ ما سُبر فيه، أو سجلُّ طالبٍ منه بمعرّفه.
     *
     * @return array{data: array<int, array<string, mixed>>, pass_mark: int}
     */
    public function forInstitute(Institute $institute, string $studentUuid = ''): array
    {
        return $this->payload(
            $this->ofInstitute($institute)
                ->when($studentUuid !== '', fn (Builder $query) => $query->whereHas('student', fn (Builder $query) => $query->where('uuid', $studentUuid))),
            SabrSettings::for($institute),
            $studentUuid === '' ? self::RECENT_LIMIT : self::STUDENT_LIMIT,
        );
    }

    /**
     * صفحةُ «الاختبارات» في اللوحة: بحثٌ باسم الطالب، والحلقة، والجزء، والنتيجة.
     *
     * @param  array{search?: string, circle?: int|string|null, juz?: int|string|null, result?: string, only?: array<int, int>|null}  $filters
     * @return LengthAwarePaginator<int, JuzExam>
     */
    public function paginate(Institute $institute, array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        $search = (string) ($filters['search'] ?? '');
        $circle = (int) ($filters['circle'] ?? 0);
        $juz = (int) ($filters['juz'] ?? 0);
        $passMark = SabrSettings::for($institute)->passMark();

        $query = $this->ofInstitute($institute, $filters['only'] ?? null)
            ->with('student', 'teacher', 'recordedBy', 'courseCircle.circle')
            ->when($circle > 0, fn (Builder $query) => $query->where('course_circle_id', $circle))
            ->when($juz > 0, fn (Builder $query) => $query->where('juz', $juz))
            ->when(($filters['result'] ?? '') === 'passed', fn (Builder $query) => $query->where('score', '>=', $passMark))
            ->when(($filters['result'] ?? '') === 'failed', fn (Builder $query) => $query->where('score', '<', $passMark));

        if (ArabicSearch::words($search) !== []) {
            $students = ArabicSearch::constrain(
                Student::query()->where('institute_id', $institute->id),
                $search,
                ['first_name', 'father_name', 'family_name', 'registration_no'],
            );

            $query->whereIn('student_id', $students->select('id'));
        }

        return $query
            ->orderByDesc('examined_on')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    /**
     * عددُ الاختبارات ومَن نجح منها — رأسُ صفحة اللوحة.
     *
     * @param  array<int, int>|null  $only  حلقاتُ الأستاذ وحدها (TeacherCircles::ids)
     * @return array{total: int, passed: int}
     */
    public function totals(Institute $institute, ?array $only = null): array
    {
        $passMark = SabrSettings::for($institute)->passMark();
        $row = $this->ofInstitute($institute, $only)
            ->toBase()
            ->selectRaw('count(*) as total, sum(case when score >= ? then 1 else 0 end) as passed', [$passMark])
            ->first();

        return ['total' => (int) ($row->total ?? 0), 'passed' => (int) ($row->passed ?? 0)];
    }

    /**
     * عقدُ صفّ السبر في كل نقاط الـAPI.
     *
     * @return array<string, mixed>
     */
    public static function row(JuzExam $exam, SabrSettings $sabr): array
    {
        return [
            'uuid' => $exam->uuid,
            'student_uuid' => $exam->student?->uuid,
            'student_name' => $exam->student?->full_name,
            'juz' => $exam->juz,
            'score' => $exam->score,
            'passed' => $sabr->passed($exam->score),
            'examined_on' => $exam->examined_on?->toDateString(),
            'notes' => $exam->notes,
            // ومن سبره من الإدارة بلا سجلّ أستاذ: اسمُ حسابه.
            'teacher_name' => $exam->teacher?->display_name ?? $exam->recordedBy?->name,
            'circle_name' => $exam->courseCircle?->circle?->name,
        ];
    }

    /**
     * @param  Builder<JuzExam>  $query
     * @return array{data: array<int, array<string, mixed>>, pass_mark: int}
     */
    public function payload(Builder $query, SabrSettings $sabr, int $limit): array
    {
        return [
            'data' => $query
                ->with('student', 'teacher', 'recordedBy', 'courseCircle.circle')
                ->orderByDesc('examined_on')
                ->orderByDesc('id')
                ->limit($limit)
                ->get()
                ->map(fn (JuzExam $exam): array => self::row($exam, $sabr))
                ->values()
                ->all(),
            'pass_mark' => $sabr->passMark(),
        ];
    }

    /**
     * @param  array<int, int>|null  $only
     * @return Builder<JuzExam>
     */
    private function ofInstitute(Institute $institute, ?array $only = null): Builder
    {
        return JuzExam::query()->whereHas('student', fn (Builder $query) => TeacherCircles::constrain($query->where('institute_id', $institute->id), $only));
    }
}
