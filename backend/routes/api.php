<?php

use App\Http\Controllers\Api\V1\AccountController;
use App\Http\Controllers\Api\V1\Admin\BackupAdminController;
use App\Http\Controllers\Api\V1\Admin\BadgeAdminController;
use App\Http\Controllers\Api\V1\Admin\CatalogController;
use App\Http\Controllers\Api\V1\Admin\ContactMessageAdminController;
use App\Http\Controllers\Api\V1\Admin\CurriculumAdminController;
use App\Http\Controllers\Api\V1\Admin\InstituteAdminController;
use App\Http\Controllers\Api\V1\Admin\InstituteContentController;
use App\Http\Controllers\Api\V1\Admin\InstitutePlanController;
use App\Http\Controllers\Api\V1\Admin\InstituteWorkbookController;
use App\Http\Controllers\Api\V1\Admin\LessonsAdminController;
use App\Http\Controllers\Api\V1\Admin\LibraryAdminController;
use App\Http\Controllers\Api\V1\Admin\MediaController;
use App\Http\Controllers\Api\V1\Admin\OversightController;
use App\Http\Controllers\Api\V1\Admin\RegistrationAdminController;
use App\Http\Controllers\Api\V1\Admin\ReportController;
use App\Http\Controllers\Api\V1\Admin\SystemAdminController;
use App\Http\Controllers\Api\V1\Admin\UserAdminController;
use App\Http\Controllers\Api\V1\AppUpdateController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BootstrapController;
use App\Http\Controllers\Api\V1\DeviceController;
use App\Http\Controllers\Api\V1\GuardianController;
use App\Http\Controllers\Api\V1\InstituteController;
use App\Http\Controllers\Api\V1\SignupController;
use App\Http\Controllers\Api\V1\StudentSelfController;
use App\Http\Controllers\Api\V1\SyncConflictController;
use App\Http\Controllers\Api\V1\SyncController;
use App\Http\Controllers\Api\V1\TeacherController;
use App\Http\Middleware\CompressSyncResponse;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    /** ✅ م.9.1 — سقفٌ على العنوان يسبق bcrypt؛ والقفلُ على الحساب في المتحكّم نفسِه */
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:api-login');

    /** ✅ م.11.6 — «أنشئ معهدك» من التطبيق: ثلاثُ مرّاتٍ في الساعة لكل عنوان، ومعها المصيدةُ و Turnstile */
    Route::post('/signup', [SignupController::class, 'store'])->middleware('throttle:signup');

    /**
     * تحديثاتُ التطبيقات: بلا توكن، فالتطبيقُ يسأل قبل الدخول أيضاً — تحديثٌ إلزاميّ يصلح
     * خللاً في الدخول لا ينتظر دخولاً لا ينجح. والتنزيلُ بسقفٍ أوسع: الاستئنافُ طلباتٌ متتابعة.
     */
    Route::middleware('throttle:60,1')->get('/app-updates/check', [AppUpdateController::class, 'check']);
    Route::middleware('throttle:120,1')->get('/app-updates/{uuid}/download', [AppUpdateController::class, 'download'])
        ->whereUuid('uuid');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/auth/me', [AuthController::class, 'me']);
        // «حسابي»: تعديلُ الاسم والبريد، وحذفُ الحساب بكلمة المرور (والسقفُ يمنع تخمينَها بتوكنٍ مسروق).
        Route::put('/auth/account', [AccountController::class, 'update']);
        Route::delete('/auth/account', [AccountController::class, 'destroy'])->middleware('throttle:5,15');
        Route::post('/devices/register', [DeviceController::class, 'register']);
    });

    Route::middleware(['auth:sanctum', 'institute.scope'])->group(function (): void {
        Route::get('/bootstrap', BootstrapController::class);

        /** مبدّل المعاهد في الديسكتوب — والاختيار يُرفق بعدها في ترويسة X-Institute */
        Route::get('/institutes', [InstituteController::class, 'index']);

        Route::middleware(['permission:sync.pull', CompressSyncResponse::class])->get('/sync/pull', [SyncController::class, 'pull']);
        Route::middleware(['permission:sync.pull', CompressSyncResponse::class])->get('/sync/snapshot', [SyncController::class, 'snapshot']);
        Route::middleware('permission:sync.push')->post('/sync/push', [SyncController::class, 'push']);

        /** التعارضات: جدولٌ لا يُزامَن، فيُقرأ مباشرةً ويُحكَم فيه متّصلاً — م.6.1 */
        Route::middleware('permission:conflicts.review')->group(function (): void {
            Route::get('/sync/conflicts', [SyncConflictController::class, 'index']);
            Route::post('/sync/conflicts/{uuid}/resolve', [SyncConflictController::class, 'resolve']);
        });

        /**
         * سطحُ الإدارة — ✅ م.6.2. كلُّها REST مباشر لا أنواعَ عملياتٍ في الطابور،
         * بقاعدة [PHASE-6-STAGES.MD §3.1]: ما هو متّصلٌ بطبعه (حسابٌ ودورٌ وكلمةُ
         * مرور، وبنيةُ دورةٍ تُهيَّأ مرّةً في الفصل) لا يُصفّ أوف-لاين. وما يُكتب في
         * المسجد بلا شبكة — تسجيلُ طالبٍ وتسجيلُه في حلقة والنقلُ ومراجعةُ الأعذار —
         * أنواعُ عملياتٍ في `sync/push` لا نقاطٌ هنا.
         *
         * والحارسُ صلاحيةٌ لكل باب لا دورٌ واحد للسطح كلِّه: الفرقُ بين المشرف ومديرِ
         * المعهد صلاحياتٌ لا نسخةُ برنامج ([APPS-FEATURES.md §4.1])، فالمشرفُ يبلغ
         * البطاقاتِ وكلماتِ المرور ولا يبلغ الحساباتِ ولا بنيةَ الدورة.
         */
        Route::prefix('/admin')->group(function (): void {
            Route::middleware('permission:settings.manage')->group(function (): void {
                Route::get('/institute', [InstituteAdminController::class, 'showCurrent']);
                Route::put('/institute', [InstituteAdminController::class, 'updateCurrent']);
                Route::post('/institute/logo', [MediaController::class, 'storeLogo']);
                Route::delete('/institute/logo', [MediaController::class, 'destroyLogo']);

                // ✅ م.11.8a — «ابدأ هنا» للمدير في التطبيق كما في اللوحة.
                Route::get('/institute/onboarding', [InstituteAdminController::class, 'onboarding']);
            });

            // ✅ م.11.8b — مصنّفُ المعهد العامل: الإضافةُ إليه من Excel ميزةٌ يطفئها الفريق، والتصديرُ لمديره دائماً.
            Route::middleware('permission:institute.import')->group(function (): void {
                Route::get('/institute/workbook/template', [InstituteWorkbookController::class, 'template']);
                Route::post('/institute/workbook/import', [InstituteWorkbookController::class, 'import'])->middleware('throttle:20,60');
            });

            Route::middleware('permission:institute.export')->group(function (): void {
                Route::get('/institute/workbook/export', [InstituteWorkbookController::class, 'export'])->middleware('throttle:20,60');
            });

            // ✅ م.11.8c — المديرُ يغلق معهدَه: يُؤرشف الآن، ويُحذف ملفُّه بعد المهلة ما لم يعده الفريق.
            Route::middleware('permission:institute.close')->group(function (): void {
                Route::post('/institute/close', [InstituteAdminController::class, 'close'])->middleware('throttle:5,60');
            });

            // الصور: multipart لا أنواعَ عملياتٍ في الطابور — الملفُّ لا يُحمل في دفعة JSON،
            // فيصفّها الجهازُ ويرسل كلَّ صورةٍ في طلبها بعد الدفعة (MediaController).
            Route::middleware('permission:students.manage')->group(function (): void {
                Route::post('/students/{uuid}/photo', [MediaController::class, 'storeStudentPhoto']);
                Route::delete('/students/{uuid}/photo', [MediaController::class, 'destroyStudentPhoto']);
                Route::delete('/students/{uuid}', [CatalogController::class, 'destroyStudent']);
            });

            Route::middleware('permission:institutes.manage')->group(function (): void {
                Route::post('/institutes', [InstituteAdminController::class, 'store']);
                Route::put('/institutes/{uuid}', [InstituteAdminController::class, 'update']);

                // ✅ م.11.5d — ما يقرّره الفريقُ وحده: الحالة والحدود والميزات.
                Route::get('/institutes/{uuid}/plan', [InstitutePlanController::class, 'show']);
                Route::put('/institutes/{uuid}/plan', [InstitutePlanController::class, 'update']);
                Route::put('/institutes/{uuid}/status', [InstitutePlanController::class, 'status']);

                // طلباتُ «سجّل مسجدك» — كما في اللوحة: عند من يُنشئ المعاهد.
                Route::get('/registrations', [RegistrationAdminController::class, 'index']);
                Route::put('/registrations/{registration}', [RegistrationAdminController::class, 'update']);
                Route::delete('/registrations/{registration}', [RegistrationAdminController::class, 'destroy']);
            });

            // رسائلُ «تواصل معنا» — كطلبات التسجيل، لمن يُنشئ المعاهد.
            Route::middleware('permission:institutes.manage')->group(function (): void {
                Route::get('/contact-messages', [ContactMessageAdminController::class, 'index']);
                Route::put('/contact-messages/{message}', [ContactMessageAdminController::class, 'update']);
                Route::delete('/contact-messages/{message}', [ContactMessageAdminController::class, 'destroy']);
            });

            Route::middleware('permission:institutes.overview')
                ->get('/institutes-overview', [OversightController::class, 'institutes']);

            // سجلُّ تفقّد الأساتذة لمن فوق الأستاذ، كشاشته في اللوحة.
            Route::middleware('permission:attendance.amend')->group(function (): void {
                Route::get('/teacher-attendance', [OversightController::class, 'teachers']);
                Route::get('/teacher-attendance/{uuid}', [OversightController::class, 'teacherLog']);
            });

            Route::middleware('permission:system.debug')->group(function (): void {
                Route::get('/system/devices', [SystemAdminController::class, 'devices']);
                Route::get('/system/change-log', [SystemAdminController::class, 'changeLog']);
                Route::get('/system/app-releases', [SystemAdminController::class, 'releases']);
                Route::put('/system/app-releases/{uuid}', [SystemAdminController::class, 'publishRelease']);
            });

            // تصديرُ قاعدة الخادم — أداةُ المبرمج، كشاشتها في اللوحة.
            Route::middleware('permission:system.debug')->group(function (): void {
                Route::get('/backups', [BackupAdminController::class, 'index']);
                Route::post('/backups', [BackupAdminController::class, 'store']);
                Route::get('/backups/{name}', [BackupAdminController::class, 'download'])
                    ->where('name', 'mousqe-\d{4}-\d{2}-\d{2}_\d{6}\.zip');
            });

            // 🔄 1.1.0: المشرفُ يرى (users.view) ولا يدير؛ وما يُدار ومَن يُرى في AccountAdministration.
            Route::middleware('permission:users.view|users.manage')->group(function (): void {
                Route::get('/roles', [UserAdminController::class, 'roles']);
                Route::get('/users', [UserAdminController::class, 'index']);
            });

            Route::middleware('permission:users.manage')->group(function (): void {
                Route::put('/users/{user}', [UserAdminController::class, 'update']);
                Route::delete('/users/{user}', [UserAdminController::class, 'destroy']);
                Route::post('/users/{user}/roles', [UserAdminController::class, 'assignRole']);
                Route::delete('/users/{user}/roles', [UserAdminController::class, 'revokeRole']);
                Route::post('/users/{user}/activation', [UserAdminController::class, 'activation']);
                // م.10.2 — «أمينُ المكتبة»: صلاحيةٌ مباشرة لمشرفٍ بعينه (GrantLibrarian).
                Route::put('/users/{user}/librarian', [UserAdminController::class, 'librarian']);
            });

            Route::middleware('permission:users.invite')->post('/users', [UserAdminController::class, 'store']);

            Route::middleware('permission:credentials.manage')
                ->post('/users/{user}/password', [UserAdminController::class, 'resetPassword']);

            Route::middleware('permission:credentials.manage')
                ->post('/credentials/issue-missing', [UserAdminController::class, 'issueMissingPasswords']);

            Route::middleware('permission:credentials.export')->group(function (): void {
                Route::get('/credentials', [UserAdminController::class, 'credentials']);
                Route::get('/credentials/export', [UserAdminController::class, 'exportCredentials']);
            });

            Route::middleware('permission:courses.manage')->group(function (): void {
                Route::post('/courses', [CatalogController::class, 'storeCourse']);
                Route::put('/courses/{uuid}', [CatalogController::class, 'updateCourse']);
                Route::post('/courses/{uuid}/activate', [CatalogController::class, 'activateCourse']);
                Route::post('/courses/{uuid}/clone', [CatalogController::class, 'cloneCourse']);
            });

            Route::middleware('permission:shifts.manage')->group(function (): void {
                Route::post('/shifts', [CatalogController::class, 'storeShift']);
                Route::put('/shifts/{uuid}', [CatalogController::class, 'updateShift']);
                Route::delete('/shifts/{uuid}', [CatalogController::class, 'destroyShift']);
            });

            Route::middleware('permission:circles.manage')->group(function (): void {
                Route::post('/circles', [CatalogController::class, 'storeCircle']);
                Route::put('/circles/{uuid}', [CatalogController::class, 'updateCircle']);
                Route::delete('/circles/{uuid}', [CatalogController::class, 'destroyCircle']);
                Route::post('/circles/{uuid}/run', [CatalogController::class, 'runCircle']);
                Route::put('/circles/{uuid}/run', [CatalogController::class, 'updateRun']);
                Route::post('/course-circles/{uuid}/teachers', [CatalogController::class, 'assignTeacher']);
                Route::delete('/course-circles/{uuid}/teachers/{teacherUuid}', [CatalogController::class, 'unassignTeacher']);
            });

            // ما كان في اللوحة وحدها: الأساتذة والإعلانات والواصفات المخصّصة والصفات —
            // بحرّاس شاشاتها في اللوحة نفسِها.
            Route::middleware('permission:teachers.manage')->group(function (): void {
                Route::get('/teachers/{uuid}', [InstituteContentController::class, 'showTeacher']);
                Route::post('/teachers', [InstituteContentController::class, 'storeTeacher']);
                Route::put('/teachers/{uuid}', [InstituteContentController::class, 'updateTeacher']);
                Route::delete('/teachers/{uuid}', [InstituteContentController::class, 'destroyTeacher']);
                Route::post('/teachers/{uuid}/account', [InstituteContentController::class, 'teacherAccount']);
                Route::post('/teachers/{uuid}/photo', [MediaController::class, 'storeTeacherPhoto']);
                Route::delete('/teachers/{uuid}/photo', [MediaController::class, 'destroyTeacherPhoto']);
            });

            // سجلُّ السبر لا يُزامَن، فيقرؤه برنامجُ الإدارة من هنا — لطاقم المعهد لا لوليّ الأمر.
            Route::middleware('permission:progress.manage')->get('/exams', [InstituteContentController::class, 'exams']);
            // وإجراءُ الاختبار للإدارة كما للأستاذ: صلاحيةُ الإنجاز ومعها exams.conduct.
            Route::middleware(['permission:progress.manage', 'permission:exams.conduct'])->post('/exams', [InstituteContentController::class, 'storeExam']);

            Route::middleware('permission:announcements.manage')->group(function (): void {
                Route::get('/announcements', [InstituteContentController::class, 'announcements']);
                Route::post('/announcements', [InstituteContentController::class, 'storeAnnouncement']);
                Route::put('/announcements/{uuid}', [InstituteContentController::class, 'updateAnnouncement']);
                Route::post('/announcements/{uuid}/unpublish', [InstituteContentController::class, 'unpublishAnnouncement']);
                Route::post('/announcements/{uuid}/image', [MediaController::class, 'storeAnnouncementImage']);
                Route::delete('/announcements/{uuid}/image', [MediaController::class, 'destroyAnnouncementImage']);
            });

            Route::middleware('permission:settings.manage')->group(function (): void {
                Route::post('/custom-fields', [InstituteContentController::class, 'storeField']);
                Route::put('/custom-fields/{uuid}', [InstituteContentController::class, 'updateField']);
                Route::delete('/custom-fields/{uuid}', [InstituteContentController::class, 'destroyField']);
                Route::post('/traits', [InstituteContentController::class, 'storeTrait']);
                Route::put('/traits/{uuid}', [InstituteContentController::class, 'updateTrait']);
                Route::delete('/traits/{uuid}', [InstituteContentController::class, 'destroyTrait']);
                Route::post('/traits/reorder', [InstituteContentController::class, 'reorderTraits']);
                Route::post('/custom-fields/reorder', [InstituteContentController::class, 'reorderFields']);
            });

            // م.10.1 — الشارات: من يمنح يقرأ الكتالوجَ والسجلّ، ومن يدير يحرّر الكتالوج.
            Route::middleware('permission:badges.manage|badges.award')->group(function (): void {
                Route::get('/badges', [BadgeAdminController::class, 'index']);
                Route::get('/badges/awards', [BadgeAdminController::class, 'awards']);
                Route::get('/badges/honour-wall', [BadgeAdminController::class, 'honourWall']);
                Route::get('/students/{uuid}/badges', [BadgeAdminController::class, 'studentBadges']);
                Route::post('/students/{uuid}/badges', [BadgeAdminController::class, 'award']);
                Route::delete('/student-badges/{uuid}', [BadgeAdminController::class, 'revoke']);
            });

            // م.10.2 — المكتبة: لمدير المعهد ولمن منحه أمانتَها. والموقوفةُ 404 إلا نظرتُها العامة.
            Route::middleware('permission:library.manage')->prefix('/library')->group(function (): void {
                Route::get('/', [LibraryAdminController::class, 'overview']);
                Route::get('/hub', [LibraryAdminController::class, 'hub']);
                Route::get('/students', [LibraryAdminController::class, 'students']);
                Route::post('/import', [LibraryAdminController::class, 'import']);
                Route::get('/export', [LibraryAdminController::class, 'export']);
                Route::put('/settings', [LibraryAdminController::class, 'updateSettings']);
                Route::post('/shelves', [LibraryAdminController::class, 'storeShelf']);
                Route::put('/shelves/{uuid}', [LibraryAdminController::class, 'updateShelf']);
                Route::delete('/shelves/{uuid}', [LibraryAdminController::class, 'destroyShelf']);
                Route::get('/books', [LibraryAdminController::class, 'books']);
                Route::post('/books', [LibraryAdminController::class, 'storeBook']);
                Route::put('/books/{uuid}', [LibraryAdminController::class, 'updateBook']);
                Route::delete('/books/{uuid}', [LibraryAdminController::class, 'destroyBook']);
                Route::post('/books/{uuid}/cover', [LibraryAdminController::class, 'storeCover']);
                Route::delete('/books/{uuid}/cover', [LibraryAdminController::class, 'destroyCover']);
                Route::get('/loans', [LibraryAdminController::class, 'loans']);
                Route::post('/loans', [LibraryAdminController::class, 'lend']);
                Route::get('/loans/{uuid}/preview', [LibraryAdminController::class, 'previewLoan']);
                Route::post('/loans/{uuid}/return', [LibraryAdminController::class, 'returnLoan']);
                Route::put('/loans/{uuid}', [LibraryAdminController::class, 'correctLoan']);
                Route::delete('/loans/{uuid}', [LibraryAdminController::class, 'destroyLoan']);
                Route::get('/challenges', [LibraryAdminController::class, 'challenges']);
                Route::post('/challenges', [LibraryAdminController::class, 'storeChallenge']);
                Route::put('/challenges/{uuid}', [LibraryAdminController::class, 'updateChallenge']);
                Route::delete('/challenges/{uuid}', [LibraryAdminController::class, 'destroyChallenge']);
                Route::get('/leaderboard', [LibraryAdminController::class, 'leaderboard']);
                Route::get('/readers/{uuid}', [LibraryAdminController::class, 'reader']);
            });

            // ✅ م.12.1 — الدروسُ الجماعية: التصنيفاتُ والدروسُ وإعدادُ نقاطها. والتسجيلُ في sync/push (`lesson.*`).
            Route::middleware('permission:lessons.manage')->prefix('/lessons')->group(function (): void {
                Route::get('/', [LessonsAdminController::class, 'overview']);
                Route::put('/settings', [LessonsAdminController::class, 'updateSettings']);
                Route::post('/categories', [LessonsAdminController::class, 'storeCategory']);
                Route::put('/categories/{uuid}', [LessonsAdminController::class, 'updateCategory']);
                Route::delete('/categories/{uuid}', [LessonsAdminController::class, 'destroyCategory']);
                Route::post('/', [LessonsAdminController::class, 'store']);
                Route::put('/{uuid}', [LessonsAdminController::class, 'update']);
                Route::delete('/{uuid}', [LessonsAdminController::class, 'destroy']);
            });

            Route::middleware('permission:badges.manage')->group(function (): void {
                Route::post('/badges', [BadgeAdminController::class, 'store']);
                Route::put('/badges/{uuid}', [BadgeAdminController::class, 'update']);
                Route::delete('/badges/{uuid}', [BadgeAdminController::class, 'destroy']);
            });

            // 🔄 1.1.0 — التقاريرُ والإحصائياتُ بمحرّكَي اللوحة، لا من مخزن الجهاز.
            Route::middleware('permission:reports.view')->group(function (): void {
                Route::get('/reports', [ReportController::class, 'report']);
                Route::get('/stats', [ReportController::class, 'stats']);
            });

            // ✅ م.6.5 — الفجوة المسمّاة منذ م.6.2: المناهج بلا نقطة.
            Route::middleware('permission:curricula.manage')->group(function (): void {
                Route::post('/curricula', [CurriculumAdminController::class, 'store']);
                Route::put('/curricula/{uuid}', [CurriculumAdminController::class, 'update']);
                Route::post('/curricula/{uuid}/items', [CurriculumAdminController::class, 'storeItem']);
                Route::put('/curriculum-items/{uuid}', [CurriculumAdminController::class, 'updateItem']);
                Route::delete('/curriculum-items/{uuid}', [CurriculumAdminController::class, 'destroyItem']);
            });
        });

        Route::middleware('role:teacher')->prefix('/teacher')->group(function (): void {
            Route::get('/circles', [TeacherController::class, 'circles']);
            Route::get('/sessions/{date}', [TeacherController::class, 'session']);
            Route::get('/announcements', [TeacherController::class, 'announcements']);
            // سجلُّ السبر: يُقرأ ويُكتب بالشبكة (بلا طابورٍ ولا جدولٍ في drift).
            Route::get('/exams', [TeacherController::class, 'exams']);
            // وإجراءُ الاختبار إذنٌ من بطاقة الأستاذ (Teacher::PERMISSIONS) فوق صلاحية الإنجاز.
            Route::post('/exams', [TeacherController::class, 'storeExam'])->middleware(['permission:progress.manage', 'permission:exams.conduct']);
        });

        Route::middleware('role:guardian')->prefix('/guardian')->group(function (): void {
            Route::get('/children', [GuardianController::class, 'children']);
            Route::get('/children/{student}/attendance', [GuardianController::class, 'childAttendance']);
            // ✅ م.7.1 — نقطتان جديدتان. وليُّ الأمر خارجَ `sync/pull` عمداً
            // (القرار 0.1 في PHASE-7-STAGES.MD)، فما كان يصله في التيّار — حالةُ
            // إذنه وتقدُّمُ حفظِ ابنه — صار له نقطتُه.
            Route::get('/children/{student}/progress', [GuardianController::class, 'childProgress']);
            // الجانب السلوكي: ملاحظات التفقّد والصفات ونقاط السلوك.
            Route::get('/children/{student}/behavior', [GuardianController::class, 'childBehavior']);
            // سجلُّ تسميع الابن — تحت شريط الأجزاء في لسان «الحفظ».
            Route::get('/children/{student}/recitations', [GuardianController::class, 'childRecitations']);
            // سجلُّ سبر الابن — تحت سجلّ التسميع في لسان «الحفظ».
            Route::get('/children/{student}/exams', [GuardianController::class, 'childExams']);
            // م.10.1 — أوسمةُ الابن وجدارُ شرف حلقته.
            Route::get('/children/{student}/badges', [GuardianController::class, 'childBadges']);
            // م.10.2 — ملفُّ الابن القرائي (يعيد 404 إن كانت المكتبة موقوفة).
            Route::get('/children/{student}/library', [GuardianController::class, 'childLibrary']);
            // ✅ م.12.1 — سجلُّ الابن في الدروس الجماعية.
            Route::get('/children/{student}/lessons', [GuardianController::class, 'childLessons']);
            Route::get('/excuses', [GuardianController::class, 'excuses']);
            Route::get('/announcements', [GuardianController::class, 'announcements']);
            Route::post('/excuses', [GuardianController::class, 'submitExcuse']);
        });

        Route::middleware('role:student')->prefix('/student')->group(function (): void {
            Route::get('/me/attendance', [StudentSelfController::class, 'attendance']);
            Route::get('/me/progress', [StudentSelfController::class, 'progress']);
            Route::get('/me/recitations', [StudentSelfController::class, 'recitations']);
            Route::get('/me/exams', [StudentSelfController::class, 'exams']);
            // ✅ م.8.1 — ثلاثٌ جديدة. الطالبُ خارجَ `sync/pull` كوليّ الأمر
            // (§1.1 في PHASE-8-STAGES.MD)، **والرتبةُ تُحسب في الخادم** فلا يصل
            // جهازَه صفُّ زميلٍ واحد.
            Route::get('/me/standing', [StudentSelfController::class, 'standing']);
            Route::get('/me/behavior', [StudentSelfController::class, 'behavior']);
            Route::get('/me/points', [StudentSelfController::class, 'points']);
            Route::get('/me/announcements', [StudentSelfController::class, 'announcements']);
            // م.10.1 — خزانةُ أوسمته وجدارُ شرف حلقته (بالأسماء: قرارُ المالك 2026-11-04).
            Route::get('/me/badges', [StudentSelfController::class, 'badges']);
            // م.10.2 — «مكتبتي»: ملفّه القرائي، وتصفّحُ الفهرس، ولوحةُ مستواه.
            Route::get('/me/library', [StudentSelfController::class, 'library']);
            // ✅ م.12.1 — سجلُّه في الدروس الجماعية.
            Route::get('/me/lessons', [StudentSelfController::class, 'lessons']);
            Route::get('/me/library/catalog', [StudentSelfController::class, 'libraryCatalog']);
            Route::get('/me/library/leaderboard', [StudentSelfController::class, 'libraryLeaderboard']);
        });
    });
});
