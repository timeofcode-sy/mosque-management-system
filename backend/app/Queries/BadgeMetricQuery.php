<?php

namespace App\Queries;

use App\Enums\AttendanceStatus;
use App\Enums\BadgeMetric;
use App\Enums\CurriculumType;
use App\Enums\MemorizationType;
use App\Enums\NotePolarity;
use App\Enums\ProgressStatus;
use App\Models\Attendance;
use App\Models\Institute;
use App\Models\JuzExam;
use App\Models\MemorizationLog;
use App\Models\StudentBadge;
use App\Models\StudentCurriculumProgress;
use App\Support\AttendanceRate;
use Illuminate\Database\Eloquent\Builder;

/**
 * قيمةُ مقياس شارةٍ لطلابٍ كثيرين ضمن مدى تواريخ — م.10.1.
 *
 * استعلامٌ مجمَّع لكل مقياس (groupBy) لا حلقةٌ على الطلاب: أوائلُ أسبوعٍ في معهدٍ بأربعمئة
 * طالب استعلامٌ واحد. والقواعدُ قواعدُ النظام نفسها: الأدبُ من ملاحظات التفقّد كما يقرؤه
 * StudentBehaviorQuery، والنسبةُ من AttendanceRate، والنقاطُ من StudentPointsQuery.
 *
 * الطالبُ الغائبُ عن النتيجة قيمتُه صفر.
 */
class BadgeMetricQuery
{
    public function __construct(
        private readonly StudentPointsQuery $points,
        private readonly LibraryMetricQuery $library,
    ) {}

    /**
     * @param  array<int, int>  $studentIds
     * @return array<int, float>
     */
    public function values(BadgeMetric $metric, array $studentIds, string $from, string $to, Institute $institute): array
    {
        if ($studentIds === []) {
            return [];
        }

        return match ($metric) {
            BadgeMetric::HifzLines => $this->quranLines($studentIds, $from, $to, MemorizationType::Hifz, 'new_lines'),
            BadgeMetric::TilawahLines => $this->quranLines($studentIds, $from, $to, MemorizationType::Tilawah, 'lines'),
            BadgeMetric::Recitations => $this->recitations($studentIds, $from, $to),
            BadgeMetric::JuzMemorized => $this->juzMemorized($studentIds, $from, $to),
            BadgeMetric::JuzExams => $this->juzExams($studentIds, $from, $to),
            BadgeMetric::HadithMemorized => $this->curriculumMemorized($studentIds, $from, $to, CurriculumType::Hadith),
            BadgeMetric::MutunMemorized => $this->curriculumMemorized($studentIds, $from, $to, CurriculumType::Mutun),
            BadgeMetric::Adab => $this->adab($studentIds, $from, $to),
            BadgeMetric::TotalPoints => $this->points->forStudents($studentIds, $from, $to, $institute)
                ->map(fn (array $totals): float => (float) $totals['total'])
                ->all(),
            BadgeMetric::AttendanceRate => $this->attendancePercent($studentIds, $from, $to, onTimeOnly: false),
            BadgeMetric::Punctuality => $this->attendancePercent($studentIds, $from, $to, onTimeOnly: true),
            BadgeMetric::AttendanceStreak => $this->attendanceStreak($studentIds, $from, $to),
            default => $this->library->values($metric, $studentIds, $from, $to),
        };
    }

    /**
     * عددُ الجلسات المحسوبة لكل طالب (ما عدا المأذون) — شرطُ «الحدّ الأدنى للجلسات» في الانتظام،
     * فلا ينال «الحضور الكامل» من حضر جلسةً واحدة.
     *
     * @param  array<int, int>  $studentIds
     * @return array<int, int>
     */
    public function countableSessions(array $studentIds, string $from, string $to): array
    {
        return $this->attendanceRows($studentIds, $from, $to)
            ->where('attendances.status', '!=', AttendanceStatus::Excused->value)
            ->groupBy('attendances.student_id')
            ->selectRaw('attendances.student_id, count(*) as aggregate')
            ->toBase()
            ->pluck('aggregate', 'student_id')
            ->map(fn ($count): int => (int) $count)
            ->all();
    }

    /**
     * @param  array<int, int>  $studentIds
     * @return array<int, float>
     */
    private function quranLines(array $studentIds, string $from, string $to, MemorizationType $type, string $column): array
    {
        return $this->quranLogs($studentIds, $from, $to)
            ->where('memorization_logs.type', $type->value)
            ->groupBy('memorization_logs.student_id')
            ->selectRaw("memorization_logs.student_id, SUM(memorization_logs.$column) as aggregate")
            ->toBase()
            ->pluck('aggregate', 'student_id')
            ->map(fn ($sum): float => (float) $sum)
            ->all();
    }

    /**
     * @param  array<int, int>  $studentIds
     * @return array<int, float>
     */
    private function recitations(array $studentIds, string $from, string $to): array
    {
        return MemorizationLog::query()
            ->whereIn('student_id', $studentIds)
            ->whereBetween('date', [$from, $to])
            ->groupBy('student_id')
            ->selectRaw('student_id, count(*) as aggregate')
            ->toBase()
            ->pluck('aggregate', 'student_id')
            ->map(fn ($count): float => (float) $count)
            ->all();
    }

    /**
     * الأجزاءُ المحفوظة: بنودُ `juz-*` بحالة «محفوظ» أو «متقن» — كما يعدّها JuzProgressQuery.
     *
     * @param  array<int, int>  $studentIds
     * @return array<int, float>
     */
    private function juzMemorized(array $studentIds, string $from, string $to): array
    {
        return $this->memorizedProgress($studentIds, $from, $to)
            ->where('curriculum_items.code', 'like', 'juz-%')
            ->groupBy('student_curriculum_progress.student_id')
            ->selectRaw('student_curriculum_progress.student_id, count(distinct curriculum_items.code) as aggregate')
            ->toBase()
            ->pluck('aggregate', 'student_id')
            ->map(fn ($count): float => (float) $count)
            ->all();
    }

    /**
     * @param  array<int, int>  $studentIds
     * @return array<int, float>
     */
    private function curriculumMemorized(array $studentIds, string $from, string $to, CurriculumType $type): array
    {
        return $this->memorizedProgress($studentIds, $from, $to)
            ->join('curricula', 'curricula.id', '=', 'curriculum_items.curriculum_id')
            ->where('curricula.type', $type->value)
            ->groupBy('student_curriculum_progress.student_id')
            ->selectRaw('student_curriculum_progress.student_id, count(*) as aggregate')
            ->toBase()
            ->pluck('aggregate', 'student_id')
            ->map(fn ($count): float => (float) $count)
            ->all();
    }

    /**
     * @param  array<int, int>  $studentIds
     * @return array<int, float>
     */
    private function juzExams(array $studentIds, string $from, string $to): array
    {
        return JuzExam::query()
            ->whereIn('student_id', $studentIds)
            ->whereBetween('examined_on', [$from, $to])
            ->groupBy('student_id')
            ->selectRaw('student_id, count(distinct juz) as aggregate')
            ->toBase()
            ->pluck('aggregate', 'student_id')
            ->map(fn ($count): float => (float) $count)
            ->all();
    }

    /**
     * الأدب = الثناءُ − التنبيه في ملاحظات التفقّد — مقياسُ «الأدب» في شاشة الإحصائيات نفسُه.
     *
     * @param  array<int, int>  $studentIds
     * @return array<int, float>
     */
    private function adab(array $studentIds, string $from, string $to): array
    {
        $rows = $this->attendanceRows($studentIds, $from, $to)
            ->whereNotNull('attendances.note_polarity')
            ->groupBy('attendances.student_id', 'attendances.note_polarity')
            ->selectRaw('attendances.student_id, attendances.note_polarity, count(*) as aggregate')
            ->toBase()
            ->get();

        $values = [];

        foreach ($rows as $row) {
            $sign = $row->note_polarity === NotePolarity::Negative->value ? -1 : 1;
            $values[(int) $row->student_id] = ($values[(int) $row->student_id] ?? 0.0) + $sign * (int) $row->aggregate;
        }

        return $values;
    }

    /**
     * نسبةُ الحضور (الحاضر والمتأخر) أو نسبةُ الحضور في الوقت (الحاضر وحده) من الجلسات المحسوبة.
     *
     * @param  array<int, int>  $studentIds
     * @return array<int, float>
     */
    private function attendancePercent(array $studentIds, string $from, string $to, bool $onTimeOnly): array
    {
        $rows = $this->attendanceRows($studentIds, $from, $to)
            ->groupBy('attendances.student_id', 'attendances.status')
            ->selectRaw('attendances.student_id, attendances.status, count(*) as aggregate')
            ->toBase()
            ->get();

        $counts = [];

        foreach ($rows as $row) {
            $counts[(int) $row->student_id][(string) $row->status] = (int) $row->aggregate;
        }

        $values = [];

        foreach ($counts as $studentId => $byStatus) {
            $present = $byStatus[AttendanceStatus::Present->value] ?? 0;
            $late = $byStatus[AttendanceStatus::Late->value] ?? 0;
            $excused = $byStatus[AttendanceStatus::Excused->value] ?? 0;

            $values[$studentId] = AttendanceRate::percent(
                $present,
                $onTimeOnly ? 0 : $late,
                $excused,
                array_sum($byStatus),
            );
        }

        return $values;
    }

    /**
     * أطولُ سلسلة حضورٍ متتالٍ (حاضراً أو متأخراً) بترتيب الجلسات. الغيابُ يقطعها، والإذنُ
     * المسبق لا يقطعها ولا يُحسب فيها — كما لا يُحسب على الحلقة في نسبتها.
     *
     * @param  array<int, int>  $studentIds
     * @return array<int, float>
     */
    private function attendanceStreak(array $studentIds, string $from, string $to): array
    {
        $rows = $this->attendanceRows($studentIds, $from, $to)
            ->orderBy('attendance_sessions.session_date')
            ->orderBy('attendance_sessions.id')
            ->toBase()
            ->get(['attendances.student_id', 'attendances.status']);

        $best = [];
        $run = [];

        foreach ($rows as $row) {
            $studentId = (int) $row->student_id;

            $run[$studentId] = match ($row->status) {
                AttendanceStatus::Present->value, AttendanceStatus::Late->value => ($run[$studentId] ?? 0) + 1,
                AttendanceStatus::Absent->value => 0,
                default => $run[$studentId] ?? 0,
            };

            $best[$studentId] = max($best[$studentId] ?? 0, $run[$studentId]);
        }

        return array_map(fn (int $streak): float => (float) $streak, $best);
    }

    /**
     * @param  array<int, int>  $studentIds
     * @return Builder<MemorizationLog>
     */
    private function quranLogs(array $studentIds, string $from, string $to): Builder
    {
        return MemorizationLog::query()
            ->leftJoin('curriculum_items', 'curriculum_items.id', '=', 'memorization_logs.curriculum_item_id')
            ->leftJoin('curricula', 'curricula.id', '=', 'curriculum_items.curriculum_id')
            ->whereIn('memorization_logs.student_id', $studentIds)
            ->whereBetween('memorization_logs.date', [$from, $to])
            ->where(fn (Builder $query) => $query
                ->whereNull('curricula.type')
                ->orWhere('curricula.type', CurriculumType::Quran->value));
    }

    /**
     * بنودٌ بلغت الحفظ أو الإتقان، **وتاريخُ بلوغها** (`achieved_on`) في المدى.
     *
     * والمدى العُمريّ (عتباتُ العمر) لا يقيّد بالتاريخ: بنودٌ قديمة استُوردت بلا تاريخ بلوغ
     * محفوظةٌ وإن لم يُعرف يومُها.
     *
     * @param  array<int, int>  $studentIds
     * @return Builder<StudentCurriculumProgress>
     */
    private function memorizedProgress(array $studentIds, string $from, string $to): Builder
    {
        return StudentCurriculumProgress::query()
            ->join('curriculum_items', 'curriculum_items.id', '=', 'student_curriculum_progress.curriculum_item_id')
            ->whereIn('student_curriculum_progress.student_id', $studentIds)
            ->whereIn('student_curriculum_progress.status', [ProgressStatus::Memorized->value, ProgressStatus::Mastered->value])
            ->when(
                $from > StudentBadge::LIFETIME,
                fn (Builder $query) => $query->whereBetween('student_curriculum_progress.achieved_on', [$from, $to]),
            );
    }

    /**
     * @param  array<int, int>  $studentIds
     * @return Builder<Attendance>
     */
    private function attendanceRows(array $studentIds, string $from, string $to): Builder
    {
        return Attendance::query()
            ->join('attendance_sessions', 'attendance_sessions.id', '=', 'attendances.attendance_session_id')
            ->whereNull('attendance_sessions.deleted_at')
            ->whereIn('attendances.student_id', $studentIds)
            ->whereBetween('attendance_sessions.session_date', [$from, $to]);
    }
}
