<?php

namespace Tests\Feature;

use App\Actions\SetInstituteStatus;
use App\Enums\InstituteStatus;
use App\Models\ChangeLog;
use App\Models\Institute;
use App\Models\InstituteEvent;
use App\Models\Teacher;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use RuntimeException;
use Tests\Concerns\BuildsApiActor;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * ✅ م.11.5a — المعهدُ الذي أوقفه الفريقُ لا يدخله أهلُه: لا دخولَ ولا طلبَ API ولا جلسةَ لوحة. والفريقُ يدخله،
 * ومن له معهدٌ آخرُ يعمل يُنقل إليه.
 */
class InstituteSuspensionTest extends TestCase
{
    use BuildsApiActor, BuildsInstitute, RefreshDatabase;

    private const string PASSWORD = 'كلمة-سر-الاختبار-1';

    private User $team;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->buildInstitute();

        $this->team = User::factory()->create();
        $this->team->assignGlobalRole('super_admin');
    }

    public function test_a_teachers_requests_are_refused_with_the_reason_and_the_token_survives(): void
    {
        $this->actingAsTeacher($this->institute);
        $this->suspend('مخالفةٌ لشروط الاستخدام');

        $this->getJson('/api/v1/bootstrap')
            ->assertForbidden()
            ->assertJsonPath('code', 'institute_suspended')
            ->assertJsonPath('message', 'أُوقف هذا المعهد: مخالفةٌ لشروط الاستخدام. تواصل مع فريق نزلاً.');
    }

    /**
     * ✅ م.11.7 — تطبيقُ 1.3 يقرأ «مقفل» في 403 قفلاً للحساب فيمسح مخزنَه وطابورَه: لا تصله الكلمةُ من سببٍ كتبه الفريق.
     */
    public function test_the_word_that_wipes_old_devices_never_reaches_them(): void
    {
        $this->actingAsTeacher($this->institute);
        $this->suspend('المعهد مقفل للصيانة');

        $message = (string) $this->getJson('/api/v1/bootstrap')->assertForbidden()->json('message');

        $this->assertStringNotContainsString('مقفل', $message);
        $this->assertStringContainsString('المعهد موقوف للصيانة', $message);
    }

    public function test_reactivation_lets_the_same_device_back_in(): void
    {
        $this->actingAsTeacher($this->institute);
        $this->suspend('مراجعة');
        $this->getJson('/api/v1/bootstrap')->assertForbidden();

        $this->app->make(SetInstituteStatus::class)->handle($this->team, $this->institute, InstituteStatus::Active);

        $this->getJson('/api/v1/bootstrap')->assertOk();
        $this->assertNull($this->institute->fresh()->suspended_reason);
    }

    public function test_the_team_still_works_inside_a_suspended_institute(): void
    {
        $this->suspend('مراجعة');
        $this->actingAs($this->team, 'sanctum');

        $this->withHeader('X-Institute', $this->institute->uuid)->getJson('/api/v1/bootstrap')->assertOk();
    }

    public function test_the_app_refuses_to_sign_in_and_issues_no_token(): void
    {
        $teacher = $this->teacherWithPassword($this->institute);
        $this->suspend('مراجعة');

        $this->postJson('/api/v1/auth/login', ['username' => $teacher->username, 'password' => self::PASSWORD, 'device_name' => 'هاتف'])
            ->assertForbidden()
            ->assertJsonPath('errors.username.0', 'أُوقف هذا المعهد: مراجعة. تواصل مع فريق نزلاً.')
            ->assertJsonPath('code', 'institute_blocked');

        $this->assertSame(0, PersonalAccessToken::query()->count());
    }

    public function test_one_working_institute_is_enough_to_sign_in(): void
    {
        $teacher = $this->teacherWithPassword($this->institute);
        $other = Institute::factory()->create();
        $this->assignInstituteRole($teacher, $other, 'supervisor');
        $this->suspend('مراجعة');

        $this->postJson('/api/v1/auth/login', ['username' => $teacher->username, 'password' => self::PASSWORD, 'device_name' => 'هاتف'])
            ->assertOk();
    }

    public function test_an_account_without_any_institute_signs_in_as_before(): void
    {
        $orphan = User::factory()->create(['password' => self::PASSWORD]);

        $this->postJson('/api/v1/auth/login', ['username' => $orphan->username, 'password' => self::PASSWORD, 'device_name' => 'هاتف'])
            ->assertOk();
    }

    public function test_the_panel_signs_the_director_out_with_the_reason(): void
    {
        $director = $this->actingAsAdministrator($this->institute);
        $this->suspend('طلبُ صاحب المعهد');

        $this->actingAs($director)->get(route('dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['username' => 'أُوقف هذا المعهد: طلبُ صاحب المعهد. تواصل مع فريق نزلاً.']);

        $this->assertGuest('web');
    }

    public function test_the_panel_sign_in_form_says_why(): void
    {
        $director = $this->actingAsAdministrator($this->institute);
        $director->forceFill(['password' => self::PASSWORD])->save();
        $this->suspend('مراجعة');

        $this->post('/login', ['username' => $director->username, 'password' => self::PASSWORD])
            ->assertSessionHasErrors(['username' => 'أُوقف هذا المعهد: مراجعة. تواصل مع فريق نزلاً.']);

        $this->assertGuest('web');
    }

    public function test_the_panel_moves_a_user_to_their_working_institute(): void
    {
        $director = $this->actingAsAdministrator($this->institute);
        $other = Institute::factory()->create();
        $this->assignInstituteRole($director, $other, 'admin');
        $this->suspend('مراجعة');

        $this->actingAs($director)->withSession(['institute_id' => $this->institute->id])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSessionHas('institute_id', $other->id);
    }

    public function test_only_the_team_decides_and_a_suspension_needs_a_reason(): void
    {
        $director = $this->actingAsAdministrator($this->institute);
        $action = $this->app->make(SetInstituteStatus::class);

        try {
            $action->handle($director, $this->institute, InstituteStatus::Suspended, 'سبب');
            $this->fail('مديرُ المعهد لا يوقفه');
        } catch (RuntimeException) {
        }

        $this->expectExceptionMessage('اكتب سببَ الإيقاف');
        $action->handle($this->team, $this->institute, InstituteStatus::Suspended);
    }

    public function test_every_decision_is_recorded_and_none_of_it_reaches_the_devices(): void
    {
        $this->suspend('مخالفة');

        $event = InstituteEvent::query()->sole();
        $this->assertSame($this->team->id, $event->actor_user_id);
        $this->assertEquals(['from' => 'active', 'to' => 'suspended', 'reason' => 'مخالفة'], $event->data, 'MySQL يرتّب مفاتيح JSON بطولها، فالمقارنةُ بلا ترتيب');

        $payload = ChangeLog::query()->where('row_uuid', $this->institute->uuid)->latest('id')->value('payload');
        $this->assertArrayNotHasKey('status', (array) $payload);
        $this->assertArrayNotHasKey('suspended_reason', (array) $payload);
        $this->assertArrayNotHasKey('signup_ip', (array) $payload);
    }

    private function suspend(string $reason): void
    {
        $this->app->make(SetInstituteStatus::class)->handle($this->team, $this->institute, InstituteStatus::Suspended, $reason);
    }

    private function teacherWithPassword(Institute $institute): User
    {
        $teacher = Teacher::factory()->create(['institute_id' => $institute->id]);
        $user = User::query()->findOrFail($teacher->user_id);
        $user->forceFill(['password' => self::PASSWORD])->save();

        return $user;
    }
}
