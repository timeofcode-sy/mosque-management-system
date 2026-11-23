<?php

namespace App\Console\Commands;

use App\Concerns\RunsInInstituteFiles;
use App\Models\Institute;
use App\Queries\InstituteWorkbookQuery;
use App\Support\InstituteWorkbookLayout;
use Illuminate\Console\Command;

/**
 * بيانات معهدٍ في مصنّف xlsx بأوراق مصنّف الاستيراد — نسخةٌ تُقرأ وتُعاد إلى institute:import.
 */
class ExportInstituteCommand extends Command
{
    use RunsInInstituteFiles;

    protected $signature = 'institute:export
                            {institute : معرّف المعهد أو اسمه}
                            {file : مسار المصنّف الناتج (xlsx)}';

    protected $description = 'يصدّر بيانات معهد (أوقات الدوام والأساتذة والحلقات والطلاب وأولياؤهم والحسابات) في مصنّف';

    public function handle(InstituteWorkbookQuery $query): int
    {
        $value = (string) $this->argument('institute');
        $institute = Institute::query()->whereKey(ctype_digit($value) ? (int) $value : 0)->orWhere('name', $value)->first();

        if ($institute === null) {
            $this->error("لا معهد: {$value}");

            return self::FAILURE;
        }

        // ✅ م.11.2c — يُقرأ المعهدُ من ملفّه.
        $sheets = $this->inInstituteFile($institute, fn (): array => $query->sheets($institute));
        // ورقةٌ لكل حلقةٍ بطلابها — المصنّفُ نفسُه الذي يُملأ ويُستورد.
        $sheets = InstituteWorkbookLayout::perCircle($sheets);
        InstituteWorkbookLayout::write((string) $this->argument('file'), $sheets);

        foreach ($sheets as $name => $rows) {
            $this->line(str_pad((string) (count($rows) - 1), 5, ' ', STR_PAD_LEFT)."  {$name}");
        }

        $this->info("كُتب: {$this->argument('file')}");

        return self::SUCCESS;
    }
}
