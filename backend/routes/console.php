<?php

use App\Support\Demo;
use Illuminate\Support\Facades\Schedule;

/**
 * النسخُ الاحتياطي الليلي — ✅ م.9.2.
 *
 * الثانيةُ ليلاً: بعد أن يُغلق أستاذُ آخرِ دوامٍ جلستَه بساعات، وقبل أن يفتح
 * أوّلُهم غداً. والنسخُ لا يقفل الكتابة أصلاً (`--single-transaction` و
 * `VACUUM INTO`)، لكنّ ساعةَ الهدوء تبقى أرخصَ على القرص.
 *
 * و`withoutOverlapping` لأن `keep_days` قد يطول ومجلَّدُ الرفوعات قد يكبر:
 * نسخةٌ لم تنتهِ بعدُ لا يصحّ أن تبدأ فوقها نسخةُ الليلة التالية.
 *
 * 🔴 **وهذا الجدولُ لا يعمل وحده.** لارافيل لا يوقظ نفسَه: يلزم الخادمَ سطرٌ
 * واحد في cron يستدعي `schedule:run` كلَّ دقيقة. وبدونه لا يُكتب شيءٌ ولا يُرفع
 * خطأ — بندٌ في دليل النشر حين تُحسم الاستضافة.
 */
Schedule::command('mousqe:backup')
    ->dailyAt('02:00')
    ->skip(Demo::enabled(...)) // بياناتُ نسخة العرض تُولَّد كلَّ ليلة، فلا نسخَ لها
    ->withoutOverlapping()
    ->onFailure(fn () => logger()->error('فشلت النسخةُ الاحتياطية الليلية.'));

/** 🔄 1.5.0 — تسجيلاتُ من خرج من حلقته (حُذف أو انسحب أو فُصل) لا تبقى جاريةً (RepairEnrollmentsCommand). */
Schedule::command('enrollments:repair')
    ->dailyAt('04:15')
    ->withoutOverlapping()
    ->onFailure(fn () => logger()->error('فشل إصلاحُ التسجيلات.'));

/** سلامةُ تيّار المزامنة: عدّاداتُه وفجواتُه، ويُبلَّغ ما يخالفها (SyncAuditCommand). */
Schedule::command('sync:audit')
    ->dailyAt('04:30')
    ->withoutOverlapping()
    ->onFailure(fn () => logger()->error('فشل فحصُ تيّار المزامنة.'));

/** رموزُ التطبيقات المنتهية (config/sanctum.php: سنة) لا تبقى في القاعدة. */
Schedule::command('sanctum:prune-expired --hours=24')->dailyAt('03:00');

/** نسخةُ العرض تعود كلَّ ليلة إلى بياناتها الوهمية الأولى — وعلى خادم المعاهد لا تجري أصلاً. */
Schedule::command('demo:reset')
    ->dailyAt('04:00')
    ->when(Demo::enabled(...))
    ->withoutOverlapping();

/**
 * الشاراتُ الآلية — م.10.1: أوائلُ الأسبوع الذي أُغلق أمس (والشهر والدورة)، ومسحُ العتبات.
 * بعد منتصف الليل بقليل فيصل الإشعارُ صباحاً مع أوّل فتحٍ للتطبيق، وقبل الأرشفة والنسخ.
 */
Schedule::command('mousqe:award-badges')
    ->dailyAt('00:45')
    ->withoutOverlapping()
    ->onFailure(fn () => logger()->error('فشل منحُ الشارات الليلي.'));

/**
 * سجلُّ التغييرات إلى أرشيفه كلَّ ليلة، ثم ضغطُه — قبل النسخة الاحتياطية فتحمل القاعدةَ مضغوطة.
 */
Schedule::command('mousqe:archive-change-log')
    ->dailyAt('01:30')
    ->withoutOverlapping()
    ->onFailure(fn () => logger()->error('فشلت أرشفةُ سجلّ التغييرات.'));

/**
 * ✅ م.11.9 — السعةُ ثم المعاهدُ الخاملة، بعد النسخة الليلية وفحص التيّار: الأوّلُ يحدّث آخرَ نشاطٍ لكل معهد،
 * والثاني يقرؤه — وحذفُه لا يكون إلا بعد نسخةٍ أخيرة وصلت Telegram.
 */
Schedule::command('institutes:usage')
    ->dailyAt('05:00')
    ->skip(Demo::enabled(...))
    ->withoutOverlapping()
    ->onFailure(fn () => logger()->error('فشل قياسُ السعة.'));

Schedule::command('institutes:prune-inactive')
    ->dailyAt('05:20')
    ->skip(Demo::enabled(...))
    ->withoutOverlapping()
    ->onFailure(fn () => logger()->error('فشل فحصُ المعاهد الخاملة.'));

/**
 * ✅ 2026-11-30 — الإعلانُ المجدول يُشعَر جمهورُه حين يحين: كلَّ خمس دقائق، والمنشورُ فوراً أُرسل عند نشره.
 */
Schedule::command('announcements:notify-due')
    ->everyFiveMinutes()
    ->skip(Demo::enabled(...))
    ->withoutOverlapping()
    ->onFailure(fn () => logger()->error('فشل إشعارُ الإعلانات المجدولة.'));
