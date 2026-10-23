<?php

namespace App\Support;

/**
 * جدول السور: الرقم، والاسم، وعدد الآيات — مرجعٌ ثابت لخريطة تقدّم الحفظ.
 *
 * عدد الآيات هو ما يجعل التغطية الجزئية داخل السورة قابلة للحساب من مدى
 * (from_surah, from_ayah) إلى (to_surah, to_ayah) المسجَّل في memorization_logs.
 */
class Quran
{
    public const TOTAL_AYAHS = 6236;

    /**
     * الاسم وعدد الآيات لكل سورة، مفهرسة برقم السورة.
     *
     * @var array<int, array{name: string, ayahs: int}>
     */
    public const SURAHS = [
        1 => ['name' => 'الفاتحة', 'ayahs' => 7],
        2 => ['name' => 'البقرة', 'ayahs' => 286],
        3 => ['name' => 'آل عمران', 'ayahs' => 200],
        4 => ['name' => 'النساء', 'ayahs' => 176],
        5 => ['name' => 'المائدة', 'ayahs' => 120],
        6 => ['name' => 'الأنعام', 'ayahs' => 165],
        7 => ['name' => 'الأعراف', 'ayahs' => 206],
        8 => ['name' => 'الأنفال', 'ayahs' => 75],
        9 => ['name' => 'التوبة', 'ayahs' => 129],
        10 => ['name' => 'يونس', 'ayahs' => 109],
        11 => ['name' => 'هود', 'ayahs' => 123],
        12 => ['name' => 'يوسف', 'ayahs' => 111],
        13 => ['name' => 'الرعد', 'ayahs' => 43],
        14 => ['name' => 'إبراهيم', 'ayahs' => 52],
        15 => ['name' => 'الحجر', 'ayahs' => 99],
        16 => ['name' => 'النحل', 'ayahs' => 128],
        17 => ['name' => 'الإسراء', 'ayahs' => 111],
        18 => ['name' => 'الكهف', 'ayahs' => 110],
        19 => ['name' => 'مريم', 'ayahs' => 98],
        20 => ['name' => 'طه', 'ayahs' => 135],
        21 => ['name' => 'الأنبياء', 'ayahs' => 112],
        22 => ['name' => 'الحج', 'ayahs' => 78],
        23 => ['name' => 'المؤمنون', 'ayahs' => 118],
        24 => ['name' => 'النور', 'ayahs' => 64],
        25 => ['name' => 'الفرقان', 'ayahs' => 77],
        26 => ['name' => 'الشعراء', 'ayahs' => 227],
        27 => ['name' => 'النمل', 'ayahs' => 93],
        28 => ['name' => 'القصص', 'ayahs' => 88],
        29 => ['name' => 'العنكبوت', 'ayahs' => 69],
        30 => ['name' => 'الروم', 'ayahs' => 60],
        31 => ['name' => 'لقمان', 'ayahs' => 34],
        32 => ['name' => 'السجدة', 'ayahs' => 30],
        33 => ['name' => 'الأحزاب', 'ayahs' => 73],
        34 => ['name' => 'سبأ', 'ayahs' => 54],
        35 => ['name' => 'فاطر', 'ayahs' => 45],
        36 => ['name' => 'يس', 'ayahs' => 83],
        37 => ['name' => 'الصافات', 'ayahs' => 182],
        38 => ['name' => 'ص', 'ayahs' => 88],
        39 => ['name' => 'الزمر', 'ayahs' => 75],
        40 => ['name' => 'غافر', 'ayahs' => 85],
        41 => ['name' => 'فصلت', 'ayahs' => 54],
        42 => ['name' => 'الشورى', 'ayahs' => 53],
        43 => ['name' => 'الزخرف', 'ayahs' => 89],
        44 => ['name' => 'الدخان', 'ayahs' => 59],
        45 => ['name' => 'الجاثية', 'ayahs' => 37],
        46 => ['name' => 'الأحقاف', 'ayahs' => 35],
        47 => ['name' => 'محمد', 'ayahs' => 38],
        48 => ['name' => 'الفتح', 'ayahs' => 29],
        49 => ['name' => 'الحجرات', 'ayahs' => 18],
        50 => ['name' => 'ق', 'ayahs' => 45],
        51 => ['name' => 'الذاريات', 'ayahs' => 60],
        52 => ['name' => 'الطور', 'ayahs' => 49],
        53 => ['name' => 'النجم', 'ayahs' => 62],
        54 => ['name' => 'القمر', 'ayahs' => 55],
        55 => ['name' => 'الرحمن', 'ayahs' => 78],
        56 => ['name' => 'الواقعة', 'ayahs' => 96],
        57 => ['name' => 'الحديد', 'ayahs' => 29],
        58 => ['name' => 'المجادلة', 'ayahs' => 22],
        59 => ['name' => 'الحشر', 'ayahs' => 24],
        60 => ['name' => 'الممتحنة', 'ayahs' => 13],
        61 => ['name' => 'الصف', 'ayahs' => 14],
        62 => ['name' => 'الجمعة', 'ayahs' => 11],
        63 => ['name' => 'المنافقون', 'ayahs' => 11],
        64 => ['name' => 'التغابن', 'ayahs' => 18],
        65 => ['name' => 'الطلاق', 'ayahs' => 12],
        66 => ['name' => 'التحريم', 'ayahs' => 12],
        67 => ['name' => 'الملك', 'ayahs' => 30],
        68 => ['name' => 'القلم', 'ayahs' => 52],
        69 => ['name' => 'الحاقة', 'ayahs' => 52],
        70 => ['name' => 'المعارج', 'ayahs' => 44],
        71 => ['name' => 'نوح', 'ayahs' => 28],
        72 => ['name' => 'الجن', 'ayahs' => 28],
        73 => ['name' => 'المزمل', 'ayahs' => 20],
        74 => ['name' => 'المدثر', 'ayahs' => 56],
        75 => ['name' => 'القيامة', 'ayahs' => 40],
        76 => ['name' => 'الإنسان', 'ayahs' => 31],
        77 => ['name' => 'المرسلات', 'ayahs' => 50],
        78 => ['name' => 'النبأ', 'ayahs' => 40],
        79 => ['name' => 'النازعات', 'ayahs' => 46],
        80 => ['name' => 'عبس', 'ayahs' => 42],
        81 => ['name' => 'التكوير', 'ayahs' => 29],
        82 => ['name' => 'الانفطار', 'ayahs' => 19],
        83 => ['name' => 'المطففين', 'ayahs' => 36],
        84 => ['name' => 'الانشقاق', 'ayahs' => 25],
        85 => ['name' => 'البروج', 'ayahs' => 22],
        86 => ['name' => 'الطارق', 'ayahs' => 17],
        87 => ['name' => 'الأعلى', 'ayahs' => 19],
        88 => ['name' => 'الغاشية', 'ayahs' => 26],
        89 => ['name' => 'الفجر', 'ayahs' => 30],
        90 => ['name' => 'البلد', 'ayahs' => 20],
        91 => ['name' => 'الشمس', 'ayahs' => 15],
        92 => ['name' => 'الليل', 'ayahs' => 21],
        93 => ['name' => 'الضحى', 'ayahs' => 11],
        94 => ['name' => 'الشرح', 'ayahs' => 8],
        95 => ['name' => 'التين', 'ayahs' => 8],
        96 => ['name' => 'العلق', 'ayahs' => 19],
        97 => ['name' => 'القدر', 'ayahs' => 5],
        98 => ['name' => 'البينة', 'ayahs' => 8],
        99 => ['name' => 'الزلزلة', 'ayahs' => 8],
        100 => ['name' => 'العاديات', 'ayahs' => 11],
        101 => ['name' => 'القارعة', 'ayahs' => 11],
        102 => ['name' => 'التكاثر', 'ayahs' => 8],
        103 => ['name' => 'العصر', 'ayahs' => 3],
        104 => ['name' => 'الهمزة', 'ayahs' => 9],
        105 => ['name' => 'الفيل', 'ayahs' => 5],
        106 => ['name' => 'قريش', 'ayahs' => 4],
        107 => ['name' => 'الماعون', 'ayahs' => 7],
        108 => ['name' => 'الكوثر', 'ayahs' => 3],
        109 => ['name' => 'الكافرون', 'ayahs' => 6],
        110 => ['name' => 'النصر', 'ayahs' => 3],
        111 => ['name' => 'المسد', 'ayahs' => 5],
        112 => ['name' => 'الإخلاص', 'ayahs' => 4],
        113 => ['name' => 'الفلق', 'ayahs' => 5],
        114 => ['name' => 'الناس', 'ayahs' => 6],
    ];

    /**
     * عدد أسطر كل سورة في مصحف المدينة (604 صفحة × 15 سطراً)، شاملاً البسملة دون الترويسة.
     *
     * الجدول مشتقّ حسابياً لا منقول عن مصدر رسمي: توزَّع أسطرُ كل صفحة على السور الواقعة
     * فيها نسبةً إلى آياتها، انطلاقاً من صفحات بداية السور المعروفة. فهو تقدير جيّد للسور
     * الطويلة (تشغل صفحاتها وحدها) وتقريبيّ في قصار المفصّل حيث تتقاسم السورُ الصفحةَ.
     * ولذلك تُجمَّد الأسطر والنقاط في memorization_logs وقت التسجيل: تصحيح الجدول لاحقاً
     * لا يُعيد كتابة تاريخ الطلاب.
     *
     * @var array<int, int>
     */
    public const LINES = [
        1 => 8,
        2 => 713,
        3 => 404,
        4 => 441,
        5 => 325,
        6 => 345,
        7 => 390,
        8 => 150,
        9 => 314,
        10 => 202,
        11 => 212,
        12 => 202,
        13 => 92,
        14 => 103,
        15 => 81,
        16 => 219,
        17 => 174,
        18 => 171,
        19 => 109,
        20 => 146,
        21 => 149,
        22 => 150,
        23 => 120,
        24 => 146,
        25 => 109,
        26 => 150,
        27 => 128,
        28 => 165,
        29 => 122,
        30 => 96,
        31 => 59,
        32 => 45,
        33 => 151,
        34 => 97,
        35 => 86,
        36 => 86,
        37 => 105,
        38 => 79,
        39 => 134,
        40 => 148,
        41 => 90,
        42 => 94,
        43 => 101,
        44 => 44,
        45 => 52,
        46 => 68,
        47 => 61,
        48 => 66,
        49 => 39,
        50 => 41,
        51 => 41,
        52 => 37,
        53 => 39,
        54 => 41,
        55 => 47,
        56 => 49,
        57 => 65,
        58 => 51,
        59 => 53,
        60 => 37,
        61 => 24,
        62 => 21,
        63 => 23,
        64 => 30,
        65 => 31,
        66 => 30,

        // 29

        67 => 35,
        68 => 33,
        69 => 30,
        70 => 26,
        71 => 26,
        72 => 30,
        73 => 22,
        74 => 28,
        75 => 18,
        76 => 28,
        77 => 24,

        // 30

        78 => 22,
        79 => 22,
        80 => 16,
        81 => 14,
        82 => 11,
        83 => 21,
        84 => 14,
        85 => 14,
        86 => 8,
        87 => 10,
        88 => 13,
        89 => 18,
        90 => 11,
        91 => 9,
        92 => 10,
        93 => 7,
        94 => 5,
        95 => 6,
        96 => 9,
        97 => 5,
        98 => 12,
        99 => 7,
        100 => 7,
        101 => 8,
        102 => 6,
        103 => 4,
        104 => 6,
        105 => 5,
        106 => 5,
        107 => 6,
        108 => 4,
        109 => 5,
        110 => 5,
        111 => 5,
        112 => 4,
        113 => 5,
        114 => 6,
    ];

    /**
     * سور كل جزء — سورة تمتدّ على أكثر من جزء تظهر في كل جزء تمرّ به.
     *
     * أدقّ من الاعتماد على curriculum_items.meta.juz الذي يعطي رقم الجزء وحده دون سوره.
     *
     * @var array<int, array<int, int>>
     */
    public const JUZ_SURAHS = [
        1 => [1, 2],
        2 => [2],
        3 => [2, 3],
        4 => [3, 4],
        5 => [4],
        6 => [4, 5],
        7 => [5, 6],
        8 => [6, 7],
        9 => [7, 8],
        10 => [8, 9],
        11 => [9, 10, 11],
        12 => [11, 12],
        13 => [12, 13, 14],
        14 => [15, 16],
        15 => [17, 18],
        16 => [18, 19, 20],
        17 => [21, 22],
        18 => [23, 24, 25],
        19 => [25, 26, 27],
        20 => [27, 28, 29],
        21 => [29, 30, 31, 32, 33],
        22 => [33, 34, 35, 36],
        23 => [36, 37, 38, 39],
        24 => [39, 40, 41],
        25 => [41, 42, 43, 44, 45],
        26 => [46, 47, 48, 49, 50, 51],
        27 => [51, 52, 53, 54, 55, 56, 57],
        28 => [58, 59, 60, 61, 62, 63, 64, 65, 66],
        29 => [67, 68, 69, 70, 71, 72, 73, 74, 75, 76, 77],
        30 => [78, 79, 80, 81, 82, 83, 84, 85, 86, 87, 88, 89, 90, 91, 92, 93, 94, 95, 96, 97, 98, 99, 100, 101, 102, 103, 104, 105, 106, 107, 108, 109, 110, 111, 112, 113, 114],
    ];

    /**
     * أوّل آية في كل جزء [سورة، آية] — مصحف المدينة. تطابق JUZ_SURAHS سورةً بسورة.
     *
     * نهاية الجزء هي الآية السابقة لبداية تاليه (الجزء الأول: الفاتحة 1 ← البقرة 141)،
     * فحدود الثلاثين كلها مشتقّة من هذا الجدول وحده.
     *
     * @var array<int, array{int, int}>
     */
    public const JUZ_STARTS = [
        1 => [1, 1], 2 => [2, 142], 3 => [2, 253], 4 => [3, 93], 5 => [4, 24], 6 => [4, 148],
        7 => [5, 82], 8 => [6, 111], 9 => [7, 88], 10 => [8, 41], 11 => [9, 93], 12 => [11, 6],
        13 => [12, 53], 14 => [15, 1], 15 => [17, 1], 16 => [18, 75], 17 => [21, 1], 18 => [23, 1],
        19 => [25, 21], 20 => [27, 56], 21 => [29, 46], 22 => [33, 31], 23 => [36, 28], 24 => [39, 32],
        25 => [41, 47], 26 => [46, 1], 27 => [51, 31], 28 => [58, 1], 29 => [67, 1], 30 => [78, 1],
    ];

    public static function lines(int $surah): int
    {
        return self::LINES[$surah] ?? 0;
    }

    /**
     * حدّا الجزء: [من سورة، من آية، إلى سورة، إلى آية].
     *
     * @return array{int, int, int, int}
     */
    public static function juzBounds(int $juz): array
    {
        [$fromSurah, $fromAyah] = self::JUZ_STARTS[$juz];

        if ($juz >= 30) {
            return [$fromSurah, $fromAyah, 114, self::ayahs(114)];
        }

        [$nextSurah, $nextAyah] = self::JUZ_STARTS[$juz + 1];

        return $nextAyah > 1
            ? [$fromSurah, $fromAyah, $nextSurah, $nextAyah - 1]
            : [$fromSurah, $fromAyah, $nextSurah - 1, self::ayahs($nextSurah - 1)];
    }

    /**
     * الجزء موزَّعاً على سوره: لكل سورة أوّل آية وآخرها ضمن الجزء.
     *
     * @return array<int, array{int, int}>
     */
    public static function juzSegments(int $juz): array
    {
        return self::segments(...self::juzBounds($juz));
    }

    /**
     * عدد آيات الجزء.
     */
    public static function juzAyahs(int $juz): int
    {
        return array_sum(self::coverage(...self::juzBounds($juz)));
    }

    /**
     * الجزء الذي تقع فيه آية بعينها.
     */
    public static function juzOf(int $surah, int $ayah): int
    {
        $juz = 1;

        foreach (self::JUZ_STARTS as $number => $start) {
            if ([$surah, $ayah] < $start) {
                break;
            }

            $juz = $number;
        }

        return $juz;
    }

    /**
     * وصف حدّي الجزء للعرض: «الفاتحة 1 ← البقرة 141».
     */
    public static function juzLabel(int $juz): string
    {
        [$fromSurah, $fromAyah, $toSurah, $toAyah] = self::juzBounds($juz);

        return self::name($fromSurah).' '.$fromAyah.' ← '.self::name($toSurah).' '.$toAyah;
    }

    /**
     * أسطر السور في جزء واحد — مدخل قائمة السور في نموذج التسميع.
     *
     * @return array<int, int>
     */
    public static function surahsOfJuz(int $juz): array
    {
        return self::JUZ_SURAHS[$juz] ?? [];
    }

    /**
     * سور الجزء ابتداءً من سورةٍ بعينها — مدخل قائمة «إلى سورة»: المدى لا يرجع إلى
     * الوراء ولا يتجاوز نهاية الجزء.
     *
     * @return array<int, int>
     */
    public static function surahsOfJuzFrom(int $juz, int $surah): array
    {
        $surahs = self::surahsOfJuz($juz);
        $start = array_search($surah, $surahs, true);

        return $start === false ? $surahs : array_values(array_slice($surahs, $start));
    }

    /**
     * الجزء الذي يسع السورتين معاً — وإلا فجزء الأولى.
     *
     * تسميعٌ عابرٌ لحدّ الجزء (سُجّل قبل هذا القيد، أو جاء من المزامنة) يُفتح على جزء
     * يراه كاملاً إن وُجد، فلا يُفقد نصفُ مداه لمجرّد أن النموذج فتحه على جزءٍ أضيق.
     */
    public static function juzSpanning(int $fromSurah, int $toSurah): int
    {
        foreach (self::JUZ_SURAHS as $juz => $surahs) {
            if (in_array($fromSurah, $surahs, true) && in_array($toSurah, $surahs, true)) {
                return $juz;
            }
        }

        return self::juzOfSurah($fromSurah);
    }

    /**
     * أوّل جزء تقع فيه السورة — يلزم فتح نموذج التسميع على سجلّ لا جزء مسجّلاً له.
     */
    public static function juzOfSurah(int $surah): int
    {
        foreach (self::JUZ_SURAHS as $juz => $surahs) {
            if (in_array($surah, $surahs, true)) {
                return $juz;
            }
        }

        return 30;
    }

    /**
     * أين يستأنف الطالب بعد آخر تسميع له: الجزء والسورة اللذان يفتح عليهما نموذج التسميع.
     *
     * - السورة لم تُختم ⇒ تبقى هي (والنموذج يقترح تتمتها من أول آية غير مسمَّعة).
     * - السورة خُتمت ⇒ التالية في ترتيب الحفظ. وهو في جزء عمّ من الناس صعوداً إلى النبأ
     *   (ترتيب الحلقات)، وفي غيره على ترتيب المصحف. وإن عبرت التاليةُ حدَّ الجزء انتقل الجزء معها.
     * - لا سورة بعد الأخيرة ⇒ تبقى هي.
     *
     * يطابقها `Quran.resumeAfter` في `mousqe_core`.
     *
     * @return array{juz: int, surah: int}
     */
    public static function resumeAfter(?int $juz, int $toSurah, int $toAyah): array
    {
        $juz = in_array($toSurah, self::surahsOfJuz((int) $juz), true) ? (int) $juz : self::juzOfSurah($toSurah);

        if ($toAyah < self::ayahs($toSurah)) {
            return ['juz' => $juz, 'surah' => $toSurah];
        }

        $next = $toSurah + ($juz === 30 ? -1 : 1);

        if ($next < 1 || $next > 114) {
            return ['juz' => $juz, 'surah' => $toSurah];
        }

        return [
            'juz' => in_array($next, self::surahsOfJuz($juz), true) ? $juz : self::juzOfSurah($next),
            'surah' => $next,
        ];
    }

    /**
     * أسطر مدى جزئي داخل السورة نسبةً وتناسباً: (آيات المدى ÷ آيات السورة) × أسطر السورة.
     *
     * تُبنى فوق coverage() فتصحّ للمدى العابر لعدّة سور، وتعود بمنزلتين عشريتين لتُجمع
     * بدقّة قبل التقريب النهائي.
     */
    public static function linesForRange(int $fromSurah, ?int $fromAyah, int $toSurah, ?int $toAyah): float
    {
        $lines = 0.0;

        foreach (self::coverage($fromSurah, $fromAyah, $toSurah, $toAyah) as $surah => $ayahs) {
            $lines += self::linesOfAyahs($surah, $ayahs);
        }

        return round($lines, 2);
    }

    public static function name(int $surah): string
    {
        return self::SURAHS[$surah]['name'] ?? (string) $surah;
    }

    public static function ayahs(int $surah): int
    {
        return self::SURAHS[$surah]['ayahs'] ?? 0;
    }

    /**
     * المدى موزَّعاً على السور التي يمرّ بها: لكل سورة أوّلُ آية وآخرها ضمن المدى.
     *
     * هذه هي الصورة الكاملة للمدى؛ و coverage() تختصرها إلى عدّادات حين لا يهمّ الموضع.
     *
     * @return array<int, array{int, int}> [رقم السورة => [من آية، إلى آية]]
     */
    public static function segments(int $fromSurah, ?int $fromAyah, int $toSurah, ?int $toAyah): array
    {
        if ($fromSurah > $toSurah) {
            [$fromSurah, $toSurah, $fromAyah, $toAyah] = [$toSurah, $fromSurah, $toAyah, $fromAyah];
        }

        $segments = [];

        for ($surah = max(1, $fromSurah); $surah <= min(114, $toSurah); $surah++) {
            $total = self::ayahs($surah);
            $start = $surah === $fromSurah ? max(1, $fromAyah ?? 1) : 1;
            $end = $surah === $toSurah ? min($total, $toAyah ?? $total) : $total;

            if ($end >= $start) {
                $segments[$surah] = [$start, $end];
            }
        }

        return $segments;
    }

    /**
     * عدد آيات كل سورة مغطّاة بمدى واحد من (from) إلى (to) — المدى قد يعبر عدّة سور.
     *
     * @return array<int, int> عدد الآيات المغطّاة، مفهرس برقم السورة
     */
    public static function coverage(int $fromSurah, ?int $fromAyah, int $toSurah, ?int $toAyah): array
    {
        $covered = [];

        foreach (self::segments($fromSurah, $fromAyah, $toSurah, $toAyah) as $surah => [$start, $end]) {
            $covered[$surah] = $end - $start + 1;
        }

        return $covered;
    }

    /**
     * أسطر عددٍ من الآيات داخل سورة واحدة، نسبةً وتناسباً إلى أسطر السورة كلها.
     */
    public static function linesOfAyahs(int $surah, int $ayahs): float
    {
        $total = self::ayahs($surah);

        return $total > 0 ? round($ayahs / $total * self::lines($surah), 2) : 0.0;
    }
}
