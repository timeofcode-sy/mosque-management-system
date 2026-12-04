<?php

namespace Tests\Feature\Api;

use App\Enums\CourseStatus;
use App\Models\Circle;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Institute;
use App\Models\Shift;
use App\Models\User;
use App\Support\ApiScope;
use App\Support\InstituteTheme;
use App\Support\PointsSettings;
use App\Support\SabrSettings;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsApiActor;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * سطحُ الإدارة في الـ API — البند الثالث في [APPS-FEATURES.md §4.4]، ونطاقُ م.6.2.
 *
 * كان أكبرَ ما يحجب الديسكتوب: المعاهدُ والمستخدمون والأدوارُ وبياناتُ الدخول وبنيةُ
 * الدورة تُكتب من اللوحة مباشرةً بلا نقطةٍ واحدة في `/api/v1` ([CLIENTS.md §2]).
 *
 * وكلُّها REST مباشر لا أنواعَ عملياتٍ في الطابور، بقاعدة [PHASE-6-STAGES.MD §3.1]:
 * من يُنشئ حساباً ينتظر كلمةَ المرور ليطبعها، ولا معنى لطابورٍ يحمل سرّاً إلى وقتٍ
 * لاحق.
 */
class AdminSurfaceTest extends TestCase
{
    use BuildsApiActor, BuildsInstitute, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->buildInstitute();
    }

    public function test_an_institute_admin_creates_a_supervisor_and_receives_the_generated_password_once(): void
    {
        $this->actingAsAdministrator($this->institute, 'admin');

        $response = $this->postJson('/api/v1/admin/users', [
            'first_name' => 'خالد',
            'last_name' => 'المصري',
            'role' => 'supervisor',
        ])->assertCreated();

        $password = $response->json('credentials.password');
        $username = $response->json('credentials.username');

        $this->assertNotEmpty($password);
        $this->assertStringStartsWith('supervisor', (string) $username);

        // الحساب يعمل فعلاً بالكلمة المعروضة — وإلا كانت البطاقة المطبوعة ورقةً بلا معنى.
        $this->postJson('/api/v1/auth/login', [
            'username' => $username,
            'password' => $password,
            'device_name' => 'ديسكتوب المشرف',
        ])->assertOk();
    }

    public function test_nobody_assigns_a_role_above_their_own_through_the_api(): void
    {
        // نفسُ حراسة AssignUserRole::assertAssignable على اللوحة: إخفاءُ الخيار من
        // القائمة ليس حماية، والطلبُ يصل الخادم كيفما بُنيت الواجهة.
        $this->actingAsAdministrator($this->institute, 'admin');

        $this->postJson('/api/v1/admin/users', [
            'first_name' => 'مبرمج',
            'last_name' => 'متسلّل',
            'role' => 'developer',
        ])->assertStatus(422);
    }

    public function test_a_supervisor_sees_the_accounts_but_manages_none(): void
    {
        // الفرقُ بين المشرف ومديرِ المعهد صلاحياتٌ لا نسخةُ برنامج: المشرف يبلغ البطاقاتِ، و🔄 1.1.0 يرى المشرفين
        // ومديري معهده، ولا يُنشئ حساباً ولا يدير بنيةَ الدورة.
        $this->actingAsAdministrator($this->institute, 'supervisor');

        $this->getJson('/api/v1/admin/users')->assertOk();
        $this->getJson('/api/v1/admin/roles')->assertOk()->assertJsonPath('can_manage', false)->assertJsonPath('creatable', []);
        $this->postJson('/api/v1/admin/users', ['first_name' => 'x', 'last_name' => 'y', 'role' => 'supervisor'])->assertForbidden();
        $this->postJson('/api/v1/admin/courses', ['name' => 'دورة', 'starts_on' => '2026-01-01', 'status' => 'draft'])->assertForbidden();
        $this->putJson('/api/v1/admin/institute', ['name' => 'محاولة'])->assertForbidden();

        $this->getJson('/api/v1/admin/credentials')->assertOk();
    }

    public function test_the_role_catalog_comes_from_the_server_not_from_a_copy_in_dart(): void
    {
        $this->actingAsAdministrator($this->institute, 'admin');

        $response = $this->getJson('/api/v1/admin/roles')->assertOk();

        $creatable = collect($response->json('creatable'))->pluck('name')->all();

        $this->assertSame(['supervisor'], $creatable);
        $this->assertNotContains('teacher', $creatable, 'حساباتُ الأستاذ يولّدها النظام مع سجلّه.');
        $this->assertSame('مشرف', $response->json('creatable.0.label'));
    }

    public function test_an_admin_edits_their_institute_colours_and_the_untouched_settings_survive(): void
    {
        $this->actingAsAdministrator($this->institute, 'admin');

        $response = $this->putJson('/api/v1/admin/institute', [
            'name' => 'معهد النور',
            'theme' => ['primary' => '#7d0a0a', 'secondary' => '#ffbf9b', 'surface' => '#ead196'],
        ])->assertOk();

        $this->assertSame('#7d0a0a', $response->json('data.theme.primary'));

        // إعداداتُ النقاط لم تُرسل، فبقيت كما كانت — الحمولةُ الجزئية لا تمسح ما قبلها.
        $this->assertNotEmpty($response->json('data.points'));

        $this->institute->refresh();
        $this->assertSame('#7d0a0a', InstituteTheme::for($this->institute)->toArray()['primary']);
        $this->assertSame('معهد النور', $this->institute->name);
    }

    public function test_the_institute_settings_are_read_from_the_server_and_saved_back(): void
    {
        $this->actingAsAdministrator($this->institute, 'admin');

        $this->getJson('/api/v1/admin/institute')
            ->assertOk()
            ->assertJsonPath('data.sabr.pass_mark', SabrSettings::for($this->institute)->passMark())
            ->assertJsonPath('data.points.attendance.present', 2);

        $this->putJson('/api/v1/admin/institute', [
            'name' => $this->institute->name,
            'sabr' => ['pass_mark' => 70],
            'points' => [
                ...PointsSettings::DEFAULTS,
                'quran_hifz_per_page' => 12,
                'grade_multiplier' => ['excellent' => 100, 'very_good' => 75, 'good' => 50],
            ],
            'students' => ['default_gender' => 'female'],
        ])->assertOk()
            ->assertJsonPath('data.students.default_gender', 'female')
            ->assertJsonPath('data.sabr.pass_mark', 70)
            ->assertJsonPath('data.points.quran_hifz_per_page', 12)
            ->assertJsonPath('data.points.grade_multiplier.very_good', 75);

        $this->actingAsAdministrator($this->institute, 'supervisor');
        $this->getJson('/api/v1/admin/institute')->assertForbidden();
    }

    public function test_creating_an_institute_is_withheld_from_an_institute_admin_and_open_to_a_developer(): void
    {
        // institutes.manage منزوعةٌ من admin عمداً — [APPS-FEATURES.md §4.3].
        $this->actingAsAdministrator($this->institute, 'admin');
        $this->postJson('/api/v1/admin/institutes', ['name' => 'معهد ثانٍ'])->assertForbidden();

        $this->actingAsGlobalRole('developer');

        $uuid = $this->postJson('/api/v1/admin/institutes', [
            'name' => 'معهد الفرقان',
        ])->assertCreated()->json('data.uuid');

        $institute = Institute::query()->where('uuid', $uuid)->firstOrFail();

        // ومعه دورةٌ أولى مسودّة، وإلا استقبل صاحبَه بستّ شاشات تقول «لا دورة جارية».
        $this->assertDatabaseHas('courses', ['institute_id' => $institute->id, 'status' => CourseStatus::Draft->value]);
    }

    public function test_an_admin_deletes_a_circle_over_the_api_unless_students_are_enrolled(): void
    {
        $this->actingAsAdministrator($this->institute, 'admin');

        $busy = $this->makeCourseCircle();
        Enrollment::factory()->create(['course_circle_id' => $busy->id]);
        $empty = $this->makeCourseCircle();

        $this->deleteJson("/api/v1/admin/circles/{$busy->circle->uuid}")->assertStatus(422);
        $this->deleteJson("/api/v1/admin/circles/{$empty->circle->uuid}")->assertOk();

        $this->assertNotSoftDeleted($busy->circle);
        $this->assertSoftDeleted($empty->circle);
        $this->assertSoftDeleted($empty);
    }

    public function test_an_admin_builds_the_course_structure_over_the_api(): void
    {
        $this->actingAsAdministrator($this->institute, 'admin');

        $courseUuid = $this->postJson('/api/v1/admin/courses', [
            'name' => 'دورة 1448',
            'starts_on' => '2026-10-01',
            'ends_on' => '2026-12-31',
            'status' => 'draft',
        ])->assertCreated()->json('data.uuid');

        $shiftUuid = $this->postJson('/api/v1/admin/shifts', [
            'course_uuid' => $courseUuid,
            'name' => 'الدوام الصباحي',
            'starts_at' => '08:00',
            'ends_at' => '11:00',
            'weekdays' => [0, 2, 4],
        ])->assertCreated()->json('data.uuid');

        $this->assertSame([0, 2, 4], Shift::query()->where('uuid', $shiftUuid)->firstOrFail()
            ->days()->pluck('weekday')->map(fn ($day): int => (int) $day)->sort()->values()->all());

        $circleUuid = $this->postJson('/api/v1/admin/circles', [
            'name' => 'حلقة الفرقان',
            'level' => 'متوسط',
        ])->assertCreated()->json('data.uuid');

        $this->postJson("/api/v1/admin/circles/{$circleUuid}/run", [
            'course_uuid' => $courseUuid,
            'shift_uuid' => $shiftUuid,
            'room' => 'قاعة 2',
            'capacity' => 15,
        ])->assertCreated()->assertJsonPath('data.circle_name', 'حلقة الفرقان');

        // الحلقةُ تعمل مرّةً واحدة في الدورة — قيدُ الهجرة يُفحص فتعود رسالةٌ مقروءة.
        $this->postJson("/api/v1/admin/circles/{$circleUuid}/run", [
            'course_uuid' => $courseUuid,
            'shift_uuid' => $shiftUuid,
        ])->assertStatus(422);

        $this->assertDatabaseHas('circles', ['uuid' => $circleUuid, 'institute_id' => $this->institute->id]);
        $this->assertDatabaseHas('courses', ['uuid' => $courseUuid, 'institute_id' => $this->institute->id]);

        // ودوامٌ مربوطٌ بالصلاة يُنشأ من التطبيق بالقواعد نفسِها، ويعود بقاعدته.
        $this->postJson('/api/v1/admin/shifts', [
            'course_uuid' => $courseUuid,
            'name' => 'من العصر إلى المغرب',
            'starts_anchor' => 'asr',
            'ends_anchor' => 'maghrib',
            'weekdays' => [5],
        ])->assertCreated()
            ->assertJsonPath('data.starts_anchor', 'asr')
            ->assertJsonPath('data.ends_anchor', 'maghrib')
            ->assertJsonPath('data.starts_offset', 0);

        // وما شُغّل يُعدَّل بعده: الدوامُ والقاعةُ والطاقة.
        $eveningUuid = $this->postJson('/api/v1/admin/shifts', [
            'course_uuid' => $courseUuid,
            'name' => 'الدوام المسائي',
            'starts_at' => '16:00',
            'ends_at' => '18:00',
            'weekdays' => [1, 3],
        ])->assertCreated()->json('data.uuid');

        $this->putJson("/api/v1/admin/circles/{$circleUuid}/run", [
            'course_uuid' => $courseUuid,
            'shift_uuid' => $eveningUuid,
            'room' => 'قاعة 5',
            'capacity' => 20,
        ])->assertOk()->assertJsonPath('data.room', 'قاعة 5');

        $this->assertDatabaseHas('course_circles', [
            'circle_id' => Circle::query()->where('uuid', $circleUuid)->value('id'),
            'shift_id' => Shift::query()->where('uuid', $eveningUuid)->value('id'),
            'room' => 'قاعة 5',
            'capacity' => 20,
        ]);
    }

    public function test_capacity_below_the_enrolled_students_is_only_a_notice(): void
    {
        $this->actingAsAdministrator($this->institute, 'admin');

        $courseCircle = $this->makeCourseCircle();
        Enrollment::factory()->count(3)->create(['course_circle_id' => $courseCircle->id]);

        $this->putJson("/api/v1/admin/circles/{$courseCircle->circle->uuid}/run", [
            'course_uuid' => $courseCircle->course->uuid,
            'shift_uuid' => $courseCircle->shift->uuid,
            'capacity' => 2,
        ])->assertOk();

        // الطاقةُ تنبيهٌ لا قيد (1.1.0).
        $this->assertSame(2, $courseCircle->refresh()->capacity);
        $this->assertSame('تجاوزت الحلقةُ طاقتَها الاستيعابية: 3 من 2.', $courseCircle->capacityNotice());
    }

    public function test_catalog_writes_never_cross_the_institute_boundary(): void
    {
        $other = Institute::factory()->create();
        $foreign = Circle::factory()->create(['institute_id' => $other->id]);
        $foreignCourse = Course::factory()->create(['institute_id' => $other->id]);

        $this->actingAsAdministrator($this->institute, 'admin');

        $this->putJson("/api/v1/admin/circles/{$foreign->uuid}", ['name' => 'اختطاف'])->assertNotFound();
        $this->putJson("/api/v1/admin/courses/{$foreignCourse->uuid}", [
            'name' => 'اختطاف', 'starts_on' => '2026-01-01', 'status' => 'draft',
        ])->assertNotFound();
    }

    public function test_credentials_and_activation_stay_inside_the_rank_ladder(): void
    {
        $peer = User::factory()->create();
        $this->assignInstituteRole($peer, $this->institute, 'admin');

        $actor = $this->actingAsAdministrator($this->institute, 'admin');

        // نظيرٌ في الرتبة: لا تُبدَّل كلمتُه ولا يُقفل حسابُه — ChangeUserPassword/outranks.
        $this->postJson("/api/v1/admin/users/{$peer->id}/password")->assertStatus(422);
        $this->postJson("/api/v1/admin/users/{$peer->id}/activation", ['is_active' => false])->assertStatus(422);

        $below = User::factory()->create();
        $this->assignInstituteRole($below, $this->institute, 'supervisor');
        ApiScope::for($actor)->institute();

        $password = $this->postJson("/api/v1/admin/users/{$below->id}/password")
            ->assertOk()
            ->json('credentials.password');

        $this->assertSame(8, strlen((string) $password));

        $this->postJson("/api/v1/admin/users/{$below->id}/activation", ['is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->assertFalse((bool) $below->refresh()->is_active);
    }

    public function test_the_users_list_carries_every_role_assignment_with_its_institute(): void
    {
        $target = User::factory()->create(['first_name' => 'سعيد', 'last_name' => 'الحلبي']);
        $this->assignInstituteRole($target, $this->institute, 'supervisor');

        $this->actingAsAdministrator($this->institute, 'admin');

        $response = $this->getJson('/api/v1/admin/users?q=سعيد')->assertOk();

        // بالمعرّف لا بالموضع: البذرةُ تولّد أسماءً عربية قد يقع فيها نفسُ الجذر.
        $row = collect($response->json('data'))->firstWhere('id', $target->id);

        $this->assertNotNull($row);
        $this->assertSame('سعيد الحلبي', $row['name']);
        $this->assertSame('supervisor', $row['roles'][0]['role']);
        $this->assertSame('مشرف', $row['roles'][0]['label']);
        $this->assertSame($this->institute->name, $row['roles'][0]['institute']);

        // ⚠️ لا كلمةَ مرور في هذه القائمة: النسخةُ المقروءة من نقطة البطاقات وحدها.
        $this->assertArrayNotHasKey('password', $row);
    }
}
