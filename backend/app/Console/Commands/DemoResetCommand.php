<?php

namespace App\Console\Commands;

use App\Support\Demo;
use App\Support\InstituteDatabase;
use Database\Seeders\DemoSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * يعيد نسخةَ العرض إلى حالتها الأولى: قاعدةٌ جديدة ببياناتٍ وهمية كاملة (DemoSeeder).
 *
 * 🔴 **لا يعمل إلا حيث `NUZULN_DEMO=true`.** هو `migrate:fresh` في جوهره: على خادم المعاهد
 * الحقيقي يمحو كلَّ شيء. فالحارسُ إعدادٌ صريحٌ في `.env` نسخة العرض، لا خيارٌ في سطر الأوامر
 * يُكتب سهواً — ولا `--force` يتجاوزه.
 *
 * ويجري كلَّ ليلة من الجدولة (routes/console.php) فيمحو ما عبث به من جرّب.
 */
class DemoResetCommand extends Command
{
    protected $signature = 'demo:reset';

    protected $description = 'يعيد نسخة العرض إلى بياناتها الوهمية الأولى (حيث NUZULN_DEMO=true وحده)';

    public function handle(): int
    {
        if (! Demo::enabled()) {
            $this->error('هذه ليست نسخة عرض: NUZULN_DEMO غير مفعّل. الأمر يمسح القاعدة كلَّها فلا يعمل هنا.');

            return self::FAILURE;
        }

        // ✅ م.11.9c — بياناتُ العرض تُبذر في قاعدةٍ واحدة. وفي per_institute لا جداولَ للمعاهد في المركزية، فنسخةُ عرضٍ
        // لاختبار الحمل بهذا التخطيط تُبنى بمعاهدها المصطنعة من loadtest/prepare.php (README هناك).
        if (InstituteDatabase::isPerInstitute()) {
            $this->error('demo:reset يبذر قاعدةً واحدة (DB_LAYOUT=single). لنسخة عرضٍ بـper_institute: migrate:fresh ثم loadtest/prepare.php بعدد المعاهد.');

            return self::FAILURE;
        }

        $started = microtime(true);

        $this->components->task('قاعدةٌ جديدة', fn () => $this->callSilently('migrate:fresh', ['--force' => true]) === 0);

        // صورُ الطلاب وشعاراتُ المعاهد التي رفعها الزائرون لا تبقى بعد أن يُمحى أصحابها.
        $this->components->task('الرفوعات', function (): bool {
            foreach (['students', 'institutes', 'books'] as $directory) {
                Storage::disk('public')->deleteDirectory($directory);
            }

            return true;
        });

        $this->components->task('البيانات الوهمية', fn () => $this->callSilently('db:seed', ['--class' => DemoSeeder::class, '--force' => true]) === 0);

        $this->callSilently('cache:clear');

        $this->components->info(sprintf('نسخة العرض جاهزة في %.0f ثانية. كلمة مرور حسابات العرض: %s', microtime(true) - $started, Demo::password()));

        return self::SUCCESS;
    }
}
