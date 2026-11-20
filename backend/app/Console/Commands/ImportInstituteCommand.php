<?php

namespace App\Console\Commands;

use App\Actions\ImportInstitute;
use App\Models\Institute;
use App\Support\XlsxReader;
use Illuminate\Console\Command;

/**
 * ضمُّ معهدٍ من مصنّف استيراد (xlsx) — البنية والخطوات في docs/IMPORT.md.
 *
 * يُشغَّل مرّةً بـ--dry-run أولاً: يكتب كلَّ شيء في معاملةٍ ثم يتراجع، فيظهر كلُّ خطأ
 * (حلقةٌ ممتلئة، جزءٌ غير موجود…) قبل أن يُكتب حرفٌ واحد.
 */
class ImportInstituteCommand extends Command
{
    protected $signature = 'institute:import
                            {file : مصنّف الاستيراد (xlsx)}
                            {--dry-run : يتحقّق ويعرض ما سيُكتب ثم يتراجع}
                            {--into= : معهدٌ قائم (رقمه أو اسمه) تُضاف إليه حلقاتُ المصنّف وطلابُه بدل إنشاء معهد}
                            {--without-passwords : الحسابات بأسماء دخولها وبلا كلمات حتى تُصدَر (accounts:issue-passwords)}';

    protected $description = 'ينشئ معهداً كاملاً (دورة، أوقات دوام، أساتذة، حلقات، طلاب وأولياؤهم) من مصنّف استيراد';

    public function handle(ImportInstitute $import): int
    {
        $file = (string) $this->argument('file');

        if (! is_file($file)) {
            $this->error("لا ملفَّ في: {$file}");

            return self::FAILURE;
        }

        $into = null;

        if (filled($value = (string) $this->option('into'))) {
            $into = Institute::query()->whereKey(ctype_digit($value) ? (int) $value : 0)->orWhere('name', $value)->first();

            if ($into === null) {
                $this->error("لا معهدَ برقم أو اسم «{$value}».");

                return self::FAILURE;
            }
        }

        $dryRun = (bool) $this->option('dry-run');
        $this->info($dryRun ? 'تشغيلٌ جافّ: لن يُحفظ شيء.' : ($into === null ? 'يُستورد المعهد…' : "يُضاف إلى «{$into->name}»…"));

        $withoutPasswords = (bool) $this->option('without-passwords');
        $result = $import->handle(XlsxReader::read($file), $dryRun, $withoutPasswords, $into);

        foreach (array_unique($result['warnings']) as $warning) {
            $this->warn("تنبيه: {$warning}");
        }

        if ($result['errors'] !== []) {
            $this->error('لم يُستورد شيء — صحّح المصنّف ثم أعد:');

            foreach ($result['errors'] as $error) {
                $this->line("  • {$error}");
            }

            return self::FAILURE;
        }

        $this->table(['', 'العدد'], collect($result['counts'])->map(fn (int $count, string $label) => [$label, $count])->values()->all());

        if ($dryRun) {
            $this->info('المصنّف سليم. أعد الأمر بلا --dry-run للاستيراد.');

            return self::SUCCESS;
        }

        if ($into !== null) {
            $this->info("أُضيف إلى «{$into->name}».");
        } else {
            $this->info("استُورد «{$result['institute']->name}».");
            $this->line('بقي من اللوحة: إسنادُ مشرف المعهد (المستخدمون)، ورفعُ الشعار (إعدادات المعهد)، وتوزيعُ بيانات الدخول (بيانات الدخول).');
        }

        if ($withoutPasswords) {
            $this->line("الحسابات بلا كلمات مرور: تُصدَر حين تشاء بـ php artisan accounts:issue-passwords {$result['institute']->id}");
        }

        return self::SUCCESS;
    }
}
