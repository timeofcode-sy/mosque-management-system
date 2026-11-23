<?php

namespace App\Console\Commands;

use App\Models\Institute;
use App\Support\InstituteDatabase;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use RuntimeException;
use Throwable;

/**
 * ✅ م.11.2 — يرحّل ملفَّ كلِّ معهد بترحيلات InstituteMigration (يُشغَّل بعد `migrate` المركزي عند كل نشر).
 *
 * لكل ملفٍّ معاملتُه: DDL في SQLite يقبل المعاملات، فالملفُّ يترحّل كاملاً أو لا يتغيّر. وفشلُ ملفٍّ لا يوقف
 * غيرَه — يُسجَّل ويُكمَل، ويخرج الأمرُ بفشلٍ في آخره فيرفض النشرُ الإصدار (deploy-release.sh، 11.3).
 */
class InstitutesMigrateCommand extends Command
{
    protected $signature = 'institutes:migrate
        {--institute=* : uuid معهدٍ بعينه (يتكرّر) — والافتراضُ كلُّ المعاهد}';

    protected $description = 'يرحّل ملفَّ قاعدة كل معهد في التخطيط per_institute';

    public function handle(InstituteDatabase $databases): int
    {
        if (! InstituteDatabase::isPerInstitute()) {
            $this->line('التخطيط single: لا ملفّاتِ معاهد — `migrate` وحده يكفي.');

            return self::SUCCESS;
        }

        $failed = [];
        $migrated = 0;

        foreach ($this->institutes() as $institute) {
            try {
                $exitCode = $databases->run($institute, fn (): int => Artisan::call('migrate', ['--force' => true]));

                if ($exitCode !== 0) {
                    throw new RuntimeException(trim(Artisan::output()));
                }

                $migrated++;
            } catch (Throwable $exception) {
                $failed[] = $institute->uuid;
                $this->error("«{$institute->name}» ({$institute->uuid}): {$exception->getMessage()}");
                report($exception);
            }
        }

        $this->line("رُحّل {$migrated} ملفّاً".($failed === [] ? '' : ' · فشل '.count($failed)));

        return $failed === [] ? self::SUCCESS : self::FAILURE;
    }

    /**
     * المحذوفُ حذفاً ليّناً يُرحَّل أيضاً: ملفُّه باقٍ وقد يُستعاد.
     *
     * @return iterable<int, Institute>
     */
    private function institutes(): iterable
    {
        $uuids = array_filter((array) $this->option('institute'));

        return Institute::withTrashed()
            ->when($uuids !== [], fn ($query) => $query->whereIn('uuid', $uuids))
            ->orderBy('id')
            ->get();
    }
}
