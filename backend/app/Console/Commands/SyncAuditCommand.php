<?php

namespace App\Console\Commands;

use App\Models\ChangeLog;
use App\Support\SyncSequence;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * فحصُ سلامة تيّار المزامنة، يُشغَّل كلَّ ليلة وبعد كل نشر.
 *
 * يرقّم ما كتبته النسخةُ السابقة في لحظة التبديل عند النشر، ثم يتحقّق من ثابتين: عدّادُ كل نطاق يساوي
 * أعلى رقمٍ فيه، ولا فجوةَ في الأرقام الجديدة. والضغطُ يحذف القديم وحده فلا يُحسب فجوة.
 */
class SyncAuditCommand extends Command
{
    protected $signature = 'sync:audit';

    protected $description = 'يرقّم صفوف change_log الناقصة ويتحقّق من عدّادات المزامنة وفجواتها';

    public function handle(): int
    {
        $numbered = $this->numberOrphans();
        $problems = $this->findProblems();
        $pruned = DB::table('sync_failures')
            ->where('created_at', '<', now()->subDays((int) config('nuzuln.sync.failures_keep_days')))
            ->delete();

        $this->line("رُقّم {$numbered} صفّاً · حُذف {$pruned} قيد فشلٍ قديم");

        foreach ($problems as $problem) {
            $this->error($problem);
        }

        if ($problems !== []) {
            report(new RuntimeException('فحصُ المزامنة: '.implode(' · ', $problems)));

            return self::FAILURE;
        }

        $this->info('تيّارُ المزامنة سليم.');

        return self::SUCCESS;
    }

    private function numberOrphans(): int
    {
        $numbered = 0;

        ChangeLog::query()->whereNull('scope_seq')->orderBy('id')->each(function (ChangeLog $row) use (&$numbered): void {
            DB::transaction(function () use ($row): void {
                $row->forceFill(['scope_seq' => SyncSequence::next($row->scope_key)])->save();
            });

            $numbered++;
        });

        return $numbered;
    }

    /**
     * @return list<string>
     */
    private function findProblems(): array
    {
        $problems = [];
        $since = now()->subDays(max(1, (int) config('nuzuln.change_log.keep_days') - 1));

        foreach (DB::table('sync_sequences')->get() as $sequence) {
            $highest = (int) ChangeLog::query()->where('scope_key', $sequence->scope_key)->max('scope_seq');

            if ($highest !== (int) $sequence->last_seq) {
                $problems[] = "{$sequence->scope_key}: العدّاد {$sequence->last_seq} وأعلى رقم {$highest}";
            }

            $recent = ChangeLog::query()
                ->where('scope_key', $sequence->scope_key)
                ->where('scope_seq', '>', $sequence->baseline_seq)
                ->where('created_at', '>=', $since);

            $count = (clone $recent)->count();

            if ($count > 0 && (clone $recent)->max('scope_seq') - (clone $recent)->min('scope_seq') + 1 !== $count) {
                $problems[] = "{$sequence->scope_key}: فجوةٌ في الأرقام الجديدة";
            }
        }

        return $problems;
    }
}
