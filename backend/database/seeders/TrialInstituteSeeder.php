<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;

/**
 * معهدٌ تجريبيٌّ ببيانات العرض الكاملة يُضاف إلى **قاعدةٍ حقيقية** دون أن يمسّ غيره — ليُجرَّب النظامُ في
 * التطبيق الأساسي على معهدٍ لا طالبَ حقيقيّاً فيه:
 *
 *     php artisan db:seed --class=TrialInstituteSeeder --force
 *
 * هو DemoInstituteSeeder (الحلقاتُ والطلابُ وأولياؤهم والتفقّدُ والمحفوظاتُ والوسومُ والواصفات) بوضع `trial`:
 * لا حساباتِ عرضٍ ولا حساباتٍ عابرةً للمعاهد، ولا تحديثاتِ تطبيقاتٍ ولا أجهزة (DemoShowcaseSeeder لا يُستدعى).
 * ومديرُه وأساتذتُه وأولياؤه وطلابُه بأسماءٍ متسلسلة وكلماتٍ مولّدة، تجدها كلَّها في «بيانات الدخول».
 *
 * والتسجيلُ في التيّار يبقى قائماً، ثم يُردم ما فاته (sync:backfill-change-log متماثل) فتجده التطبيقات.
 * وتشغيلُه ثانيةً لا يضيف شيئاً: المعهدُ يُعرف باسمه.
 */
class TrialInstituteSeeder extends Seeder
{
    public const IDENTITY = [
        'name' => 'معهد نزلاً التجريبي',
        'address' => 'معهدٌ تجريبي — بياناتُه وهمية',
        'town' => 'دمشق',
        'phone' => null,
        'admin' => '',
        'region' => '',
        'circles' => ['أبي بن كعب', 'زيد بن ثابت', 'عبد الله بن مسعود', 'أبي موسى الأشعري', 'معاذ بن جبل', 'عثمان بن عفان'],
        'students' => 14,
        'days' => 28,
        'trial' => true,
    ];

    public function run(): void
    {
        // المصانعُ تختار أسماء الحلقات بـ unique() من قائمةٍ قصيرة.
        fake()->unique(true);

        $seeder = $this->container->make(DemoInstituteSeeder::class)->setContainer($this->container);

        if ($this->command !== null) {
            $seeder->setCommand($this->command);
        }

        $seeder->__invoke(['identity' => self::IDENTITY]);

        if ($seeder->institute === null) {
            return;
        }

        Artisan::call('sync:backfill-change-log');

        if ($seeder->adminCredentials !== null) {
            $this->command?->info(sprintf(
                'أُضيف «%s» (#%d) — مديره: %s / %s',
                $seeder->institute->name,
                $seeder->institute->id,
                $seeder->adminCredentials['username'],
                $seeder->adminCredentials['password'],
            ));
        }
    }
}
