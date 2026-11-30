<?php

namespace App\Actions;

use App\Models\Institute;
use App\Models\InstituteEvent;
use App\Models\User;
use App\Support\XlsxReader;
use Throwable;

/**
 * ✅ م.11.8b — مديرُ المعهد يضيف إلى معهده من Excel بنفسه، من اللوحة أو التطبيق: نظيرُ
 * `institute:import --into` الذي كان عند الفريق وحده.
 *
 * التحقّقُ تشغيلٌ جافّ (يكتب ثم يتراجع) فيظهر كلُّ خطأ قبل أن يُكتب شيء، والحدودُ تُفحص قبل الكتابة
 * (ImportInstitute::checkLimits). والاستيرادُ الفعليّ حدثٌ في سجلّ المعهد يراه الفريق.
 */
class ImportIntoOwnInstitute
{
    public const int MAX_KILOBYTES = 5120;

    public function __construct(private readonly ImportInstitute $import) {}

    /**
     * @return array{errors: list<string>, warnings: list<string>, counts: list<array{label: string, count: int}>, imported: bool}
     */
    public function handle(User $actor, Institute $institute, string $path, bool $dryRun): array
    {
        try {
            $sheets = XlsxReader::read($path);
        } catch (Throwable) {
            return $this->result(['تعذّرت قراءة الملف — احفظه من Excel بصيغة xlsx ثم أعد.'], [], [], false);
        }

        // بلا كلمات مرور: 260 كلمةً بكلفة bcrypt الكاملة كانت تتجاوز مهلة الطلب (504). تُصدَر من «بيانات الدخول» دفعاتٍ.
        $result = $this->import->handle($sheets, $dryRun, withoutPasswords: true, into: $institute);

        $counts = collect($result['counts'])
            ->map(fn (int $count, string $label): array => ['label' => $label, 'count' => $count])
            ->values()
            ->all();

        $imported = ! $dryRun && $result['errors'] === [];

        if ($imported) {
            InstituteEvent::create([
                'institute_id' => $institute->id,
                'actor_user_id' => $actor->id,
                'event' => InstituteEvent::WORKBOOK_IMPORTED,
                'data' => ['counts' => $result['counts']],
            ]);
        }

        return $this->result($result['errors'], array_values(array_unique($result['warnings'])), $counts, $imported);
    }

    /**
     * @param  list<string>  $errors
     * @param  list<string>  $warnings
     * @param  list<array{label: string, count: int}>  $counts
     * @return array{errors: list<string>, warnings: list<string>, counts: list<array{label: string, count: int}>, imported: bool}
     */
    private function result(array $errors, array $warnings, array $counts, bool $imported): array
    {
        return ['errors' => array_values($errors), 'warnings' => $warnings, 'counts' => $counts, 'imported' => $imported];
    }
}
