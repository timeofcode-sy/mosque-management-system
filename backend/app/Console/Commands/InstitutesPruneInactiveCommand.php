<?php

namespace App\Console\Commands;

use App\Actions\PurgeInstitute;
use App\Concerns\RunsInInstituteFiles;
use App\Enums\InstituteStatus;
use App\Models\Institute;
use App\Models\InstituteEvent;
use App\Queries\OnboardingChecklist;
use App\Support\TeamAlert;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * ✅ م.11.9b — المعاهدُ الخاملة والمغلقة، كلَّ ليلة بعد `institutes:usage` (الذي يحدّث آخرَ نشاط).
 *
 * | الحال | الفعل |
 * |---|---|
 * | `warn_days` بلا كتابة | حدثُ `inactivity_warned` مرّةً لكل فترة خمول، وتنبيهٌ للفريق |
 * | `archive_days` ومعهدٌ **سجّل نفسَه ولم يبدأ قط** (لا تفقّد) | يُؤرشف آلياً (`inactive_archived`)، ويُحذف بعد `purge_days` من خموله |
 * | مؤرشفٌ حان `purge_after` آخرِ حدثٍ ضرب موعداً، ولم يُفعَّل بعده | يُحذف نهائياً بعد نسخةٍ أخيرة (PurgeInstitute) |
 *
 * معهدٌ له بيانات لا يُؤرشف آلياً أبداً: قد يكون في عطلةٍ بين دورتين، فيبقى قرارُه للفريق بعد التنبيه.
 * والموقوفُ لا يمسّه الأمر: إيقافُه قرارُ فريقٍ قائم.
 */
class InstitutesPruneInactiveCommand extends Command
{
    use RunsInInstituteFiles;

    protected $signature = 'institutes:prune-inactive {--dry-run : يعرض ما سيُفعل ولا يفعل شيئاً}';

    protected $description = 'ينبّه على المعاهد الخاملة، ويؤرشف ما سجّل نفسه ولم يبدأ، ويحذف ما حان حذفه بعد نسخة أخيرة';

    /** @var list<string> */
    private array $report = [];

    public function handle(PurgeInstitute $purge, OnboardingChecklist $checklist, TeamAlert $alert): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $failed = 0;

        foreach (Institute::query()->orderBy('id')->get() as $institute) {
            try {
                match ($institute->status ?? InstituteStatus::Active) {
                    InstituteStatus::Archived => $this->purgeIfDue($institute, $purge, $dryRun),
                    InstituteStatus::Active => $this->watchActivity($institute, $checklist, $dryRun),
                    default => null,
                };
            } catch (Throwable $exception) {
                report($exception);
                $this->error("«{$institute->name}»: {$exception->getMessage()}");
                $this->report[] = "❌ «{$institute->name}»: {$exception->getMessage()}";
                $failed++;
            }
        }

        if ($this->report === []) {
            $this->info('لا معهدَ خاملاً ولا حذفَ حان.');
        } elseif (! $dryRun) {
            $alert->send("نزلاً · المعاهد الخاملة والمغلقة:\n".implode("\n", $this->report));
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function watchActivity(Institute $institute, OnboardingChecklist $checklist, bool $dryRun): void
    {
        $since = $institute->last_activity_at ?? $institute->signed_up_at ?? $institute->created_at;

        if ($since === null) {
            return;
        }

        $days = (int) $since->diffInDays(now());
        $settings = (array) config('nuzuln.tenancy.inactivity');

        if ($days >= (int) $settings['archive_days'] && $this->neverStarted($institute, $checklist)) {
            $purgeAfter = Carbon::parse($since)->addDays((int) $settings['purge_days'])->startOfDay();
            $purgeAfter = $purgeAfter->isPast() ? now()->addDays(max(1, (int) $settings['purge_days'] - (int) $settings['archive_days']))->startOfDay() : $purgeAfter;

            $this->say("📦 «{$institute->name}»: خاملٌ منذ {$days} يوماً ولم يبدأ — يُؤرشف، ويُحذف بعد {$purgeAfter->toDateString()}.");

            if (! $dryRun) {
                $this->archive($institute, $days, $purgeAfter);
            }

            return;
        }

        if ($days < (int) $settings['warn_days'] || $this->warnedSince($institute, $since)) {
            return;
        }

        $this->say("💤 «{$institute->name}»: خاملٌ منذ {$days} يوماً.");

        if (! $dryRun) {
            InstituteEvent::create([
                'institute_id' => $institute->id,
                'event' => InstituteEvent::INACTIVITY_WARNED,
                'data' => ['days' => $days, 'since' => Carbon::parse($since)->toDateString()],
            ]);
        }
    }

    /**
     * سجّل نفسَه ولم يأخذ تفقّداً واحداً قط — ما سواه له بياناتٌ يملكها أهلُه.
     */
    private function neverStarted(Institute $institute, OnboardingChecklist $checklist): bool
    {
        if ($institute->source !== 'self_signup') {
            return false;
        }

        $steps = $this->inInstituteFile($institute, fn (): array => $checklist->steps($institute));

        return ! (collect($steps)->firstWhere('key', 'attendance')['done'] ?? true);
    }

    private function warnedSince(Institute $institute, mixed $since): bool
    {
        return InstituteEvent::query()
            ->where('institute_id', $institute->id)
            ->where('event', InstituteEvent::INACTIVITY_WARNED)
            ->where('created_at', '>=', $since)
            ->exists();
    }

    private function archive(Institute $institute, int $days, Carbon $purgeAfter): void
    {
        // في ملفّه كما في الطلب: تغييرُ صفّ المعهد يُزامَن إلى أجهزته (RecordsSyncChanges).
        $this->inInstituteFile($institute, fn () => $institute->forceFill(['status' => InstituteStatus::Archived, 'suspended_reason' => null])->save());

        InstituteEvent::create([
            'institute_id' => $institute->id,
            'event' => InstituteEvent::STATUS_CHANGED,
            'data' => ['from' => InstituteStatus::Active->value, 'to' => InstituteStatus::Archived->value, 'reason' => 'خامل ولم يبدأ'],
        ]);

        InstituteEvent::create([
            'institute_id' => $institute->id,
            'event' => InstituteEvent::INACTIVE_ARCHIVED,
            'data' => ['days' => $days, 'purge_after' => $purgeAfter->toDateString()],
        ]);
    }

    private function purgeIfDue(Institute $institute, PurgeInstitute $purge, bool $dryRun): void
    {
        $scheduled = InstituteEvent::query()
            ->where('institute_id', $institute->id)
            ->whereIn('event', InstituteEvent::SCHEDULES_PURGE)
            ->latest('id')
            ->first();

        $purgeAfter = $scheduled?->data['purge_after'] ?? null;

        if ($purgeAfter === null || Carbon::parse($purgeAfter)->isFuture()) {
            return;
        }

        // فعّله الفريقُ بعد ذلك الموعد ثم أُرشف بقرارٍ آخر بلا موعد: الموعدُ القديم لا يسري.
        $reactivated = InstituteEvent::query()
            ->where('institute_id', $institute->id)
            ->where('event', InstituteEvent::STATUS_CHANGED)
            ->where('id', '>', $scheduled->id)
            ->get()
            ->contains(fn (InstituteEvent $event): bool => ($event->data['to'] ?? null) === InstituteStatus::Active->value);

        if ($reactivated) {
            return;
        }

        $reason = $scheduled->event === InstituteEvent::CLOSE_REQUESTED ? 'أغلقه مديرُه' : 'خاملٌ ولم يبدأ';
        $this->say("🗑️ «{$institute->name}»: حان حذفُه ({$reason}، {$purgeAfter}).");

        if (! $dryRun) {
            $purge->handle($institute, $reason);
        }
    }

    private function say(string $line): void
    {
        $this->line($line);
        $this->report[] = $line;
    }
}
