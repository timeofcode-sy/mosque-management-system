<?php

namespace Database\Seeders;

use App\Support\SyncRecorder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;

/**
 * قاعدةُ نسخة العرض كاملةً (`php artisan demo:reset`): ثلاثةُ معاهد وهمية في منطقةٍ واحدة يشرف
 * عليها «مشرف معاهد» — أكبرُها بستّ حلقاتٍ وتفقّدِ أربعة أسابيع، وفوقه ما يملأ بقية الصفحات
 * (DemoShowcaseSeeder). لا اسمَ معهدٍ حقيقيٍّ ولا هاتفَه.
 *
 * والتيّارُ يُردم بعدها كما في DatabaseSeeder، فيمتلئ «سجلّ التغييرات» وتجد التطبيقاتُ ما تزامنه.
 */
class DemoSeeder extends Seeder
{
    /** @var array<int, array<string, mixed>> */
    private const INSTITUTES = [
        [
            'name' => 'معهد النور لتحفيظ القرآن الكريم',
            'address' => 'دمشق - الميدان - جامع النور',
            'town' => 'دمشق - الميدان',
            'phone' => '+963110000000',
            'admin' => 'admin1000',
            'region' => 'معاهد دمشق',
            'circles' => ['أبي بن كعب', 'زيد بن ثابت', 'عبد الله بن مسعود', 'أبي موسى الأشعري', 'معاذ بن جبل', 'عثمان بن عفان'],
            'students' => 14,
            'days' => 28,
        ],
        [
            'name' => 'معهد الفرقان',
            'address' => 'دمشق - المزة - جامع الفرقان',
            'town' => 'دمشق - المزة',
            'phone' => null,
            'admin' => 'admin2000',
            'circles' => ['سالم مولى أبي حذيفة', 'أبي الدرداء', 'تميم الداري', 'عقبة بن عامر'],
            'students' => 10,
            'days' => 14,
        ],
        [
            'name' => 'معهد السلام',
            'address' => 'دمشق - ركن الدين - جامع السلام',
            'town' => 'دمشق - ركن الدين',
            'phone' => null,
            'admin' => 'admin3000',
            'circles' => ['ابن عباس', 'أنس بن مالك', 'أبي هريرة'],
            'students' => 9,
            'days' => 14,
        ],
    ];

    public function run(): void
    {
        app(SyncRecorder::class)->without(function (): void {
            $this->call([RolesAndPermissionsSeeder::class, PersonalTraitSeeder::class, CurriculumSeeder::class]);

            $main = null;

            foreach (self::INSTITUTES as $identity) {
                // المصانعُ تختار أسماء الحلقات بـ unique() من قائمةٍ قصيرة: كلُّ معهدٍ يبدأ قائمتَه من جديد.
                fake()->unique(true);

                $seeder = $this->container->make(DemoInstituteSeeder::class)->setContainer($this->container);

                if ($this->command !== null) {
                    $seeder->setCommand($this->command);
                }

                $seeder->__invoke(['identity' => $identity]);
                $main ??= $seeder->institute;
            }

            $this->callWith(DemoShowcaseSeeder::class, ['institute' => $main]);
        });

        Artisan::call('sync:backfill-change-log');
    }
}
