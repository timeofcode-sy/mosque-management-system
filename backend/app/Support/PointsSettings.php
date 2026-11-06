<?php

namespace App\Support;

use App\Enums\AttendanceStatus;
use App\Enums\CurriculumType;
use App\Enums\MemorizationType;
use App\Enums\RecitationGrade;
use App\Models\CurriculumItem;
use App\Models\Institute;

/**
 * إعدادات النقاط لمعهد، مقروءة من institutes.settings['points'] بقيم افتراضية.
 *
 * الغلاف يمنع تناثر data_get($institute->settings, 'points.…') في الإجراءات والشاشات،
 * ويجعل تغيير شكل الإعدادات مسألة ملف واحد.
 */
class PointsSettings
{
    /**
     * القيم الافتراضية — تُستعمل حين لا يضبط المعهد شيئاً، وتُملأ بها شاشة الإعدادات.
     *
     * @var array<string, mixed>
     */
    public const DEFAULTS = [
        'teacher_daily_limit' => 100,
        'quran_hifz_per_page' => 10,
        'quran_tilawah_per_page' => 5,
        'hadith_per_item' => 5,
        'mutun_per_bayt' => 1,
        'quran_exam_per_juz' => 20,
        'attendance' => ['present' => 2, 'late' => 1, 'excused' => 0, 'absent' => 0],
        'grade_multiplier' => ['excellent' => 100, 'very_good' => 80, 'good' => 60],
    ];

    /**
     * ما يُمنح أو يُخصم يدوياً: قيمٌ معدودة لا رقمٌ يُكتب، ونظيرُها `PointsPicker.values` في التطبيقات.
     *
     * @var list<int>
     */
    public const AWARD_VALUES = [1, 2, 5, 10, 15, 25];

    /**
     * @param  array<string, mixed>  $values
     */
    private function __construct(private readonly array $values) {}

    public static function for(?Institute $institute): self
    {
        return new self((array) data_get($institute?->settings, 'points', []));
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public static function fromArray(array $values): self
    {
        return new self($values);
    }

    /**
     * ما يوزّعه الأستاذ في اليوم الواحد على طلابه جميعاً — وصفرٌ يعني بلا حدّ.
     */
    public function teacherDailyLimit(): int
    {
        return max(0, (int) $this->value('teacher_daily_limit'));
    }

    /**
     * نقاط صفحة الحفظ (خمسة عشر سطراً). ومعهدٌ ضبط القيمةَ الواحدةَ القديمة (`quran_per_15_lines`)
     * قبل فصل النوعين تبقى قيمتُه للحفظ حتى يحفظ إعداداته من جديد.
     */
    public function quranHifzPerPage(): float
    {
        return (float) (data_get($this->values, 'quran_hifz_per_page')
            ?? data_get($this->values, 'quran_per_15_lines')
            ?? self::DEFAULTS['quran_hifz_per_page']);
    }

    /**
     * نقاط صفحة التلاوة (خمسة عشر سطراً).
     */
    public function quranTilawahPerPage(): float
    {
        return (float) $this->value('quran_tilawah_per_page');
    }

    public function quranPerPage(MemorizationType $type): float
    {
        return $type === MemorizationType::Tilawah ? $this->quranTilawahPerPage() : $this->quranHifzPerPage();
    }

    public function hadithPerItem(): float
    {
        return (float) $this->value('hadith_per_item');
    }

    public function mutunPerBayt(): float
    {
        return (float) $this->value('mutun_per_bayt');
    }

    /**
     * نقاط سبر الجزء القرآني الناجح بعلامةٍ كاملة.
     */
    public function quranExamPerJuz(): float
    {
        return (float) $this->value('quran_exam_per_juz');
    }

    /**
     * نقاط سبر جزء: نقاطُ الجزء مضروبةً في العلامة من مئة، ولا شيء لمن لم يبلغ علامة النجاح.
     * فـ90 من 100 تعطي تسعة أعشارها.
     */
    public function examPoints(int $score, SabrSettings $sabr): float
    {
        if (! $sabr->passed($score)) {
            return 0.0;
        }

        return round($this->quranExamPerJuz() * $score / 100, 2);
    }

    public function attendance(AttendanceStatus $status): float
    {
        return (float) $this->value("attendance.{$status->value}");
    }

    /**
     * معامل التقدير كنسبة من الواحد: «جيد جداً» المخزَّن 80 يعود 0.80.
     */
    public function gradeMultiplier(?RecitationGrade $grade): float
    {
        if ($grade === null) {
            return 1.0;
        }

        return (float) $this->value("grade_multiplier.{$grade->value}") / 100;
    }

    /**
     * نقاط مدى قرآني من أسطره الجديدة — الصيغة الوحيدة في النظام: الصفحةُ خمسة عشر سطراً،
     * ونقاطُها بنوع التسميع (حفظ أو تلاوة)، ثم يضربها معامل التقدير.
     */
    public function quranPoints(float $newLines, ?RecitationGrade $grade, MemorizationType $type = MemorizationType::Hifz): float
    {
        return round($newLines / 15 * $this->quranPerPage($type) * $this->gradeMultiplier($grade), 2);
    }

    /**
     * نقاط إنجاز بند منهج: النسبة × عدّاد البند × معامل النوع.
     *
     * البند بلا عدّاد (بند مخصّص، أو جزء قرآني) يُحسب وحدةً واحدة، فلا يضيع إنجازه
     * لمجرّد أن المشرف لم يملأ عدّاداً.
     */
    public function progressPoints(CurriculumItem $item, int $percent): float
    {
        $type = $item->curriculum?->type;

        [$count, $factor] = match ($type) {
            CurriculumType::Hadith => [(int) ($item->meta['hadiths'] ?? 1), $this->hadithPerItem()],
            CurriculumType::Mutun => [(int) ($item->meta['abyat'] ?? 1), $this->mutunPerBayt()],
            default => [0, 0.0],
        };

        return round($percent / 100 * max(1, $count) * $factor, 2);
    }

    /**
     * الإعدادات كاملةً بعد دمجها بالافتراضيات — تعبّئ بها شاشة المعهد حقولها.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'teacher_daily_limit' => $this->teacherDailyLimit(),
            'quran_hifz_per_page' => $this->quranHifzPerPage(),
            'quran_tilawah_per_page' => $this->quranTilawahPerPage(),
            'hadith_per_item' => $this->hadithPerItem(),
            'mutun_per_bayt' => $this->mutunPerBayt(),
            'quran_exam_per_juz' => $this->quranExamPerJuz(),
            'attendance' => collect(AttendanceStatus::cases())
                ->mapWithKeys(fn (AttendanceStatus $status) => [$status->value => $this->attendance($status)])
                ->all(),
            'grade_multiplier' => collect(RecitationGrade::cases())
                ->mapWithKeys(fn (RecitationGrade $grade) => [$grade->value => $this->gradeMultiplier($grade) * 100])
                ->all(),
        ];
    }

    private function value(string $key): mixed
    {
        return data_get($this->values, $key) ?? data_get(self::DEFAULTS, $key);
    }
}
