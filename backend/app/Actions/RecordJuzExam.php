<?php

namespace App\Actions;

use App\Enums\CurriculumType;
use App\Enums\ProgressStatus;
use App\Models\CurriculumItem;
use App\Models\JuzExam;
use App\Models\Student;
use App\Models\StudentCurriculumProgress;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * يسجّل سبرَ جزء: صفٌّ في سجلّ السبر يبقى، ثم — إن كان أحدثَ سبرٍ لهذا الجزء — يُعلَّم الجزءُ
 * «محفوظاً» بعلامته في إنجاز الطالب، كما كان يُكتب من ملفّ الطالب في اللوحة.
 *
 * فإعادةُ السبر لا تمحو ما قبلها، وسبرٌ قديمٌ يُسجَّل متأخّراً لا يغلب علامةً أحدث منه.
 */
class RecordJuzExam
{
    public function __construct(private readonly SaveStudentCurriculumProgress $progress) {}

    /**
     * قواعدُ طلب السبر — للأستاذ من تطبيقه، وللإدارة من برنامجها.
     *
     * @return array<string, array<int, string>>
     */
    public static function rules(): array
    {
        return [
            'student_uuid' => ['required', 'uuid'],
            'juz' => ['required', 'integer', 'between:1,30'],
            'score' => ['required', 'integer', 'between:0,100'],
            'examined_on' => ['nullable', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return ['juz' => 'الجزء', 'score' => 'العلامة', 'examined_on' => 'تاريخ السبر'];
    }

    public function handle(
        Student $student,
        int $juz,
        int $score,
        ?string $examinedOn = null,
        ?string $notes = null,
        ?User $actor = null,
    ): JuzExam {
        if ($juz < 1 || $juz > 30) {
            throw new RuntimeException('رقم الجزء بين 1 و30.');
        }

        if ($score < 0 || $score > 100) {
            throw new RuntimeException('علامة السبر بين 0 و100.');
        }

        $item = $this->juzItem($student, $juz)
            ?? throw new RuntimeException('لا يوجد منهج قرآنٍ فيه هذا الجزء.');

        $date = Carbon::parse($examinedOn ?? Carbon::today())->toDateString();

        return DB::transaction(function () use ($student, $item, $juz, $score, $date, $notes, $actor): JuzExam {
            $exam = JuzExam::create([
                'student_id' => $student->id,
                'curriculum_item_id' => $item->id,
                'juz' => $juz,
                'score' => $score,
                'examined_on' => $date,
                'course_circle_id' => $student->activeEnrollment()?->course_circle_id,
                'teacher_id' => $actor?->teacher?->id,
                'recorded_by' => $actor?->id,
                'notes' => blank($notes) ? null : $notes,
            ]);

            $latest = JuzExam::query()
                ->where('student_id', $student->id)
                ->where('juz', $juz)
                ->orderByDesc('examined_on')
                ->orderByDesc('id')
                ->first();

            if ($latest?->is($exam)) {
                $existing = StudentCurriculumProgress::query()
                    ->where('student_id', $student->id)
                    ->where('curriculum_item_id', $item->id)
                    ->first();

                $this->progress->handle($student, $item, [
                    'status' => ProgressStatus::Memorized->value,
                    'score' => $score,
                    'notes' => $existing?->notes,
                ], $actor);
            }

            return $exam;
        });
    }

    /**
     * بندُ الجزء في منهج القرآن: منهجُ المعهد الخاصّ إن وُجد، وإلا العامّ.
     */
    private function juzItem(Student $student, int $juz): ?CurriculumItem
    {
        return CurriculumItem::query()
            ->whereHas('curriculum', fn ($query) => $query
                ->where('type', CurriculumType::Quran)
                ->where(fn ($query) => $query->whereNull('institute_id')->orWhere('institute_id', $student->institute_id)))
            ->with('curriculum')
            ->get()
            ->filter(fn (CurriculumItem $item): bool => $item->juz() === $juz)
            ->sortByDesc(fn (CurriculumItem $item): int => $item->curriculum->institute_id === null ? 0 : 1)
            ->first();
    }
}
