<?php

namespace Tests\Feature\Api;

use App\Models\Guardian;
use App\Models\Institute;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\App;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * 🔄 1.3.1 — كلُّ دورٍ يدخل التطبيقَ الواحد: الدخولُ يردّ أدوارَ الحساب، وبها يختار التطبيقُ صفتَه.
 *
 * كان المبرمجُ والمشرفُ الأعلى يُردّان: دوراهما «عابران» (فريقُ `GLOBAL_TEAM_ID`)، و`identity` يقرأ أدوارَ
 * المعهد وحده، فيصل التطبيقَ حسابٌ بلا دور ⇒ «هذا الحساب لا يحمل صفة».
 */
class LoginRolesTest extends TestCase
{
    use BuildsInstitute, RefreshDatabase;

    private const PASSWORD = 'Login-roles-1!';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildInstitute();
        $this->app['auth']->forgetGuards();
    }

    private function inInstitute(User $user, string $role, ?Institute $institute = null): User
    {
        App::make(PermissionRegistrar::class)->setPermissionsTeamId(($institute ?? $this->institute)->id);
        $user->assignRole($role);

        return $user;
    }

    private function newUser(): User
    {
        return User::factory()->create(['password' => self::PASSWORD]);
    }

    /**
     * @return array<string, mixed>
     */
    private function signIn(User $user): array
    {
        $response = $this->postJson('/api/v1/auth/login', [
            'username' => $user->username,
            'password' => self::PASSWORD,
            'device_name' => 'نزلاً · test',
        ])->assertOk();

        // كما يفعل التطبيق بعد الدخول: لقطةُ المعهد بالتوكن الجديد.
        $this->app['auth']->forgetGuards();
        $this->withToken($response->json('token'))->getJson('/api/v1/bootstrap')->assertOk();
        $this->app['auth']->forgetGuards();

        return $response->json('user');
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function everyRole(): array
    {
        return [
            'developer' => ['developer'],
            'super_admin' => ['super_admin'],
            'region_supervisor' => ['region_supervisor'],
            'admin' => ['admin'],
            'supervisor' => ['supervisor'],
            'teacher' => ['teacher'],
            'guardian' => ['guardian'],
            'student' => ['student'],
        ];
    }

    #[DataProvider('everyRole')]
    public function test_every_role_signs_in_with_its_role_named(string $role): void
    {
        $user = $this->newUser();

        match ($role) {
            'developer', 'super_admin' => $user->assignGlobalRole($role),
            'teacher' => Teacher::factory()->create(['institute_id' => $this->institute->id, 'user_id' => $user->id]),
            'guardian' => Guardian::factory()->create(['institute_id' => $this->institute->id, 'user_id' => $user->id]),
            'student' => Student::factory()->create(['institute_id' => $this->institute->id, 'user_id' => $user->id]),
            default => null,
        };

        if (! in_array($role, User::GLOBAL_ROLES, true)) {
            $this->inInstitute($user, $role);
        }

        $this->assertContains($role, $this->signIn($user->refresh())['roles']);
    }

    /** مشرفُ معاهد على معهدين: أدوارُه تصل ولو لم يُختر معهدٌ بعد. */
    public function test_a_region_supervisor_over_two_institutes_still_gets_the_role(): void
    {
        $user = $this->inInstitute($this->newUser(), 'region_supervisor');
        $this->inInstitute($user, 'region_supervisor', Institute::factory()->create());

        $this->assertContains('region_supervisor', $this->signIn($user->refresh())['roles']);
    }

    /** المبرمجُ أستاذٌ في معهدٍ أيضاً: يصل الدوران معاً فيُسأل بأيّ صفةٍ يدخل. */
    public function test_a_developer_who_also_teaches_gets_both_roles(): void
    {
        $user = $this->newUser();
        $user->assignGlobalRole('developer');
        Teacher::factory()->create(['institute_id' => $this->institute->id, 'user_id' => $user->id]);
        $this->inInstitute($user, 'teacher');

        $roles = $this->signIn($user->refresh())['roles'];

        $this->assertContains('developer', $roles);
        $this->assertContains('teacher', $roles);
    }
}
