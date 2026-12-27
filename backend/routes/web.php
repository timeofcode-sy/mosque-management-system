<?php

use App\Http\Controllers\BackupController;
use App\Http\Controllers\ChangeLogArchiveController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\CredentialExportController;
use App\Http\Controllers\InstituteWorkbookController;
use App\Http\Controllers\LessonPrintController;
use App\Http\Controllers\MosqueRegistrationController;
use App\Http\Controllers\ReportPrintController;
use App\Http\Controllers\SignupPageController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\StudentCardsPrintController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

/** صفحات الموقع العامة: مفتوحةٌ للزائر والمستخدم معاً، ويُرجَع إليها من تذييل اللوحة وقائمة المستخدم. */
Route::view('about', 'site.about')->name('about');
Route::view('developer', 'site.developer')->name('developer');

/** «تواصل معنا»: قنواتُ التواصل والأسئلةُ الشائعة واستمارةٌ تصل إلى «رسائل التواصل» في اللوحة — محدودةُ الإرسال كـ«سجّل مسجدك». */
Route::get('contact', [ContactController::class, 'create'])->name('contact');
Route::post('contact', [ContactController::class, 'store'])
    ->middleware('throttle:5,60')
    ->name('contact.store');

/** خريطةُ الموقع لمحرّكات البحث، من config/site.php — ورابطُها في public/robots.txt. */
Route::get('sitemap.xml', SitemapController::class)->name('sitemap');

/** الوثيقتان القانونيتان من config/legal.php — ورابطُ الخصوصية هو ما يُعطى لمتجر Google Play. */
Route::view('privacy', 'site.legal', ['key' => 'privacy'])->name('privacy');
Route::view('terms', 'site.legal', ['key' => 'terms'])->name('terms');

/** كيف يُطلب حذفُ الحساب وبياناته — رابطُ «Delete account URL» في Google Play. */
Route::view('delete-account', 'site.delete-account')->name('account-deletion');

/** ✅ م.11.6b — «أنشئ معهدك مجاناً»: المديرُ ينشئ معهدَه بنفسه ويدخل لوحتَه. ثلاثُ مرّاتٍ في الساعة لكل عنوان. */
Route::get('start', [SignupPageController::class, 'create'])->name('signup');
Route::post('start', [SignupPageController::class, 'store'])
    ->middleware('throttle:signup')
    ->name('signup.store');

/** «سجّل مسجدك» من الواجهة — استمارةٌ عامة، وإرسالُها محدودٌ لكل عنوان كي لا تُغرق بالطلبات. */
Route::get('register-mosque', [MosqueRegistrationController::class, 'create'])->name('mosque-registration.create');
Route::post('register-mosque', [MosqueRegistrationController::class, 'store'])
    ->middleware('throttle:5,60')
    ->name('mosque-registration.store');

/**
 * كل مجموعة خلف صلاحيتها. لوحة المعلومات وحدها مفتوحة لكل مستخدم موثَّق لأن محتواها
 * مشتقّ من صلاحياته أصلاً — وما عداها كان مفتوحاً للجميع حتى الآن، بمن فيهم الطالب
 * وولي الأمر.
 *
 * مفتاح فريق Spatie يُضبط قبل هذه الفحوص في SetPanelInstituteScope الملحق بمجموعة web.
 */
Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('dashboard', 'pages::dashboard')->name('dashboard');

    /**
     * سجلُّ الطالب له ولوليّ أمره، وإعلاناتُهما وأعذارُهما — نظيرُ شاشات التطبيق. بلا صلاحيةٍ لأن الحدَّ
     * صلةُ الحساب نفسِه: طالبٌ أو وليُّ أمرٍ أو أستاذ، وغيرُهم 404.
     */
    Route::livewire('my/announcements', 'pages::personal.announcements')->name('personal.announcements');
    Route::livewire('my/excuses', 'pages::personal.excuses')->name('personal.excuses');
    Route::livewire('my/{section}', 'pages::personal.record')->name('personal.record');
    Route::livewire('children/{child}/{section}', 'pages::personal.record')->whereUuid('child')->name('personal.child');

    // لوحة المعاهد للمشرف الأعلى ولمشرف المعاهد (على معاهده وحدها)؛ وإنشاءُ المعاهد للأول وحده.
    Route::middleware('permission:institutes.overview')->group(function () {
        Route::livewire('institutes/overview', 'pages::institutes.overview')->name('institutes.overview');
    });

    Route::middleware('permission:institutes.manage')->group(function () {
        Route::livewire('institutes', 'pages::institutes.index')->name('institutes.index');
        Route::livewire('institutes/create', 'pages::institutes.form')->name('institutes.create');
        Route::livewire('institutes/{institute}/edit', 'pages::institutes.form')->name('institutes.edit');
        Route::get('institutes/template', [InstituteWorkbookController::class, 'template'])->name('institutes.template');
        Route::get('institutes/{institute}/export', [InstituteWorkbookController::class, 'export'])->name('institutes.export');

        // طلباتُ «سجّل مسجدك» عند من يُنشئ المعاهد: الطلبُ يسبق المعهدَ وقد يصير واحداً.
        Route::livewire('registrations', 'pages::registrations.index')->name('registrations.index');

        // ورسائلُ «تواصل معنا» عند أصحاب الطلبات أنفسهم: من يتواصل مع المساجد.
        Route::livewire('contact-messages', 'pages::contact-messages.index')->name('contact-messages.index');
    });

    // 🔄 1.1.0: المشرفُ يرى المشرفين ومديري معهده ولا يديرهم (AccountAdministration).
    Route::middleware('permission:users.view|users.manage')->group(function () {
        Route::livewire('users', 'pages::users.index')->name('users.index');
    });

    /**
     * بيانات الدخول شاشةٌ مستقلّة عن «المستخدمون» لأن جمهورها غيرُ جمهورها: المشرف
     * يطبع بطاقات حلقته ولا يملك users.manage أصلاً.
     */
    Route::middleware('permission:credentials.export')->group(function () {
        Route::livewire('credentials', 'pages::credentials.index')->name('credentials.index');
        Route::get('credentials/export', [CredentialExportController::class, 'csv'])->name('credentials.csv');
        Route::get('credentials/print', [CredentialExportController::class, 'print'])->name('credentials.print');
    });

    /**
     * التعارضات ليست أداة مبرمج: صاحبُها من يملك القرار في المعهد — والصلاحية كانت
     * مبذورة للمشرف ومدير المعهد منذ المرحلة الأولى ولا تحرس شيئاً (SYNC-PROTOCOL §5).
     */
    Route::middleware('permission:conflicts.review')->group(function () {
        Route::livewire('system/sync-conflicts', 'pages::system.sync-conflicts')->name('system.conflicts');
    });

    Route::middleware('permission:system.debug')->group(function () {
        Route::livewire('system/devices', 'pages::system.devices')->name('system.devices');
        Route::livewire('system/change-log', 'pages::system.change-log')->name('system.change-log');
        Route::get('system/change-log/archive/{date}', [ChangeLogArchiveController::class, 'download'])
            ->where('date', '\d{4}-\d{2}-\d{2}')
            ->name('system.change-log.archive');
        Route::livewire('system/app-releases', 'pages::system.app-releases')->name('system.app-releases');
        Route::livewire('system/backups', 'pages::system.backups')->name('system.backups');
        Route::post('system/backups', [BackupController::class, 'store'])->name('system.backups.store');
        Route::get('system/backups/{name}', [BackupController::class, 'download'])
            ->where('name', 'mousqe-\d{4}-\d{2}-\d{2}_\d{6}\.zip')
            ->name('system.backups.download');
    });

    // ✅ م.11.8 — المديرُ وبياناتُ معهده كلِّها: الإضافةُ من Excel، والتصدير، وطلبُ الإغلاق.
    Route::middleware('permission:institute.import|institute.export|institute.close')->group(function () {
        Route::livewire('institute/data', 'pages::institute.data')->name('institute.data');
    });

    Route::middleware('permission:institute.import')->group(function () {
        Route::get('institute/data/template', [InstituteWorkbookController::class, 'template'])->name('institute.data.template');
    });

    Route::middleware('permission:institute.export')->group(function () {
        Route::get('institute/data/export', [InstituteWorkbookController::class, 'exportCurrent'])
            ->middleware('throttle:20,60')
            ->name('institute.data.export');
    });

    Route::middleware('permission:settings.manage')->group(function () {
        Route::livewire('institute', 'pages::institute.edit')->name('institute.edit');
        Route::livewire('settings/custom-fields', 'pages::custom-fields.index')->name('custom-fields.index');
        Route::livewire('settings/traits', 'pages::traits.index')->name('traits.index');
    });

    Route::middleware('permission:courses.manage')->group(function () {
        Route::livewire('courses', 'pages::courses.index')->name('courses.index');
        Route::livewire('shifts', 'pages::shifts.index')->name('shifts.index');
    });

    Route::middleware('permission:circles.manage')->group(function () {
        Route::livewire('circles', 'pages::circles.index')->name('circles.index');
        Route::livewire('circles/{courseCircle}', 'pages::circles.show')->name('circles.show');
    });

    /**
     * attendance.take لا attendance.view: الأخيرة يملكها الطالب وولي الأمر أيضاً (يريان
     * حضورهما في التطبيقات)، فلو حرست شاشات اللوحة لفتحت لوح تفقّد المعهد كلّه لطالب.
     * take هي بالضبط حدّ «طاقم المعهد».
     */
    Route::middleware('permission:attendance.take')->group(function () {
        Route::livewire('attendance', 'pages::attendance.index')->name('attendance.index');
        Route::livewire('attendance/{courseCircle}', 'pages::attendance.take')->name('attendance.take');
        Route::livewire('attendance-log', 'pages::attendance.log')->name('attendance.log');
        // الحلقاتُ للاطّلاع لمن لا يديرها: المشرفُ حلقاتِ المعهد، والأستاذُ حلقاتِه.
        Route::livewire('circles-list', 'pages::circles.browse')->name('circles.browse');
    });

    /**
     * متابعةُ تفقّد الأساتذة لمن فوق الأستاذ: attendance.amend يملكها المشرف ولا يملكها الأستاذ،
     * فلا يرى أستاذٌ سجلَّ زملائه.
     */
    Route::livewire('teacher-attendance', 'pages::teacher-attendance.index')
        ->middleware('permission:attendance.amend')
        ->name('teacher-attendance.index');

    /**
     * ✅ م.12.2 — الدروسُ الجماعية: يفتحها من يديرها ومن يسجّل حضورها، وأفعالُ الإدارة داخلها تشترط lessons.manage.
     */
    Route::middleware('permission:lessons.manage|lessons.attendance')->group(function () {
        Route::livewire('lessons', 'pages::lessons.index')->name('lessons.index');
        Route::livewire('lessons/{lesson}/take', 'pages::lessons.take')->name('lessons.take');
        Route::livewire('lessons-reports', 'pages::lessons.reports')->name('lessons.reports');
        Route::get('lessons-reports/print', [LessonPrintController::class, 'summary'])->name('lessons.print');
        Route::get('lesson-sessions/{session}/print', [LessonPrintController::class, 'session'])->name('lessons.session.print');
    });

    /** ✅ م.12.2 — بطاقاتُ الطلاب ذات رمز QR: للمدير والمشرف. */
    Route::middleware('permission:student_cards.print')->group(function () {
        Route::livewire('student-cards', 'pages::students.cards')->name('student-cards.index');
        Route::get('student-cards/print', StudentCardsPrintController::class)->name('student-cards.print');
    });

    /**
     * سجلُّ السبر في المعهد كلِّه — progress.manage لا progress.view: الأخيرة يملكها الطالب
     * وولي الأمر، ويقرآن سجلَّهما في التطبيق.
     */
    Route::livewire('exams', 'pages::exams.index')
        ->middleware('permission:progress.manage')
        ->name('exams.index');

    Route::livewire('excuses', 'pages::excuses.index')
        ->middleware('permission:excuses.review')
        ->name('excuses.index');

    Route::middleware('permission:students.manage')->group(function () {
        Route::livewire('students', 'pages::students.index')->name('students.index');
        Route::livewire('students/create', 'pages::students.form')->name('students.create');
        Route::livewire('students/{student}/edit', 'pages::students.form')->name('students.edit');
    });

    Route::livewire('students-unassigned', 'pages::students.unassigned')
        ->middleware('permission:enrollments.manage')
        ->name('students.unassigned');

    // ملفُّ الطالب للأستاذ أيضاً: طلابُ حلقاته وحدهم، قراءةً بلا تعديل (TeacherCircles::ensureStudent).
    Route::livewire('students/{student}', 'pages::students.show')
        ->middleware('permission:students.manage|attendance.take')
        ->name('students.show');

    Route::livewire('teachers', 'pages::teachers.index')
        ->middleware('permission:teachers.manage')
        ->name('teachers.index');

    Route::livewire('curricula', 'pages::curricula.index')
        ->middleware('permission:curricula.manage')
        ->name('curricula.index');

    // ✅ م.8.1 — الطرفُ الكاتب لجدولٍ قائمٍ منذ م.1 بلا شاشةٍ ولا نقطة.
    Route::livewire('announcements', 'pages::announcements.index')
        ->middleware('permission:announcements.manage')
        ->name('announcements.index');

    // م.10.3 — الشارات: الكتالوجُ يحرّره من يديره ويقرؤه من يمنح، والسجلُّ وجدارُ الشرف لمن يمنح.
    Route::livewire('badges', 'pages::badges.index')
        ->middleware('permission:badges.manage|badges.award')
        ->name('badges.index');

    Route::middleware('permission:badges.manage|badges.award')->group(function () {
        Route::livewire('badges/awards', 'pages::badges.awards')->name('badges.awards');
        Route::get('badges/honour-wall', [ReportPrintController::class, 'honourWall'])->name('badges.honour-wall');
    });

    // م.10.3 — المكتبة: لمدير المعهد ولأمينها، وإعداداتُها لمن يملك إعدادات المعهد.
    Route::middleware('permission:library.manage')->group(function () {
        Route::livewire('library', 'pages::library.index')->name('library.index');
        Route::livewire('library/desk', 'pages::library.desk')->name('library.desk');
        Route::livewire('library/books', 'pages::library.books')->name('library.books');
        Route::livewire('library/readers', 'pages::library.readers')->name('library.readers');
        Route::livewire('library/challenges', 'pages::library.challenges')->name('library.challenges');
        Route::livewire('library/history', 'pages::library.history')->name('library.history');
    });

    Route::livewire('library/settings', 'pages::library.settings')
        ->middleware('permission:settings.manage')
        ->name('library.settings');

    Route::middleware('permission:reports.view')->group(function () {
        Route::livewire('reports', 'pages::reports.index')->name('reports.index');
        Route::livewire('stats', 'pages::stats.index')->name('stats.index');
        Route::livewire('reports/custom', 'pages::reports.custom')->name('reports.custom');
        Route::get('reports/custom/print', [ReportPrintController::class, 'custom'])->name('reports.print.custom');
        Route::get('reports/circle/{courseCircle}/print', [ReportPrintController::class, 'circleDaily'])->name('reports.print.circle');
        Route::get('reports/circle/{courseCircle}/points/print', [ReportPrintController::class, 'circlePoints'])->name('reports.print.points');
        Route::get('reports/shift/{shift}/print', [ReportPrintController::class, 'shiftRanking'])->name('reports.print.shift');
        Route::get('reports/student/{student}/print', [ReportPrintController::class, 'student'])->name('reports.print.student');
    });
});

require __DIR__.'/settings.php';
