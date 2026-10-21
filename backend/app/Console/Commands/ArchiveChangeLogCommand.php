<?php

namespace App\Console\Commands;

use App\Support\ChangeLogArchive;
use Illuminate\Console\Command;

/**
 * يؤرشف سجلَّ التغييرات يوماً يوماً إلى ملفاتٍ مضغوطة، ثم يحذف من القاعدة النسخَ القديمة التي حلّت
 * محلَّها أحدث (App\Support\ChangeLogArchive). يجري كلَّ ليلة، ويُكمل ما فاته إن توقّف أياماً.
 */
class ArchiveChangeLogCommand extends Command
{
    protected $signature = 'mousqe:archive-change-log
        {--no-compact : يؤرشف ولا يحذف شيئاً من القاعدة}';

    protected $description = 'أرشفة سجل التغييرات في ملف لكل يوم، وحذف نسخه القديمة من القاعدة';

    public function handle(): int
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
