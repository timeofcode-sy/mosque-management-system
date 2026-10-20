<?php

namespace App\Support;

use RuntimeException;
use ZipArchive;

/**
 * كاتب xlsx للقيم وحدها، نظيرُ XlsxReader: أوراقٌ من اليمين إلى اليسار، وكلُّ قيمةٍ نصّ — فلا يُسقط Excel الصفرَ من
 * أول الجوال ولا يحوّل التاريخ رقماً.
 *
 * والشكلُ مضبوطٌ ليُملأ باليد: سطرُ العناوين بلون الهوية ومثبَّت، والأعمدةُ المطلوبة بلونٍ آخر، وحدودٌ رفيعة،
 * وعرضُ كل عمودٍ على أطول ما فيه، وارتفاعُ السطور ثابت، وقوائمُ منسدلة لما له قيمٌ محدودة (الجنس، نعم/لا).
 * وكلُّ ذلك من [$options] لكل ورقة؛ وبلا خيارات: السطرُ الأول عناوين — كما كان.
 */
class XlsxWriter
{
    private const MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const RELATIONSHIPS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const PACKAGE = 'http://schemas.openxmlformats.org/package/2006/relationships';

    // الطُّرز في styles.xml بترتيبها (cellXfs).
    private const STYLE_HEADER = 1;

    private const STYLE_TEXT = 2;

    private const STYLE_LABEL = 3;

    private const STYLE_TITLE = 4;

    private const STYLE_GUIDE = 5;

    private const STYLE_REQUIRED = 6;

    private const STYLE_GUIDE_HEAD = 7;

    /** سطورٌ تُعدّ للقوائم المنسدلة تحت سطر العناوين. */
    private const VALIDATED_ROWS = 500;

    /**
     * @param  array<string, list<list<string|int|float|bool|null>>>  $sheets  اسم الورقة ← صفوفها
     * @param  array<string, array{headers?: list<int>, labels?: list<int>, required?: list<string>, lists?: array<string, list<string>>, guide?: bool, pad?: int}>  $options
     *                                                                                                                                                                         لكل ورقة: `headers` سطورُ العناوين (الأول يُثبَّت؛ والافتراضي [0])،
     *                                                                                                                                                                         `labels` سطورُ «بندٍ وقيمته» يُبرز أوّلُ عمودها، `required` عناوينُ الأعمدة المطلوبة،
     *                                                                                                                                                                         `lists` قيمُ القائمة المنسدلة لكل عنوان، `guide` ورقةُ تعليماتٍ (عنوانٌ ثم فقراتٌ ملفوفة)،
     *                                                                                                                                                                         `pad` سطورٌ فارغةٌ بحدودها تحت آخر جدول — نموذجٌ يُملأ
     */
    public static function write(string $path, array $sheets, array $options = []): void
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("تعذّر إنشاء المصنّف: {$path}");
        }

        $entries = $relations = $overrides = '';
        $index = 0;

        foreach ($sheets as $name => $rows) {
            $index++;
            $zip->addFromString("xl/worksheets/sheet{$index}.xml", self::sheet($rows, $options[$name] ?? []));
            $entries .= '<sheet name="'.self::escape(mb_substr($name, 0, 31))."\" sheetId=\"{$index}\" r:id=\"rId{$index}\"/>";
            $relations .= "<Relationship Id=\"rId{$index}\" Type=\"".self::RELATIONSHIPS."/worksheet\" Target=\"worksheets/sheet{$index}.xml\"/>";
            $overrides .= "<Override PartName=\"/xl/worksheets/sheet{$index}.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
        }

        $styles = $index + 1;
        $relations .= "<Relationship Id=\"rId{$styles}\" Type=\"".self::RELATIONSHIPS.'/styles" Target="styles.xml"/>';

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .$overrides.'</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="'.self::PACKAGE.'"><Relationship Id="rId1" Type="'.self::RELATIONSHIPS.'/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="'.self::MAIN.'" xmlns:r="'.self::RELATIONSHIPS."\"><sheets>{$entries}</sheets></workbook>");
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="'.self::PACKAGE."\">{$relations}</Relationships>");
        $zip->addFromString('xl/styles.xml', self::styles());

        $zip->close();
    }

    /**
     * ألوانُ الهوية: أخضرُ الليل للعناوين، ونحاسيٌّ للمطلوب، وضبابٌ لعناوين البنود، وحدٌّ رماديّ رفيع.
     */
    private static function styles(): string
    {
        $font = fn (string $attrs, string $color = 'FF0E2420', int $size = 11): string => "<font>{$attrs}<sz val=\"{$size}\"/><color rgb=\"{$color}\"/><name val=\"Calibri\"/><family val=\"2\"/></font>";
        $fill = fn (string $rgb): string => "<fill><patternFill patternType=\"solid\"><fgColor rgb=\"{$rgb}\"/><bgColor indexed=\"64\"/></patternFill></fill>";
        $side = '<color rgb="FFC9D3CC"/>';
        $center = '<alignment horizontal="center" vertical="center" wrapText="1" readingOrder="2"/>';
        $start = '<alignment horizontal="right" vertical="center" readingOrder="2"/>';
        $wrap = '<alignment horizontal="right" vertical="top" wrapText="1" readingOrder="2"/>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="'.self::MAIN.'">'
            .'<fonts count="6">'
            .$font('')                                       // 0 نصّ
            .$font('<b/>', 'FFFFFFFF')                       // 1 عنوانُ جدول
            .$font('<b/>')                                   // 2 عنوانُ بند / مطلوب
            .$font('<b/>', 'FF134236', 18)                   // 3 عنوانُ التعليمات
            .$font('', 'FF0E2420', 12)                       // 4 فقرةُ تعليمات
            .$font('<b/>', 'FF134236', 13)                   // 5 رأسُ فقرة
            .'</fonts>'
            .'<fills count="5"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            .$fill('FF134236').$fill('FFE6ECE7').$fill('FFD6BC9C').'</fills>'
            ."<borders count=\"2\"><border><left/><right/><top/><bottom/><diagonal/></border><border><left style=\"thin\">{$side}</left><right style=\"thin\">{$side}</right><top style=\"thin\">{$side}</top><bottom style=\"thin\">{$side}</bottom><diagonal/></border></borders>"
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="8">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            ."<xf numFmtId=\"49\" fontId=\"1\" fillId=\"2\" borderId=\"1\" xfId=\"0\" applyFont=\"1\" applyFill=\"1\" applyBorder=\"1\" applyAlignment=\"1\" applyNumberFormat=\"1\">{$center}</xf>"
            ."<xf numFmtId=\"49\" fontId=\"0\" fillId=\"0\" borderId=\"1\" xfId=\"0\" applyBorder=\"1\" applyAlignment=\"1\" applyNumberFormat=\"1\">{$start}</xf>"
            ."<xf numFmtId=\"49\" fontId=\"2\" fillId=\"3\" borderId=\"1\" xfId=\"0\" applyFont=\"1\" applyFill=\"1\" applyBorder=\"1\" applyAlignment=\"1\" applyNumberFormat=\"1\">{$start}</xf>"
            ."<xf numFmtId=\"49\" fontId=\"3\" fillId=\"0\" borderId=\"0\" xfId=\"0\" applyFont=\"1\" applyAlignment=\"1\" applyNumberFormat=\"1\">{$start}</xf>"
            ."<xf numFmtId=\"49\" fontId=\"4\" fillId=\"0\" borderId=\"0\" xfId=\"0\" applyFont=\"1\" applyAlignment=\"1\" applyNumberFormat=\"1\">{$wrap}</xf>"
            ."<xf numFmtId=\"49\" fontId=\"2\" fillId=\"4\" borderId=\"1\" xfId=\"0\" applyFont=\"1\" applyFill=\"1\" applyBorder=\"1\" applyAlignment=\"1\" applyNumberFormat=\"1\">{$center}</xf>"
            ."<xf numFmtId=\"49\" fontId=\"5\" fillId=\"0\" borderId=\"0\" xfId=\"0\" applyFont=\"1\" applyAlignment=\"1\" applyNumberFormat=\"1\">{$wrap}</xf>"
            .'</cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>';
    }

    /**
     * @param  list<list<string|int|float|bool|null>>  $rows
     * @param  array{headers?: list<int>, labels?: list<int>, required?: list<string>, lists?: array<string, list<string>>, guide?: bool, pad?: int}  $options
     */
    private static function sheet(array $rows, array $options): string
    {
        $rows = array_values($rows);

        // نموذجٌ يُملأ: سطورٌ فارغةٌ بعرض آخر جدول، تظهر حدودُها فيُكتب فيها كما في استمارة.
        if (($options['pad'] ?? 0) > 0) {
            $lastHeader = max($options['headers'] ?? [0]);
            $width = count($rows[$lastHeader] ?? [1]);

            for ($pad = 0; $pad < $options['pad']; $pad++) {
                $rows[] = array_fill(0, $width, null);
            }
        }
        $guide = (bool) ($options['guide'] ?? false);
        $headers = $options['headers'] ?? [0];
        $labels = $options['labels'] ?? [];
        $required = $options['required'] ?? [];

        $widths = [];
        $data = '';

        foreach ($rows as $r => $cells) {
            $cells = array_values($cells);
            $isHeader = in_array($r, $headers, true);
            $height = match (true) {
                $guide && $r === 0 => 34,
                $guide => self::guideHeight($cells[0] ?? null),
                $isHeader => 30,
                default => 21,
            };
            $data .= '<row r="'.($r + 1)."\" ht=\"{$height}\" customHeight=\"1\">";

            foreach ($cells as $c => $value) {
                $text = match (true) {
                    $value === null => '',
                    is_bool($value) => $value ? 'نعم' : 'لا',
                    default => (string) $value,
                };

                if (! $guide) {
                    $widths[$c] = max($widths[$c] ?? 15, min(42, (int) ceil(mb_strlen($text) * 1.3) + 5));
                }

                $style = match (true) {
                    $guide && $r === 0 => self::STYLE_TITLE,
                    $guide && preg_match('/^\d+\./u', $text) === 1 && mb_strlen($text) < 40 => self::STYLE_GUIDE_HEAD,
                    $guide => self::STYLE_GUIDE,
                    $isHeader && in_array($text, $required, true) => self::STYLE_REQUIRED,
                    $isHeader => self::STYLE_HEADER,
                    in_array($r, $labels, true) && $c === 0 => self::STYLE_LABEL,
                    default => self::STYLE_TEXT,
                };

                // خليةٌ فارغة تحت عنوانٍ تُكتب بطرازها، فتظهر حدودُ الجدول ويُكتب فيها نصّاً لا رقماً.
                if ($text === '') {
                    $data .= $style === self::STYLE_TEXT || $style === self::STYLE_LABEL
                        ? '<c r="'.self::column($c).($r + 1)."\" s=\"{$style}\"/>"
                        : '';

                    continue;
                }

                $data .= '<c r="'.self::column($c).($r + 1)."\" s=\"{$style}\" t=\"inlineStr\"><is><t xml:space=\"preserve\">"
                    .self::escape($text).'</t></is></c>';
            }

            $data .= '</row>';
        }

        $cols = '';

        if ($guide) {
            $cols = '<col min="1" max="1" width="120" customWidth="1"/>';
        } else {
            foreach ($widths as $c => $width) {
                $cols .= '<col min="'.($c + 1).'" max="'.($c + 1)."\" width=\"{$width}\" customWidth=\"1\"/>";
            }
        }

        $freeze = $guide ? '' : self::freezePane(($headers[0] ?? 0) + 1);

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="'.self::MAIN.'">'
            .'<sheetViews><sheetView rightToLeft="1" showGridLines="'.($guide ? '0' : '1').'" workbookViewId="0">'.$freeze.'</sheetView></sheetViews>'
            .'<sheetFormatPr defaultRowHeight="21" customHeight="1"/>'
            .($cols === '' ? '' : "<cols>{$cols}</cols>")
            ."<sheetData>{$data}</sheetData>"
            .self::validations($rows, $headers, $options['lists'] ?? [])
            .'<pageMargins left="0.5" right="0.5" top="0.6" bottom="0.6" header="0.3" footer="0.3"/>'
            .'<pageSetup orientation="landscape" fitToWidth="1" fitToHeight="0"/>'
            .'</worksheet>';
    }

    private static function freezePane(int $rows): string
    {
        return '<pane ySplit="'.$rows.'" topLeftCell="A'.($rows + 1).'" activePane="bottomLeft" state="frozen"/>'
            .'<selection pane="bottomLeft" activeCell="A'.($rows + 1).'" sqref="A'.($rows + 1).'"/>';
    }

    /**
     * ارتفاعُ فقرة تعليماتٍ ملفوفة في عمودٍ عرضُه 120: سطرٌ لكل نحو 165 حرفاً بخطّ 12.
     */
    private static function guideHeight(mixed $text): int
    {
        $length = mb_strlen((string) $text);

        return $length === 0 ? 12 : max(24, (int) ceil($length / 165) * 20 + 6);
    }

    /**
     * قوائمُ منسدلة تحت كل سطر عناوين — لما له قيمٌ محدودة، فلا يُكتب «انثى» أو «ذكور» فيرفضه الاستيراد.
     *
     * @param  list<list<string|int|float|bool|null>>  $rows
     * @param  list<int>  $headers
     * @param  array<string, list<string>>  $lists
     */
    private static function validations(array $rows, array $headers, array $lists): string
    {
        if ($lists === []) {
            return '';
        }

        $items = '';

        foreach ($headers as $headerRow) {
            foreach (array_values($rows[$headerRow] ?? []) as $c => $header) {
                $values = $lists[(string) $header] ?? null;

                if ($values === null) {
                    continue;
                }

                $column = self::column($c);
                $from = $headerRow + 2;
                $to = $headerRow + 1 + self::VALIDATED_ROWS;
                $items .= "<dataValidation type=\"list\" allowBlank=\"1\" showErrorMessage=\"1\" errorTitle=\"قيمةٌ غير مقبولة\" error=\"اختر من القائمة.\" sqref=\"{$column}{$from}:{$column}{$to}\">"
                    .'<formula1>"'.self::escape(implode(',', $values)).'"</formula1></dataValidation>';
            }
        }

        return $items === '' ? '' : '<dataValidations count="'.substr_count($items, '<dataValidation ').'">'.$items.'</dataValidations>';
    }

    /**
     * 0 ← A، 27 ← AB.
     */
    private static function column(int $index): string
    {
        $letters = '';

        for ($index++; $index > 0; $index = intdiv($index - 1, 26)) {
            $letters = chr(65 + ($index - 1) % 26).$letters;
        }

        return $letters;
    }

    private static function escape(string $text): string
    {
        // محارف التحكّم ممنوعةٌ في XML فتُسقط، وإلا رفض Excel فتحَ الملف كلَّه.
        return htmlspecialchars((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $text), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
