<?php

namespace App\Console\Commands;

use App\Actions\AwardPeriodBadges;
use App\Actions\EvaluateMilestoneBadges;
use App\Actions\SeedDefaultBadges;
use App\Concerns\RunsInInstituteFiles;
use App\Models\Institute;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * منحُ الشارات الآلية كلَّ ليلة — م.10.1.
 *
 * أوائلُ الفترات التي أُغلقت (أسبوعٌ أو شهرٌ أو دورة)، ثم مسحُ العتبات لما فات حسابَه
 * عند الحدث نفسه. وكلاهما يُعاد بلا ضرر: القيدُ الفريد والبحثُ عن المنح القائم يمنعان التكرار.
 *
 * و`--date` لتجربة ليلةٍ بعينها: «كأنّ اليوم السبت» فيُمنح أسبوعُ الجمعة.
 */
class AwardBadgesCommand extends Command
{
    use RunsInInstituteFiles;

    protected $signature = 'mousqe:award-badges
        {--institute= : معرّف المعهد، وإلا فكل المعاهد}
        {--date= : اليوم الذي يُحسب كأنه اليوم (Y-m-d)}';

    protected $description = 'منح شارات أوائل الفترات المغلقة وشارات العتبات لمن بلغها';

    public function handle(SeedDefaultBadges $seed, AwardPeriodBadges $periods, EvaluateMilestoneBadges $milestones): int
    {
        $today = $this->option('date') ? Carbon::parse((string) $this->option('date'))->startOfDay() : Carbon::today();

        $institutes = Institute::query()
            ->when($this->option('institute'), fn ($query, $id) => $query->whereKey($id))
            ->orderBy('id')
            ->get();

        // ✅ م.11.2c — شاراتُ كل معهدٍ وطلابُه في ملفّه.
        return $this->inEachInstituteFile(function (?Institute $institute) use ($institutes, $seed, $periods, $milestones, $today): int {
            foreach ($institute === null ? $institutes : [$institute] as $each) {
                $seed->ensure($each);

                $awarded = $periods->handle($each, $today) + $milestones->handle($each, today: $today);

                $this->components->twoColumnDetail((string) $each->name, "{$awarded} وساماً");
            }

            return self::SUCCESS;
        }, $institutes);
    }
}
