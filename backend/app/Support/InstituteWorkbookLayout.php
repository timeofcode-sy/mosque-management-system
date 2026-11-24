<?php

namespace App\Support;

use App\Actions\ImportInstitute;

/**
 * مصنّفُ المعهد بترتيبٍ يملؤه أهلُ المعهد بأيديهم: ورقةٌ للمعهد (بياناته ثم جدولُ دواماته)، وورقةٌ للأساتذة،
 * ثم **ورقةٌ لكل حلقة** باسمها فيها أستاذُها ودوامُها ثم طلابُها — وورقة «بلا حلقة» لمن لم يُسجَّل بعد.
 *
 * الاستيرادُ (ImportInstitute) يقرأ الترتيبَ الأول القديم: ورقةُ «الحلقات» وورقةُ «الطلاب» بعمود «الحلقة». فهذا
 * الصنفُ مترجمٌ بين الترتيبين لا مستوردٌ ثانٍ: [canonical] يحوّل مصنّفَ الحلقات إلى الترتيب القديم فتمرّ عليه
 * قواعدُ الاستيراد كلُّها كما هي، و[perCircle] يحوّل أوراقَ التصدير إلى مصنّف الحلقات، و[template] نموذجٌ فارغ.
 * والمصنّفُ بالترتيب القديم (مصنّفُ معهد عمر الفاروق مثلاً) يُقرأ كما هو.
 */
class InstituteWorkbookLayout
{
    /** طلابٌ لم يُسجَّلوا في حلقةٍ بعد. */
    public const SHEET_UNASSIGNED = 'بلا حلقة';

    public const SHEET_GUIDE = 'تعليمات';

    /** بنودُ رأس ورقة الحلقة، بترتيبها. */
    private const CIRCLE_KEYS = ['الحلقة', 'الأستاذ', 'الدوام', 'الطاقة', 'مفعّلة', 'الترتيب'];

    /** أعمدةُ الطالب في ورقة الحلقة — ما يكتبه الاستيرادُ في ورقة «الطلاب» إلا «الحلقة» (هي اسمُ الورقة). */
    public const STUDENT_COLUMNS = [
        'المرجع', 'الاسم', 'اسم الأب', 'الكنية', 'الجنس', 'تاريخ الولادة', 'الصف', 'عمل الطالب', 'جوال الطالب', 'العنوان',
        'رمز الأب', 'عمل الأب', 'جوال الأب', 'الأب متوفى', 'رمز الأم', 'اسم الأم', 'كنية الأم', 'عمل الأم', 'جوال الأم',
        'الأجزاء المحفوظة', 'السور المحفوظة', 'محفوظات أخرى', 'ملاحظات',
    ];

    private const SHIFT_COLUMNS = ['الدوام', 'البداية', 'النهاية', 'الترتيب', 'الأيام'];

    /** أوراقٌ ليست حلقات. */
    private const RESERVED = [
        ImportInstitute::SHEET_INSTITUTE, ImportInstitute::SHEET_SHIFTS, ImportInstitute::SHEET_TEACHERS,
        ImportInstitute::SHEET_CIRCLES, ImportInstitute::SHEET_CUSTOM_FIELDS, ImportInstitute::SHEET_STUDENTS,
        self::SHEET_UNASSIGNED, self::SHEET_GUIDE, 'أولياء الأمور', 'الحسابات', 'قرارات',
    ];

    /**
     * مصنّفُ الحلقات ← الترتيبُ الذي يقرؤه الاستيراد. ومصنّفٌ فيه «الحلقات» أو «الطلاب» يعود كما هو.
     *
     * @param  array<string, list<list<?string>>>  $sheets
     * @return array<string, list<list<?string>>>
     */
    public static function canonical(array $sheets): array
    {
        if (isset($sheets[ImportInstitute::SHEET_CIRCLES]) || isset($sheets[ImportInstitute::SHEET_STUDENTS])) {
            return $sheets;
        }

        $canonical = $sheets;

        // ورقةُ المعهد: بنودٌ ثم جدولُ الدوامات تحتها (يبدأ بسطرٍ أوّلُه «الدوام» وفيه «البداية»).
        [$items, $shifts] = self::splitInstituteSheet($sheets[ImportInstitute::SHEET_INSTITUTE] ?? []);
        $canonical[ImportInstitute::SHEET_INSTITUTE] = [['البند', 'القيمة'], ...$items];

        if (! isset($sheets[ImportInstitute::SHEET_SHIFTS])) {
            $canonical[ImportInstitute::SHEET_SHIFTS] = $shifts === [] ? [self::SHIFT_COLUMNS] : $shifts;
        }

        $circles = [array_slice(self::CIRCLE_KEYS, 0, 6)];
        $students = [];

        foreach ($sheets as $name => $rows) {
            $isUnassigned = $name === self::SHEET_UNASSIGNED;

            if (! $isUnassigned && in_array($name, self::RESERVED, true)) {
                continue;
            }

            [$info, $table, $offset] = self::splitCircleSheet($rows);

            if (! $isUnassigned) {
                // اسمُ الحلقة اسمُ الورقة — إلا أن يُكتب في بند «الحلقة» (أسماءُ الأوراق تُقصّ عند 31 حرفاً).
                $circle = trim((string) ($info['الحلقة'] ?? '')) ?: $name;
                $circles[] = array_map(
                    fn (string $key) => $key === 'الحلقة' ? $circle : ($info[$key] ?? null),
                    self::CIRCLE_KEYS,
                );
            }

            foreach ($table as $index => $row) {
                if (array_filter($row, fn (?string $value) => trim((string) $value) !== '') === []) {
                    continue;
                }

                // المرجعُ يظهر في رسائل الأخطاء؛ وبلا مرجعٍ يُكتب موضعُ السطر في ورقته.
                $row['المرجع'] = trim((string) ($row['المرجع'] ?? '')) ?: "«{$name}» سطر ".($offset + $index + 1);
                $row['الحلقة'] = $isUnassigned ? null : $circle;
                $students[] = $row;
            }
        }

        $canonical[ImportInstitute::SHEET_CIRCLES] = $circles;
        $canonical[ImportInstitute::SHEET_STUDENTS] = self::tableOf($students);

        return $canonical;
    }

    /**
     * أوراقُ التصدير (InstituteWorkbookQuery بالترتيب القديم) ← مصنّفُ الحلقات. يُقرأ ثانيةً بـ[canonical].
     *
     * @param  array<string, list<list<string|int|null>>>  $sheets
     * @return array<string, list<list<string|int|null>>>
     */
    public static function perCircle(array $sheets): array
    {
        $out = [];

        $institute = $sheets[ImportInstitute::SHEET_INSTITUTE] ?? [['البند', 'القيمة']];
        $shifts = $sheets[ImportInstitute::SHEET_SHIFTS] ?? [self::SHIFT_COLUMNS];
        $out[ImportInstitute::SHEET_INSTITUTE] = [...$institute, [], ...$shifts];
        $out[ImportInstitute::SHEET_TEACHERS] = $sheets[ImportInstitute::SHEET_TEACHERS] ?? [['الاسم', 'الجوال']];

        if (count($sheets[ImportInstitute::SHEET_CUSTOM_FIELDS] ?? []) > 1) {
            $out[ImportInstitute::SHEET_CUSTOM_FIELDS] = $sheets[ImportInstitute::SHEET_CUSTOM_FIELDS];
        }

        $students = self::rowsOf($sheets[ImportInstitute::SHEET_STUDENTS] ?? []);
        $studentHeaders = array_values(array_filter(
            $sheets[ImportInstitute::SHEET_STUDENTS][0] ?? self::STUDENT_COLUMNS,
            fn ($header) => $header !== 'الحلقة',
        ));

        $sheetName = fn (string $circle) => self::sheetName($circle, array_keys($out));

        foreach (self::rowsOf($sheets[ImportInstitute::SHEET_CIRCLES] ?? []) as $circle) {
            $name = (string) $circle['الحلقة'];
            $mine = array_filter($students, fn (array $student) => ($student['الحلقة'] ?? null) === $name);

            $out[$sheetName($name)] = [
                ...array_map(fn (string $key) => [$key, $circle[$key] ?? null], self::CIRCLE_KEYS),
                [],
                $studentHeaders,
                ...array_map(fn (array $student) => array_map(fn ($header) => $student[$header] ?? null, $studentHeaders), $mine),
            ];
        }

        $unassigned = array_filter($students, fn (array $student) => blank($student['الحلقة'] ?? null));
        $out[self::SHEET_UNASSIGNED] = [
            $studentHeaders,
            ...array_map(fn (array $student) => array_map(fn ($header) => $student[$header] ?? null, $studentHeaders), $unassigned),
        ];

        foreach (['أولياء الأمور', 'الحسابات'] as $extra) {
            if (isset($sheets[$extra])) {
                $out[$extra] = $sheets[$extra];
            }
        }

        return $out;
    }

    /**
     * نموذجٌ فارغ يُرسل إلى المعاهد لتملأه: تعليمات، والمعهد ودواماته، والأساتذة، وورقتا حلقتين مثالاً، و«بلا حلقة».
     *
     * @return array<string, list<list<string|null>>>
     */
    public static function template(): array
    {
        $circleSheet = fn (string $teacher, string $shift) => [
            ['الحلقة', null],
            ['الأستاذ', $teacher],
            ['الدوام', $shift],
            ['الطاقة', '20'],
            ['مفعّلة', 'نعم'],
            ['الترتيب', null],
            [],
            self::STUDENT_COLUMNS,
        ];

        return [
            self::SHEET_GUIDE => self::guide(),
            ImportInstitute::SHEET_INSTITUTE => [
                ['البند', 'القيمة'],
                ['الاسم', null],
                ['الاسم المختصر', null],
                ['الدورة', null],
                ['بداية الدورة', null],
                ['نهاية الدورة', null],
                [],
                self::SHIFT_COLUMNS,
                ['الدوام الصباحي', '08:00', '11:00', '1', 'الأحد، الثلاثاء، الخميس'],
            ],
            ImportInstitute::SHEET_TEACHERS => [['الاسم', 'الجوال']],
            'حلقة 1' => $circleSheet('', 'الدوام الصباحي'),
            'حلقة 2' => $circleSheet('', 'الدوام الصباحي'),
            self::SHEET_UNASSIGNED => [self::STUDENT_COLUMNS],
        ];
    }

    /**
     * السطرُ الذي تبدأ عنده عناوينُ جدول الورقة — يُعرَض عريضاً ويُثبَّت (XlsxWriter).
     *
     * @param  list<list<string|int|null>>  $rows
     */
    public static function headerRow(array $rows): int
    {
        foreach ($rows as $index => $row) {
            $cells = array_map(fn ($cell) => trim((string) $cell), $row);

            if (in_array('الاسم', $cells, true) && in_array('الكنية', $cells, true)) {
                return $index;
            }
        }

        return 0;
    }

    /**
     * خياراتُ الشكل لكل ورقة (XlsxWriter): سطورُ العناوين، وسطورُ البنود، والأعمدةُ المطلوبة، والقوائمُ المنسدلة.
     *
     * @param  array<string, list<list<string|int|null>>>  $sheets
     * @return array<string, array<string, mixed>>
     */
    public static function options(array $sheets, int $pad = 0): array
    {
        $options = [];
        $common = [
            'required' => ['الاسم', 'اسم الأب', 'الكنية', 'الدوام', 'البداية', 'النهاية', 'الأيام'],
            'lists' => ['الجنس' => ['ذكر', 'أنثى'], 'الأب متوفى' => ['نعم'], 'مفعّلة' => ['نعم', 'لا']],
        ];

        foreach ($sheets as $name => $rows) {
            if ($name === self::SHEET_GUIDE) {
                $options[$name] = ['guide' => true];

                continue;
            }

            $headers = [];
            $labels = [];
            $rows = array_values($rows);

            foreach ($rows as $index => $row) {
                $cells = array_map(fn ($cell) => trim((string) $cell), $row);
                $first = $cells[0] ?? '';

                $isTableHeader = (in_array('الاسم', $cells, true) && (in_array('الكنية', $cells, true) || $index === 0))
                    || ($first === 'الدوام' && in_array('البداية', $cells, true))
                    || ($index === 0 && ! in_array($first, self::CIRCLE_KEYS, true));

                if ($isTableHeader) {
                    $headers[] = $index;
                } elseif ($first !== '' && ($headers === [] || ($name === ImportInstitute::SHEET_INSTITUTE && count($headers) === 1))) {
                    // بنودٌ «اسمٌ وقيمة»: رأسُ ورقة الحلقة، وبنودُ ورقة المعهد قبل جدول دواماتها.
                    $labels[] = $index;
                }
            }

            $options[$name] = [...$common, 'headers' => $headers === [] ? [0] : $headers, 'labels' => $labels, 'pad' => $pad];
        }

        return $options;
    }

    /**
     * يكتب المصنّفَ بأوراقه وشكلِها.
     *
     * @param  array<string, list<list<string|int|null>>>  $sheets
     */
    public static function write(string $path, array $sheets, int $pad = 0): void
    {
        XlsxWriter::write($path, $sheets, self::options($sheets, $pad));
    }

    /**
     * @return list<list<string|null>>
     */
    private static function guide(): array
    {
        return [
            ['مصنّف المعهد — نزلاً · نظام إدارة الحلقات'],
            ['املأ هذا المصنّف ببيانات معهدك ثم ارفعه من «الاستيراد والتصدير» في لوحة نزلاً (أو أرسله إلى فريقنا)، فيُستورد دفعةً واحدة: حساباتُ الأساتذة والطلاب وأولياء الأمور تُنشأ تلقائياً.'],
            [''],
            ['1. ورقة «المعهد»'],
            ['اكتب في عمود «القيمة»: اسم المعهد، والاسم المختصر، واسم الدورة، وتاريخَي بدايتها ونهايتها بالصيغة ‪2026-10-01‬.'],
            ['ثم في جدول الدوامات تحتها سطرٌ لكل دوام: اسمه (الدوام المسائي)، والبداية والنهاية بالصيغة ‪16:30‬، والأيام مفصولةً بفاصلة (الأحد، الثلاثاء، الخميس).'],
            [''],
            ['2. ورقة «الأساتذة»'],
            ['سطرٌ لكل أستاذ: الاسم كما يريد أن يظهر، والجوال (‪0933123456‬). يُنشأ لكل أستاذٍ حسابُ دخول.'],
            [''],
            ['3. ورقةٌ لكل حلقة'],
            ['أعد تسمية ورقتَي «حلقة 1» و«حلقة 2» باسمَي حلقتيك، وانسخ الورقة (زرّ الفأرة الأيمن على اسمها ← نقل أو نسخ) لكل حلقةٍ أخرى. اسمُ الورقة هو اسمُ الحلقة.'],
            ['في أعلى الورقة: الأستاذ (كما كُتب في ورقة الأساتذة)، والدوام (كما كُتب في جدول الدوامات)، والطاقة (أقصى عدد للطلاب).'],
            ['ثم سطرٌ لكل طالبٍ تحت العناوين.'],
            [''],
            ['4. ورقة «بلا حلقة»'],
            ['الطلاب الذين لم يُوزَّعوا على حلقةٍ بعد، بالأعمدة نفسها.'],
            [''],
            ['5. أعمدة الطالب'],
            ['الأعمدة النحاسية مطلوبة: الاسم، واسم الأب، والكنية. وما سواها اختياريٌّ يُترك فارغاً إن لم يُعرف.'],
            ['الجنس والأب متوفى: اخترهما من القائمة المنسدلة. التواريخ بالصيغة ‪2015-03-20‬. الجوال كما يُكتب (‪0933123456‬).'],
            ['الأجزاء المحفوظة أرقامٌ مفصولةٌ بفاصلة (‪30، 29‬)، والسور المحفوظة بأسمائها (الكهف، يس).'],
            [''],
            ['6. الإخوة'],
            ['اكتب للإخوة «رمز الأب» نفسه و«رمز الأم» نفسه (مثلاً أ1 و م1)، فيُربطون بوليّ أمرٍ واحد يرى أبناءه كلَّهم بحسابٍ واحد. ورمزٌ مختلف لكل عائلة.'],
            ['تكفي بيانات الأب والأم في سطر أول إخوتهم.'],
            [''],
            ['7. قبل الإرسال'],
            ['لا تغيّر أسماء الأوراق «المعهد» و«الأساتذة» و«بلا حلقة»، ولا عناوين الأعمدة. وهذه الورقة لا تُقرأ.'],
        ];
    }

    /**
     * @param  list<list<?string>>  $rows
     * @return array{0: list<list<?string>>, 1: list<list<?string>>}
     */
    private static function splitInstituteSheet(array $rows): array
    {
        $items = [];
        $shifts = [];
        $inShifts = false;

        foreach ($rows as $index => $row) {
            $first = trim((string) ($row[0] ?? ''));

            if (! $inShifts && $first === 'الدوام' && in_array('البداية', array_map(fn ($cell) => trim((string) $cell), $row), true)) {
                $inShifts = true;
                $shifts[] = $row;

                continue;
            }

            if ($inShifts) {
                $shifts[] = $row;
            } elseif ($index > 0 && $first !== '' && $first !== 'البند') {
                $items[] = [$first, $row[1] ?? null];
            }
        }

        return [$items, $shifts];
    }

    /**
     * رأسُ ورقة الحلقة (بنودُها) وجدولُ طلابها بأسماء أعمدته، وموضعُ سطر العناوين.
     *
     * @param  list<list<?string>>  $rows
     * @return array{0: array<string, ?string>, 1: list<array<string, ?string>>, 2: int}
     */
    private static function splitCircleSheet(array $rows): array
    {
        $headerAt = self::headerRow($rows);
        $info = [];

        foreach (array_slice($rows, 0, $headerAt) as $row) {
            $key = trim((string) ($row[0] ?? ''));

            if (in_array($key, self::CIRCLE_KEYS, true)) {
                $value = trim((string) ($row[1] ?? ''));
                $info[$key] = $value === '' ? null : $value;
            }
        }

        $headers = array_map(fn ($cell) => trim((string) $cell), $rows[$headerAt] ?? []);
        $table = [];

        foreach (array_slice($rows, $headerAt + 1) as $cells) {
            $row = [];

            foreach ($headers as $column => $header) {
                if ($header !== '') {
                    $row[$header] = $cells[$column] ?? null;
                }
            }

            $table[] = $row;
        }

        return [$info, $table, $headerAt + 1];
    }

    /**
     * صفوفٌ بأسماء أعمدتها ← جدولٌ (سطرُ عناوين ثم قيم) باتّحاد الأعمدة كلِّها.
     *
     * @param  list<array<string, ?string>>  $rows
     * @return list<list<?string>>
     */
    private static function tableOf(array $rows): array
    {
        $headers = self::STUDENT_COLUMNS;

        foreach ($rows as $row) {
            foreach (array_keys($row) as $header) {
                if (! in_array($header, $headers, true)) {
                    $headers[] = $header;
                }
            }
        }

        return [$headers, ...array_map(fn (array $row) => array_map(fn (string $header) => $row[$header] ?? null, $headers), $rows)];
    }

    /**
     * جدولٌ ← صفوفٌ بأسماء أعمدتها.
     *
     * @param  list<list<string|int|null>>  $table
     * @return list<array<string, string|int|null>>
     */
    private static function rowsOf(array $table): array
    {
        $headers = array_map(fn ($header) => (string) $header, $table[0] ?? []);

        return array_map(
            fn (array $cells) => array_combine($headers, array_pad(array_slice($cells, 0, count($headers)), count($headers), null)),
            array_slice($table, 1),
        );
    }

    /**
     * اسمُ ورقةٍ صالحٌ في Excel: بلا : \ / ? * [ ]، وحتى 31 حرفاً، ولا يتكرّر ولا يصطدم بورقةٍ محجوزة.
     *
     * @param  list<string>  $taken
     */
    private static function sheetName(string $circle, array $taken): string
    {
        $base = trim(mb_substr(str_replace([':', '\\', '/', '?', '*', '[', ']'], ' ', $circle), 0, 28)) ?: 'حلقة';
        $name = $base;

        for ($n = 2; in_array($name, [...$taken, ...self::RESERVED], true); $n++) {
            $name = "{$base} {$n}";
        }

        return $name;
    }
}
