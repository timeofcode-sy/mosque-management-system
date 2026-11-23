<?php

namespace App\Console\Commands;

use App\Models\Institute;
use App\Support\InstituteDatabase;
use App\Support\SharedCatalog;
use Illuminate\Console\Command;
use Throwable;

/**
 * ✅ م.11.2c — يوزّع الكتالوجَ العامّ (الصفات والمناهج وبنودها) من ملفّ معهدٍ على ملفّات البقية (SharedCatalog).
 *
 * تعديلُ العامّ في `per_institute` يقع في الملفّ الذي يعمل فيه المشرفُ الأعلى وحده؛ هذا الأمرُ ينشره. ويُسجَّل
 * في تيّار كل ملف فتتلقّاه أجهزتُه.
 */
class InstitutesSyncCatalogCommand extends Command
{
    protected $signature = 'institutes:sync-catalog
        {--from= : uuid المعهد المصدر — والافتراضُ أقدمُ معهد}';

    protected $description = 'ينسخ الكتالوج العام من ملفّ معهدٍ إلى ملفّات المعاهد الأخرى';

    public function handle(InstituteDatabase $databases, SharedCatalog $catalog): int
    {
        if (! InstituteDatabase::isPerInstitute()) {
            $this->line('التخطيط single: الكتالوجُ العامّ نسخةٌ واحدة أصلاً.');

            return self::SUCCESS;
        }

        $source = $this->option('from')
            ? Institute::query()->where('uuid', $this->option('from'))->firstOrFail()
            : Institute::query()->orderBy('id')->firstOrFail();

        $rows = $databases->run($source, fn (): array => $catalog->export());
        $failed = 0;

        foreach (Institute::query()->whereKeyNot($source->id)->orderBy('id')->get() as $institute) {
            try {
                $changed = $databases->run($institute, fn (): int => $catalog->import($rows));
                $this->components->twoColumnDetail((string) $institute->name, "{$changed} صفّاً");
            } catch (Throwable $exception) {
                report($exception);
                $this->error("«{$institute->name}»: {$exception->getMessage()}");
                $failed++;
            }
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
