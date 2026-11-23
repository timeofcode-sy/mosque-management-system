<?php

namespace App\Console\Commands;

use App\Support\InstituteSchema;
use Illuminate\Console\Command;

/**
 * ✅ م.11.2 — يولّد خطَّي أساس التخطيط `per_institute` من الترحيلات (InstituteSchema).
 *
 * يُشغَّل على جهاز المطوّر لا على الخادم، ويُودَع ناتجُه مع الكود. و`--check` لـCI: يفشل إن لم يطابق
 * المودَعُ ما تولّده الترحيلاتُ الآن.
 */
class InstitutesSchemaCommand extends Command
{
    protected $signature = 'institutes:schema
        {--check : يقارن الملفَّين المودَعين بما تولّده الترحيلاتُ ولا يكتب شيئاً}';

    protected $description = 'يولّد database/schema/central.sql و institute.sql من الترحيلات';

    public function handle(InstituteSchema $schema): int
    {
        $built = $schema->build();
        $stale = [];

        foreach ($built as $which => $sql) {
            $path = InstituteSchema::path($which);
            $current = is_file($path) ? str_replace("\r\n", "\n", (string) file_get_contents($path)) : null;

            if ($current === $sql) {
                continue;
            }

            if ($this->option('check')) {
                $stale[] = $which;

                continue;
            }

            if (! is_dir(dirname($path))) {
                mkdir(dirname($path), 0755, true);
            }

            file_put_contents($path, $sql);
            $this->line("كُتب {$path}");
        }

        if ($stale !== []) {
            $this->error('خطُّ الأساس قديم: '.implode('، ', $stale).' — شغّل php artisan institutes:schema وأودِع الناتج.');

            return self::FAILURE;
        }

        $this->info('خطّا الأساس يطابقان الترحيلات.');

        return self::SUCCESS;
    }
}
