<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Tests\Concerns\BuildsApiActor;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * 🔄 1.3.0 — مصفوفةُ الوصول: كلُّ مسارٍ في الـ API محروسٌ بصلاحيته أو دوره، ومَن لا يحملهما يُردّ بـ403.
 *
 * تُبنى من جدول المسارات نفسِه لا من قائمةٍ تُكتب باليد: مسارٌ يُضاف غداً يدخلها وحده، ومسارٌ أُضيف بلا حارسٍ
 * يُسقطها ([test_every_authenticated_route_is_guarded_or_self_scoped]).
 */
class RouteAccessMatrixTest extends TestCase
{
    use BuildsApiActor, BuildsInstitute, RefreshDatabase;

    /** مساراتٌ بعد الدخول بلا صلاحية، وكلٌّ منها لا يقرأ إلا ما يخصّ صاحبَ التوكن. */
    private const SELF_SCOPED = [
        'api/v1/auth/logout',
        'api/v1/auth/me',
        'api/v1/auth/account',
        'api/v1/bootstrap',
        'api/v1/devices/register',
        'api/v1/institutes',
    ];

    private const PUBLIC = [
        'api/v1/auth/login',
        // ✅ م.11.6 — «أنشئ معهدك»: عامٌّ عمداً، وحرّاسُه الحدُّ على العنوان والمصيدة و Turnstile (SignupApiTest).
        'api/v1/signup',
        'api/v1/app-updates/check',
        'api/v1/app-updates/{uuid}/download',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildInstitute();
        // مئاتُ الطرقات من حسابٍ واحد تتجاوز سقفَ الـ API (120 في الدقيقة)؛ والسقفُ له اختباراتُه.
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    /**
     * @return array<int, Route>
     */
    private function apiRoutes(): array
    {
        return array_values(array_filter(
            Router::getRoutes()->getRoutes(),
            fn (Route $route) => str_starts_with($route->uri(), 'api/v1/'),
        ));
    }

    /**
     * @return array{permissions: array<int, string>, roles: array<int, string>}
     */
    private function guardsOf(Route $route): array
    {
        $guards = ['permissions' => [], 'roles' => []];

        foreach (Router::gatherRouteMiddleware($route) as $middleware) {
            if (! is_string($middleware)) {
                continue;
            }

            [$class, $arguments] = array_pad(explode(':', $middleware, 2), 2, '');

            if ($class === PermissionMiddleware::class) {
                array_push($guards['permissions'], ...explode('|', explode(',', $arguments)[0]));
            } elseif ($class === RoleMiddleware::class) {
                array_push($guards['roles'], ...explode('|', explode(',', $arguments)[0]));
            }
        }

        return $guards;
    }

    public function test_every_authenticated_route_is_guarded_or_self_scoped(): void
    {
        $unguarded = [];

        foreach ($this->apiRoutes() as $route) {
            if (in_array($route->uri(), [...self::SELF_SCOPED, ...self::PUBLIC], true)) {
                continue;
            }

            $guards = $this->guardsOf($route);

            if ($guards['permissions'] === [] && $guards['roles'] === []) {
                $unguarded[] = implode('|', $route->methods()).' '.$route->uri();
            }
        }

        $this->assertSame([], $unguarded, 'مساراتٌ بلا صلاحيةٍ ولا دور.');
    }

    /** 🔄 1.3.0 — الخروجُ بجلسة الويب (TransientToken) كان يسقط بـ500: لا توكنَ مخزَّناً يُحذف. */
    public function test_logging_out_of_a_web_session_through_the_api_does_not_fail(): void
    {
        $this->postJson('/api/v1/auth/logout')->assertOk();
    }

    public function test_only_the_public_routes_answer_without_a_token(): void
    {
        // buildInstitute يُدخل مشرفَ اللوحة بجلسة الويب، وSanctum يقبلها؛ فتُنسى قبل الطرق.
        $this->app['auth']->forgetGuards();

        foreach ($this->apiRoutes() as $route) {
            if (in_array($route->uri(), self::PUBLIC, true)) {
                continue;
            }

            $method = $route->methods()[0];
            $uri = '/'.preg_replace('/\{[^}]+\}/', (string) Str::uuid(), $route->uri());

            $status = $this->json($method, $uri)->getStatusCode();

            // مسارٌ يقيّد معاملَه بنمط (`backups/{name}`) لا يطابقه uuid: لا يصل إلى شيءٍ أصلاً.
            $this->assertContains($status, $route->wheres === [] ? [401] : [401, 404], "{$method} {$uri}");
        }
    }

    /**
     * كلُّ مسارٍ محروس يُطرق بحسابٍ لا يحمل صلاحيتَه ولا دورَه: أستاذٌ (له بعضُ الصلاحيات) ووليُّ أمر.
     */
    public function test_an_account_without_the_permission_or_role_is_refused_everywhere(): void
    {
        $teacher = $this->actingAsTeacher($this->institute);
        $teacherUser = User::findOrFail($teacher->user_id);
        $guardianUser = User::findOrFail($this->actingAsGuardian()->user_id);
        $checked = 0;

        foreach ([$teacherUser, $guardianUser] as $user) {
            foreach ($this->apiRoutes() as $route) {
                $guards = $this->guardsOf($route);

                if ($guards['permissions'] === [] && $guards['roles'] === []) {
                    continue;
                }

                $this->assignInstituteRole($user, $this->institute, $user->is($teacherUser) ? 'teacher' : 'guardian');
                Sanctum::actingAs($user->fresh(), ['*']);

                $allowedByPermission = $guards['permissions'] !== [] && $user->fresh()->canAny($guards['permissions']);
                $allowedByRole = $guards['roles'] !== [] && $user->fresh()->hasAnyRole($guards['roles']);

                if ($allowedByPermission || $allowedByRole) {
                    continue;
                }

                $method = $route->methods()[0];
                $uri = '/'.preg_replace('/\{[^}]+\}/', (string) Str::uuid(), $route->uri());

                // 404 من ربط النموذج في المسار، يقع قبل وسيط الصلاحية: لا يصل المحروسَ ولا يكشف عنه شيئاً.
                $this->assertContains($this->json($method, $uri)->getStatusCode(), [403, 404], "{$user->username}: {$method} {$uri}");
                $checked++;
            }
        }

        // أكثرُ المسارات خارج يد الأستاذ ووليّ الأمر: لو لم يُفحص منها شيء لَكانت المصفوفةُ لا تقيس شيئاً.
        $this->assertGreaterThan(100, $checked);
    }
}
