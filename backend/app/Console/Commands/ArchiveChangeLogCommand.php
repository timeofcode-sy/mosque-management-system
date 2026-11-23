<?php

namespace App\Console\Commands;

use App\Concerns\RunsInInstituteFiles;
use App\Models\Institute;
use App\Support\ChangeLogArchive;
use Illuminate\Console\Command;

/**
 * يؤرشف سجلَّ التغييرات يوماً يوماً إلى ملفاتٍ مضغوطة، ثم يحذف من القاعدة النسخَ القديمة التي حلّت
 * محلَّها أحدث (App\Support\ChangeLogArchive). يجري كلَّ ليلة، ويُكمل ما فاته إن توقّف أياماً.
 */
class ArchiveChangeLogCommand extends Command
{
    use RunsInInstituteFiles;

    protected $signature = 'mousqe:archive-change-log
        {--no-compact : يؤرشف ولا يحذف شيئاً من القاعدة}';

    protected $description = 'أرشفة سجل التغييرات في ملف لكل يوم، وحذف نسخه القديمة من القاعدة';

    /**
     * ✅ م.11.2c — في `per_institute` لكل ملفٍّ تيّارُه وأرشيفُه في مجلدٍ باسم معهده (ChangeLogArchive::make).
     */
    public function handle(): int
    {
        return $this->inEachInstituteFile(function (?Institute $institute): int {
            if ($institute !== null) {
                $this->line("— {$institute->name}");
            }

            return $this->archive();
        });
    }

    private function archive(): int
    {
        $archive = ChangeLogArchive::make();

        foreach ($archive->pendingDays() as $day) {
            $count = $archive->archiveDay($day);

            if ($count > 0) {
                $this->line("{$day}: {$count} قيداً ← {$archive->path($day)}");
            }
        }

        if (! $this->option('no-compact')) {
            $this->info('حُذف من القاعدة '.$archive->compact().' نسخةً قديمة (محفوظةٌ في الأرشيف).');
        }

        return self::SUCCESS;
    }
}
