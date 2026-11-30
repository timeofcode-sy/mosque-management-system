<?php

namespace App\Console\Commands;

use App\Actions\NotifyAnnouncementAudience;
use App\Concerns\RunsInInstituteFiles;
use App\Models\Announcement;
use Illuminate\Console\Command;

/**
 * ✅ 2026-11-30 — الإعلانُ المجدول يُشعَر جمهورُه حين يحين وقتُه: ما نُشر حديثاً ولم يُرسل، في ملف كل معهد.
 * والمنشورُ فوراً أُرسل عند نشره (PublishAnnouncement)، فيتخطّاه هذا لسجلّه.
 */
class NotifyDueAnnouncementsCommand extends Command
{
    use RunsInInstituteFiles;

    protected $signature = 'announcements:notify-due';

    protected $description = 'يرسل إشعار الإعلانات المجدولة التي حان وقتها إلى جمهورها';

    public function handle(NotifyAnnouncementAudience $notify): int
    {
        return $this->inEachInstituteFile(function () use ($notify): int {
            $due = Announcement::query()
                ->whereNotNull('published_at')
                ->whereBetween('published_at', [now()->subHours(NotifyAnnouncementAudience::RECENT_HOURS), now()])
                ->whereNotIn('id', fn ($query) => $query->select('announcement_id')->from('announcement_notifications'))
                ->get();

            foreach ($due as $announcement) {
                $this->line("«{$announcement->title}»: ".$notify->handle($announcement).' جهازاً');
            }

            return self::SUCCESS;
        });
    }
}
