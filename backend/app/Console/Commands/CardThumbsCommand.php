<?php

namespace App\Console\Commands;

use App\Concerns\RunsInInstituteFiles;
use App\Models\Institute;
use App\Models\Student;
use App\Support\CardPhoto;
use Illuminate\Console\Command;

/**
 * يولّد النسخَ المصغّرة لصور الطلاب المستعملة في بطاقاتهم (App\Support\CardPhoto)، فلا تتأخّر أولُ طباعة
 * ولا تُولَّد مئاتُ الصور داخل طلب الطباعة نفسه. آمنٌ للتكرار: يتجاوز ما له نسخة إلا مع `--force`.
 */
class CardThumbsCommand extends Command
{
    use RunsInInstituteFiles;

    protected $signature = 'mousqe:card-thumbs
        {--force : يعيد توليد النسخ الموجودة أيضاً}';

    protected $description = 'توليد نسخ مصغّرة لصور الطلاب لبطاقاتهم';

    public function handle(): int
    {
        if (! function_exists('imagecreatefromstring')) {
            $this->error('إضافة GD غير مفعّلة في PHP على هذا الخادم.');

            return self::FAILURE;
        }

        return $this->inEachInstituteFile(function (?Institute $institute): int {
            if ($institute !== null) {
                $this->line("— {$institute->name}");
            }

            return $this->generate();
        });
    }

    private function generate(): int
    {
        $made = 0;
        $failed = 0;
        $force = (bool) $this->option('force');

        Student::query()
            ->whereNotNull('photo_path')
            ->where('photo_path', '!=', '')
            ->select(['id', 'photo_path'])
            ->chunkById(100, function ($students) use (&$made, &$failed, $force): void {
                foreach ($students as $student) {
                    CardPhoto::make($student->photo_path, $force) === null ? $failed++ : $made++;
                }
            });

        $this->info("نسخٌ جاهزة: {$made}".($failed > 0 ? " · تعذّر: {$failed}" : ''));

        return self::SUCCESS;
    }
}
