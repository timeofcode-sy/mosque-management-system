<?php

namespace App\Queries;

use App\Models\MemorizationLog;
use App\Models\Student;
use App\Support\Quran;

/**
 * سجلُّ تسميع طالبٍ كما يقرؤه هو ووليُّ أمره: الأحدثُ أولاً، بأسماء السور والتقدير والنقاط —
 * تحت شريط الأجزاء في شاشة الحفظ، بدل نسبةٍ لكل جزء.
 */
class RecitationLogQuery
{
    public const LIMIT = 50;

    /**
     * @return array<int, array<string, mixed>>
     */
    public function forStudent(Student $student, int $limit = self::LIMIT): array
    {
        return MemorizationLog::query()
            ->where('student_id', $student->id)
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->limit($limit)
            ->with('curriculumItem.curriculum')
            ->get()
            ->map(fn (MemorizationLog $log): array => $this->row($log))
            ->all();
    }

    /**
     * صفُّ التسميع. وتسميعُ الحديث والمتون بلا سورة: اسمُ بنده مكانَ اسم السورة ورقماه
     * مكانَ الآيتين — فيقرؤه تطبيقٌ لم يُحدَّث «الأربعون النبوية (1) 5 – 9» لا «—»،
     * ويقرأ المحدَّثُ قسمه من `category`.
     *
     * @return array<string, mixed>
     */
    private function row(MemorizationLog $log): array
    {
        $category = $log->curriculumItem?->recitationType();
        $item = $category === null ? null : $log->curriculumItem->name;

        return [
            'uuid' => $log->uuid,
            'date' => $log->date?->toDateString(),
            'category' => $category?->value ?? 'quran',
            'category_label' => $category?->recitationLabel() ?? 'القرآن',
            'type' => $log->type?->value,
            'type_label' => $category?->recitationLabel() ?? $log->type?->label(),
            'grade' => $log->grade?->value,
            'grade_label' => $log->grade?->label(),
            'from_surah_name' => $item ?? ($log->from_surah === null ? null : Quran::name($log->from_surah)),
            'from_ayah' => $log->from_ayah,
            'to_surah_name' => $item ?? ($log->to_surah === null ? null : Quran::name($log->to_surah)),
            'to_ayah' => $log->to_ayah,
            'lines' => (float) $log->lines,
            'points' => (float) $log->points,
            'notes' => $log->notes,
        ];
    }
}
