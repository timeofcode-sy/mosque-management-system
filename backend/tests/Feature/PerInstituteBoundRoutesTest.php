<?php

namespace Tests\Feature;

use App\Actions\AssignUserRole;
use App\Enums\GuardianRelation;
use App\Enums\PanelRole;
use App\Models\Course;
use App\Models\CourseCircle;
use App\Models\Device;
use App\Models\Guardian;
use App\Models\GuardianStudent;
use App\Models\Institute;
use App\Models\Lesson;
use App\Models\Student;
use App\Models\SyncDevice;
use App\Models\User;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\UsesInstituteFiles;
use Tests\TestCase;

/**
 * ✅ 2026-11-30 — ما سقط في الإنتاج بعد النقل إلى `per_institute`، على ملفّاتٍ حقيقية:
 *
 * - الطرقُ التي تربط نموذجَ معهدٍ من المسار (`students/{student}`، `lessons/{lesson}`، `children/{student}/attendance`)
 *   كان SubstituteBindings يحلّها في المركزية قبل أن يفتح الوسيطُ ملفَّ المعهد ⇐ 500.
 * - `POST /devices/register` خارج `institute.scope`، فكان يكتب `sync_devices` في المركزية ⇐ 500 لكل حساب عند الدخول،
 *   ولا يُحفظ معه توكنُ الإشعارات.
 */
class PerInstituteBoundRoutesTest extends TestCase
{
    use UsesInstituteFiles;

    private Institute $institute;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpInstituteFiles();
        $this->institute = $this->createInstituteWithFile('معهد النور');
        $this->createInstituteWithFile('معهد الفرقان');
    }

    protected function tearDown(): void
    {
        $this->tearDownInstituteFiles();

        parent::tearDown();
    }

    public function test_a_guardian_registers_the_device_with_its_push_token_in_the_institute_file(): void
    {
        $guardian = $this->instituteDatabases()->run($this->institute, fn (): Guardian => Guardian::factory()->create(['institute_id' => $this->institute->id]));
        Sanctum::actingAs(User::query()->findOrFail($guardian->user_id), ['*']);
        $deviceUuid = (string) Str::uuid();

        $this->postJson('/api/v1/devices/register', [
            'device_uuid' => $deviceUuid,
            'app' => 'guardian',
            'platform' => 'android',
            'fcm_token' => 'tok-guardian',
        ])->assertCreated()->assertJsonPath('device_uuid', $deviceUuid);

        $this->assertSame(1, $this->instituteDatabases()->run($this->institute, fn (): int => SyncDevice::query()->where('device_uuid', $deviceUuid)->count()));
        $this->assertSame(1, Device::query()->where('fcm_token', 'tok-guardian')->count());
    }

    public function test_a_developer_registers_a_device_without_an_institute_of_their_own(): void
    {
        $developer = User::factory()->create();
        $developer->assignGlobalRole(PanelRole::Developer->value);
        Sanctum::actingAs($developer, ['*']);

        $this->postJson('/api/v1/devices/register', [
            'device_uuid' => (string) Str::uuid(),
            'app' => 'admin_mobile',
            'platform' => 'android',
        ])->assertCreated();
    }

    public function test_a_guardian_reads_a_childs_attendance_bound_from_the_path(): void
    {
        [$guardian, $student] = $this->instituteDatabases()->run($this->institute, function (): array {
            $student = Student::factory()->create(['institute_id' => $this->institute->id]);
            $guardian = Guardian::factory()->create(['institute_id' => $this->institute->id]);
            GuardianStudent::create([
                'guardian_id' => $guardian->id,
                'student_id' => $student->id,
                'relation' => GuardianRelation::Father,
                'is_primary' => true,
                'can_view_reports' => true,
                'can_submit_excuses' => true,
            ]);

            return [$guardian, $student];
        });

        Sanctum::actingAs(User::query()->findOrFail($guardian->user_id), ['*']);

        $this->getJson("/api/v1/guardian/children/{$student->uuid}/attendance")->assertOk();
    }

    public function test_panel_pages_that_bind_a_student_a_circle_or_a_lesson_render(): void
    {
        [$student, $courseCircle, $lesson] = $this->instituteDatabases()->run($this->institute, fn (): array => [
            Student::factory()->create(['institute_id' => $this->institute->id]),
            CourseCircle::factory()->create(['course_id' => Course::factory()->create(['institute_id' => $this->institute->id])->id]),
            Lesson::factory()->create(['institute_id' => $this->institute->id]),
        ]);

        $director = User::factory()->create();
        $this->app->make(AssignUserRole::class)->system($director, PanelRole::Admin, $this->institute);

        foreach ([
            route('students.show', $student),
            route('students.edit', $student),
            route('circles.show', $courseCircle),
            route('lessons.take', ['lesson' => $lesson, 'date' => now()->toDateString()]),
        ] as $url) {
            $response = $this->actingAs($director)->get($url);

            $this->assertLessThan(500, $response->baseResponse->getStatusCode(), $url.': '.mb_substr((string) $response->exception?->getMessage(), 0, 200));
        }
    }
}
