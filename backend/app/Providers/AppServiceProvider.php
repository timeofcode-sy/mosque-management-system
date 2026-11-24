<?php

namespace App\Providers;

use App\Actions\EvaluateMilestoneBadges;
use App\Contracts\PushNotifier;
use App\Enums\PanelRole;
use App\Models\Circle;
use App\Models\JuzExam;
use App\Models\MemorizationLog;
use App\Models\PersonalAccessToken;
use App\Models\Student;
use App\Models\StudentCurriculumProgress;
use App\Models\Teacher;
use App\Models\User;
use App\Notifications\FcmPushNotifier;
use App\Notifications\NullPushNotifier;
use App\Support\AccountAdministration;
use App\Support\Demo;
use App\Support\InstituteDatabase;
use App\Support\InstituteFeatures;
use App\Support\InstituteLimits;
use App\Support\SyncRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Kreait\Firebase\Contract\Messaging;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;
use Spatie\Permission\PermissionRegistrar;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // سياق تسجيل التغييرات حالةُ طلبٍ لا حالةُ نموذج: SyncPush يضبطه مرّة لكل عملية،
        // ومراقبُ RecordsSyncChanges يقرؤه من حيث لا يملك تمرير وسيط. ولذلك نسخةٌ واحدة.
        $this->app->singleton(SyncRecorder::class);

        // ✅ م.11.1 — نسخةٌ واحدة: هي التي تعرف أيَّ ملفِّ معهدٍ يحمله الاتصالُ الآن، ومسارَ المركزية قبل أن يُبدَّل.
        $this->app->singleton(InstituteDatabase::class);

        $this->bindPushNotifier();

        // 🔄 1.1.0 — قبل إقلاع مزوّدات الحزم: فحصُ Spatie (Gate::before) يمنح الصلاحيةَ بالدور ويُنهي الفحص، فلا بدّ أن
        // يسبقه منعُ مشرف المعاهد المطّلع.
        $this->app->booting(fn () => $this->configureRegionViewers());

        // ✅ م.11.5c — وكذا ميزاتُ المعهد المطفأة: تُحجب قبل أن يمنحها Spatie بالدور.
        $this->app->scoped(InstituteFeatures::class);
        $this->app->booting(fn () => Gate::before(
            fn (User $user, string $ability): ?bool => $this->app->make(InstituteFeatures::class)->gate($user, $ability),
        ));
    }

    /**
     * قناةُ الإشعار الفوري — ✅ م.7.4.
     *
     * 🔑 **تُختار بوجود بيانات الاعتماد لا بعلَمٍ يدوي**: معهدٌ بلا حساب Firebase
     * يعمل كاملاً بقناةٍ صامتة، ولا يحتاج أحدٌ أن يتذكّر إطفاء مفتاحٍ ثانٍ. وعلَمٌ
     * منفصل عن الواقع يعني حالتين تفترقان — `FIREBASE_ENABLED=true` وبلا ملفّ
     * اعتماد ⇒ استثناءٌ عند أوّل غيابٍ يُسجَّل.
     *
     * والملفُّ يُفحَص وجودُه لا اسمُه: مسارٌ مضبوطٌ في `.env` إلى ملفٍّ لم يُنسَخ
     * إلى الخادم هو بالضبط الحالةُ التي تقع عند النشر.
     */
    private function bindPushNotifier(): void
    {
        $this->app->bind(PushNotifier::class, function (): PushNotifier {
            $credentials = config('firebase.projects.app.credentials');

            if (! is_string($credentials) || ! is_file(base_path($credentials)) && ! is_file($credentials)) {
                return new NullPushNotifier;
            }

            return new FcmPushNotifier($this->app->make(Messaging::class));
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // آخرُ استعمالٍ للرمز مرّةً كلَّ عشر دقائق لا مع كل طلب (PersonalAccessToken).
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        $this->configureInstituteDatabases();
        $this->configureDefaults();
        $this->configureGlobalRoles();
        $this->configureTeacherPermissions();
        $this->configureRateLimits();
        $this->configureBadgeTriggers();
        $this->configureInstituteLimits();
        $this->configureLivewire();
    }

    /**
     * ✅ م.11.1 — كلُّ اتصالٍ بملف معهدٍ تُلحق به القاعدةُ المركزية (InstituteDatabase). في `single` لا يُحسم
     * معهدٌ على الاتصال أبداً، فيعود المستمعُ من أوّل سطر.
     */
    private function configureInstituteDatabases(): void
    {
        Event::listen(ConnectionEstablished::class, fn (ConnectionEstablished $event) => $this->app
            ->make(InstituteDatabase::class)
            ->attachCentral($event));

        // ✅ م.11.2 — كلُّ طلبٍ يبدأ على المركزية، ولو خدمت العمليةُ طلباً قبله.
        Event::listen(RequestHandled::class, fn () => $this->app->make(InstituteDatabase::class)->reset());
    }

    /**
     * 🔄 1.3.0 — صلاحياتُ الصفحة تُفحص مع كل فعلٍ فيها، لا عند فتحها وحده.
     *
     * Livewire يعيد على طلبات التحديث (`/livewire/update`) قائمتَه من الوسطاء (الدخول، و`can`…) دون وسطاء
     * Spatie: فمشرفٌ نُزعت صلاحيتُه وصفحتُه مفتوحة كان يُكمل الحفظَ والحذفَ فيها حتى يعيد تحميلها. وفريقُ
     * Spatie يُضبط قبلها لأن طلبَ التحديث يمرّ بمجموعة web (SetPanelInstituteScope).
     */
    private function configureLivewire(): void
    {
        Livewire::addPersistentMiddleware([
            PermissionMiddleware::class,
            RoleMiddleware::class,
            RoleOrPermissionMiddleware::class,
        ]);
    }

    /**
     * شاراتُ العتبة تُفحص بعد كلّ ما يغيّر مقياساً لطالب — م.10.1.
     *
     * في الطابور بعد اكتمال المعاملة: تسميعٌ يُحفظ من دفعة مزامنة لا ينتظر حسابَ الأوسمة، ولا
     * يسقط إن تعثّر. والمسحُ الليلي (`mousqe:award-badges`) يلتقط ما فات.
     */
    /**
     * ✅ م.11.5 — حدودُ المعهد عند إنشاء الصفّ نفسه: لوحةٌ أو API أو مزامنةٌ أو استيراد، لا يفلت منها طريق.
     */
    private function configureInstituteLimits(): void
    {
        Student::creating(fn (Student $student) => InstituteLimits::assertCanAdd($student->institute_id, 'students'));
        Teacher::creating(fn (Teacher $teacher) => InstituteLimits::assertCanAdd($teacher->institute_id, 'teachers'));
        Circle::creating(fn (Circle $circle) => InstituteLimits::assertCanAdd($circle->institute_id, 'circles'));
    }

    private function configureBadgeTriggers(): void
    {
        $evaluate = static function (Model $record): void {
            $studentId = $record->getAttribute('student_id');

            if ($studentId === null) {
                return;
            }

            dispatch(static function () use ($studentId): void {
                $student = Student::find($studentId);

                if ($student !== null) {
                    app(EvaluateMilestoneBadges::class)->forStudent($student);
                }
            })->afterCommit();
        };

        foreach ([MemorizationLog::class, StudentCurriculumProgress::class, JuzExam::class] as $model) {
            $model::saved($evaluate);
        }
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        // خلف CDN الاستضافة قد يصل الطلبُ إلى الخادم بـ http فتُولَّد الروابطُ والأصولُ بـ http على صفحةٍ https
        // («محتوى مختلط» يحجبه المتصفّح). وعنوانُ التطبيق https هو الحَكَم.
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        // نسخةُ العرض وحدها تمسح قاعدتها في الإنتاج (demo:reset كلَّ ليلة).
        DB::prohibitDestructiveCommands(
            app()->isProduction() && ! Demo::enabled(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    /**
     * السقفُ الخارجي على `POST /auth/login` — ✅ م.9.1.
     *
     * 🔑 **غايتُه غيرُ غايةِ القفل في `AuthController`.** ذاك يمنع التخمينَ على
     * حساب، وهذا يمنع **الإغراق**: `bcrypt` باثنتي عشرة جولة يكلّف الخادمَ نحوَ
     * عُشر ثانيةٍ لكل محاولة، فنقطةُ دخولٍ بلا سقفٍ سلاحُ استنزافٍ للمعالج
     * لا يحتاج صاحبُه أن يعرف اسمَ حسابٍ واحد.
     *
     * 🔑 **وستّون في الدقيقة لا خمس.** المعهدُ كلُّه خلف عنوانٍ واحد (شبكةُ
     * المسجد)، فالسقفُ الضيّق ههنا يقفل الجماعةَ لا المهاجم. وستّون تعلو فوق كلِّ
     * استعمالٍ بشريٍّ محتمَل — حتى يومَ التسجيل حين يدخل الطلابُ معاً — وتُبقي
     * الكلفةَ القصوى ستَّ ثوانٍ من المعالج في الدقيقة.
     *
     * 🔴 **واسمُه `api-login` لا `login`.** الاسمُ الثاني مأخوذٌ: فورتيفاي يسجّله
     * لدخول اللوحة بخمسٍ في الدقيقة، و[FortifyServiceProvider] يُقلع **بعد** هذا
     * المزوّد (`bootstrap/providers.php`)، فتسجيلُه يطمس تسجيلَنا بلا تحذيرٍ ولا
     * خطأ — `RateLimiter::for` استبدالٌ صامت لا إضافة.
     *
     * 🔑 **والخطرُ في أن الطمسَ يُبقي القفلَ عاملاً ويُضعفه**: كِلا التسجيلين
     * يقفل، فاختبارُ «هل يُقفَل بعد خمس؟» يمرّ في الحالتين. لكنّ نافذة فورتيفاي
     * **دقيقةٌ** ونافذتَنا **ربعُ ساعة**، فالطمسُ يعطي المهاجمَ ثلاثمئة محاولةٍ
     * في الساعة بدل عشرين — إضعافٌ خمسةَ عشرَ ضعفاً لا يُسقط اختباراً واحداً.
     * وكشفه أن الرسالة العائدة كانت رسالةَ لارافيل العامّة لا «أعِد المحاولة بعد
     * ربع ساعة» التي يكتبها [AuthController]: **النصُّ هو الذي دلّ على أنّ
     * الحارسَ غيرُ الحارس.**
     */
    protected function configureRateLimits(): void
    {
        RateLimiter::for('api-login', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));

        // ✅ م.11.6 — «أنشئ معهدك» (الموقع والتطبيق معاً): ثلاثةُ معاهد في الساعة من عنوانٍ واحد تكفي مسجداً وجاره.
        RateLimiter::for('signup', fn (Request $request) => Limit::perHour(3)->by('signup|'.$request->ip()));

        /**
         * السقفُ العامّ على الـ API بعد الدخول — مئةٌ وعشرون في الدقيقة لكل حساب، وثلاثمئة لسحب المزامنة.
         *
         * 🔑 **الاستعمالُ الحقيقيّ دونه بكثير:** شاشةٌ تُفتح بطلبين أو ثلاثة، والمزامنةُ الدورية كلَّ دقيقتين
         * طلبان. والسقفُ لحسابٍ مسروق أو تطبيقٍ معطوب يدور في حلقة: مئةٌ وعشرون (طلبان في الثانية) لا
         * تستنزف خادماً يخدم نحو مئةٍ وخمسين طلباً في الثانية (docs/load-test)، وستّمئةٌ كانت تبلغ ذلك
         * بخمسة حساباتٍ فقط.
         *
         * و`sync/pull` وحده أوسع: المزامنةُ الأولى لجهازٍ جديد تسحب صفحاتٍ متتابعةً من خمسمئة تغيير.
         * وإن بلغ السقفَ توقّف السحبُ عند آخر صفحةٍ حُفظت واستأنف في الدورة التالية، فلا يضيع شيء.
         * وبلا حسابٍ (الدخولُ والتحديثات، ولها سقوفُها الأضيق) فبالعنوان.
         */
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute($request->is('api/v1/sync/pull') ? 300 : 120)
            ->by(($request->is('api/v1/sync/pull') ? 'pull|' : 'api|').($request->user()?->getAuthIdentifier() ?? $request->ip())));
    }

    /**
     * صلاحياتُ الأستاذ الفردية (Teacher::PERMISSIONS): إجراءُ الاختبارات وتسميعُ الحديث والمتون.
     * الدورُ يمنحها للمشرف فما فوق، والأستاذُ يُؤذن له بكلٍّ منها من بطاقته.
     *
     * فحصُ spatie يسبق هذا ويعيد null لمن لا يملك الصلاحية بدوره، فيصل الفحصُ إلى هنا
     * فيُقرأ إذنُ الأستاذ من صفّه — في معهده وحده، فالإذنُ إذنُ معهدٍ لا إذنُ حساب.
     */
    protected function configureTeacherPermissions(): void
    {
        foreach (Teacher::PERMISSIONS as $permission => $column) {
            Gate::define($permission, function (User $user) use ($column): bool {
                $teacher = $user->teacher;
                $institute = app(PermissionRegistrar::class)->getPermissionsTeamId();

                return $teacher !== null
                    && ($institute === null || (int) $institute === $teacher->institute_id)
                    && (bool) $teacher->{$column};
            });
        }
    }

    /**
     * المبرمج والمشرف الأعلى فوق نطاق المعاهد.
     *
     * أدوارهما مسنَدة خارج كل معهد (User::GLOBAL_TEAM_ID) فلا تراها فحوص spatie
     * المقيّدة بالمعهد الحالي، ومن ثمّ لا سبيل إليها إلا من هنا.
     *
     * إرجاع null لا false أمرٌ جوهري: false من Gate::before ينهي الفحص ويمنع الجميع،
     * بينما null يعني «لا رأي لي» فيتابع الفحص طريقه المعتاد.
     *
     * وحدها system.debug تسقط إلى الفحص المعتاد للمشرف الأعلى — أدوات المبرمج له وحده،
     * وهذا هو الفرق الوحيد بين الدورين.
     */
    protected function configureGlobalRoles(): void
    {
        Gate::before(function (User $user, string $ability): ?bool {
            if ($user->hasGlobalRole('developer')) {
                return true;
            }

            if ($user->hasGlobalRole('super_admin') && $ability !== 'system.debug') {
                return true;
            }

            return null;
        });
    }

    /**
     * 🔄 1.1.0 — مشرفُ معاهد لم يأذن له المبرمج بالإدارة يطّلع ولا يكتب: صلاحياتُ القراءة وحدها في معاهده — في اللوحة
     * والـAPI وما يصل التطبيقاتِ في `user.permissions`. و`false` تنهي الفحص عمداً — منعٌ لا «لا رأي لي».
     */
    protected function configureRegionViewers(): void
    {
        Gate::before(function (User $user, string $ability): ?bool {
            if ($user->manages_institutes === false
                && ! in_array($ability, self::READ_ONLY_ABILITIES, true)
                && AccountAdministration::topRole($user) === PanelRole::RegionSupervisor) {
                return false;
            }

            return null;
        });
    }

    /**
     * ما يبقى لمشرف المعاهد في وضع الاطّلاع: القراءةُ والتقاريرُ وطباعةُ البطاقات وسحبُ المزامنة.
     *
     * @var array<int, string>
     */
    public const READ_ONLY_ABILITIES = [
        'institutes.view', 'institutes.overview', 'courses.view', 'circles.view', 'students.view', 'teachers.view',
        'guardians.view', 'attendance.view', 'progress.view', 'evaluations.view', 'reports.view', 'reports.export',
        'announcements.view', 'users.view', 'credentials.export', 'sync.pull',
    ];
}
