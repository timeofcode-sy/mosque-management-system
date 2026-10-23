<?php

namespace App\Support;

use App\Actions\BuildStudentCoverageMap;
use App\Enums\CurriculumType;
use App\Enums\RecitationGrade;
use App\Models\CurriculumItem;
use App\Models\Institute;
use App\Models\MemorizationLog;
use App\Models\Student;
use Illuminate\Database\Eloquent\Collection;

/**
 * تسميعُ الحديث والمتون: بنودُه، وما سُمِّع منها، وأين يستأنف الطالب.
 *
 * التسميعُ هنا مدى من أرقام داخل بند واحد — «الأربعون النبوية (1)، من 5 إلى 9» أو
 * «البيقونية، من 1 إلى 10». ويُخزَّن في `memorization_logs` نفسِه: البندُ في
 * `curriculum_item_id`، والرقمان في `from_ayah`/`to_ayah`، والسورتان فارغتان. فكلُّ ما
 * يقرأ التسميعَ القرآني يتخطّاه بـ`whereNotNull('from_surah')` كما يفعل أصلاً، ونقاطُه
 * تُجمع على قسمه بنوع منهجه في StudentPointsQuery دون تغيير.
 *
 * ونظيره في Dart `CurriculumRecitation` داخل `mousqe_core`.
 */
class CurriculumRecitation
{
    /**
     * بنود القسم التي يُسمَّع منها في المعهد: العامّة المزروعة وما أضافه المعهد، الفعّالة وحدها،
     * بترتيب مناهجها ثم ترتيبها داخل المنهج.
     *
     * @return Collection<int, CurriculumItem>
     */
    public static function items(?Institute $institute, CurriculumType $type): Collection
    {
        return CurriculumItem::query()
            ->select('curriculum_items.*')
            ->join('curricula', 'curricula.id', '=', 'curriculum_items.curriculum_id')
            ->where('curricula.type', $type->value)
            ->where('curricula.is_active', true)
            ->where('curriculum_items.is_active', true)
            ->where(fn ($query) => $query->whereNull('curricula.institute_id')->when(
                $institute !== null,
                fn ($query) => $query->orWhere('curricula.institute_id', $institute->id),
            ))
            ->orderBy('curricula.sort_order')
            ->orderBy('curricula.id')
            ->orderBy('curriculum_items.sort_order')
            ->orderBy('curriculum_items.id')
            ->with('curriculum')
            ->get();
    }

    /**
     * آخر تسميع للطالب في القسم — منه يُفتح النموذج حيث وقف.
     */
    public static function lastOf(Student $student, CurriculumType $type): ?MemorizationLog
    {
        return MemorizationLog::query()
            ->where('student_id', $student->id)
            ->whereNull('from_surah')
            ->whereNotNull('to_ayah')
            ->whereHas('curriculumItem.curriculum', fn ($query) => $query->where('type', $type->value))
            ->latest('id')
            ->first();
    }

    /**
     * أين يستأنف الطالب: البندُ الذي لم يُختم من الرقم التالي لآخر ما سمّع، أو البندُ
     * الذي يليه من أوّله إن خُتم. ولا تسميع سابقاً ⇒ أوّلُ بنود القسم.
     *
     * @param  Collection<int, CurriculumItem>  $items
     * @return array{item: ?int, from: int, to: int}
     */
    public static function resume(Collection $items, ?MemorizationLog $last): array
    {
        $first = $items->first();
        $whole = fn (?CurriculumItem $item): array => ['item' => $item?->id, 'from' => 1, 'to' => $item?->unitCount() ?? 1];

        if ($last === null) {
            return $whole($first);
        }

        $index = $items->search(fn (CurriculumItem $item) => $item->id === $last->curriculum_item_id);

        if ($index === false) {
            return $whole($first);
        }

        $current = $items[$index];
        $count = $current->unitCount();

        if ((int) $last->to_ayah < $count) {
            return ['item' => $current->id, 'from' => (int) $last->to_ayah + 1, 'to' => $count];
        }

        return $whole($items[$index + 1] ?? $current);
    }

    /**
     * المدى الذي سمّعه الطالب من البند بأرقامه، مدمَجاً — به يُطرح المكرَّر من النقاط.
     *
     * @return array<int, array{int, int}>
     */
    public static function coverage(Student $student, int $itemId, ?int $excludeLogId = null): array
    {
        $ranges = MemorizationLog::query()
            ->where('student_id', $student->id)
            ->where('curriculum_item_id', $itemId)
            ->whereNull('from_surah')
            ->whereNotNull('from_ayah')
            ->whereNotNull('to_ayah')
            ->when($excludeLogId !== null, fn ($query) => $query->whereKeyNot($excludeLogId))
            ->get(['from_ayah', 'to_ayah'])
            ->map(fn (MemorizationLog $log) => [(int) $log->from_ayah, (int) $log->to_ayah])
            ->all();

        return BuildStudentCoverageMap::merge($ranges);
    }

    /**
     * عددُ ما لم يُسمَّع من قبل في المدى.
     *
     * @param  array<int, array{int, int}>  $coverage
     */
    public static function newUnits(array $coverage, int $from, int $to): int
    {
        $count = $to - $from + 1;

        foreach ($coverage as [$start, $end]) {
            $count -= max(0, min($to, $end) - max($from, $start) + 1);
        }

        return max(0, $count);
    }

    /**
     * نقاط المدى: الجديدُ وحده × نقاط الوحدة في القسم (الحديث أو البيت) × معامل التقدير.
     */
    public static function points(PointsSettings $settings, CurriculumType $type, int $newUnits, ?RecitationGrade $grade): float
    {
        $perUnit = $type === CurriculumType::Hadith ? $settings->hadithPerItem() : $settings->mutunPerBayt();

        return round($newUnits * $perUnit * $settings->gradeMultiplier($grade), 2);
    }
}
