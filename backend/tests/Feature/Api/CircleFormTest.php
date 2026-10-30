<?php

namespace Tests\Feature\Api;

use App\Models\Circle;
use App\Models\CourseCircle;
use App\Models\CourseCircleTeacher;
use App\Models\CustomField;
use App\Models\Enrollment;
use App\Models\Teacher;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsApiActor;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * 🔄 1.1.0: الحلقةُ في نموذجٍ واحد — هويّتُها وتشغيلُها في الدورة الجارية بطلبٍ واحد (SaveCircleWithRun)،
 * ومستوياتُها من الخادم.
 */
class CircleFormTest extends TestCase
{
    use BuildsApiActor, BuildsInstitute, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->buildInstitute();
        $this->actingAsAdministrator($this->institute, 'admin');
    }

    public function test_a_new_circle_is_created_and_run_in_the_current_course_at_once(): void
    {
        $response = $this->postJson('/api/v1/admin/circles', [
            'name' => 'حلقة الفرقان',
            'level' => 'ابتدائي',
            'shift_uuid' => $this->shift->uuid,
            'room' => 'القاعة 3',
            'capacity' => 12,
        ])->assertCreated();

        $circle = Circle::query()->where('name', 'حلقة الفرقان')->sole();
        $run = CourseCircle::query()->where('circle_id', $circle->id)->sole();

        $this->assertSame($this->course->id, $run->course_id);
        $this->assertSame('القاعة 3', $run->room);
        $this->assertSame(12, $run->capacity);
        $this->assertSame($run->uuid, $response->json('data.run.uuid'));
        $this->assertNull($response->json('data.capacity_notice'));
    }

    public function test_editing_saves_the_identity_and_the_run_together_and_capacity_only_warns(): void
    {
        $courseCircle = $this->makeCourseCircle('حلقة قديمة');
        Enrollment::factory()->count(3)->create(['course_circle_id' => $courseCircle->id]);

        $response = $this->putJson("/api/v1/admin/circles/{$courseCircle->circle->uuid}", [
            'name' => 'حلقة الإمام النووي',
            'level' => 'إعدادي',
            'shift_uuid' => $this->shift->uuid,
            'room' => 'المصلّى',
            'capacity' => 2,
        ])->assertOk();

        $this->assertSame('حلقة الإمام النووي', $courseCircle->circle->refresh()->name);
        $this->assertSame('المصلّى', $courseCircle->refresh()->room);
        $this->assertSame(2, $courseCircle->capacity);
        $this->assertSame('تجاوزت الحلقةُ طاقتَها الاستيعابية: 3 من 2.', $response->json('data.capacity_notice'));
    }

    public function test_an_identity_only_save_still_works_for_older_apps(): void
    {
        $courseCircle = $this->makeCourseCircle();

        $this->putJson("/api/v1/admin/circles/{$courseCircle->circle->uuid}", ['name' => 'اسمٌ فقط'])->assertOk();

        $this->assertSame('اسمٌ فقط', $courseCircle->circle->refresh()->name);
        $this->assertSame($this->shift->id, $courseCircle->refresh()->shift_id);
    }

    public function test_the_bootstrap_carries_the_circle_levels(): void
    {
        $this->getJson('/api/v1/bootstrap')
            ->assertOk()
            ->assertJsonPath('institute.circle_levels', Circle::LEVELS);
    }

    public function test_a_teacher_is_assigned_switched_and_ended_on_a_running_circle(): void
    {
        $courseCircle = $this->makeCourseCircle('حلقة الفجر');
        $teacher = Teacher::factory()->create(['institute_id' => $this->institute->id]);
        $stranger = Teacher::factory()->create();

        $this->postJson("/api/v1/admin/course-circles/{$courseCircle->uuid}/teachers", ['teacher_uuid' => $teacher->uuid, 'role' => 'main'])
            ->assertOk()
            ->assertJsonPath('data.role', 'main');

        // تغييرُ الدور لا يفتح إسناداً ثانياً.
        $this->postJson("/api/v1/admin/course-circles/{$courseCircle->uuid}/teachers", ['teacher_uuid' => $teacher->uuid, 'role' => 'assistant'])
            ->assertOk()
            ->assertJsonPath('data.role', 'assistant');
        $this->assertSame(1, CourseCircleTeacher::query()->where('course_circle_id', $courseCircle->id)->count());

        // أستاذٌ من معهدٍ آخر لا يُسند.
        $this->postJson("/api/v1/admin/course-circles/{$courseCircle->uuid}/teachers", ['teacher_uuid' => $stranger->uuid, 'role' => 'main'])
            ->assertNotFound();

        $this->deleteJson("/api/v1/admin/course-circles/{$courseCircle->uuid}/teachers/{$teacher->uuid}")->assertOk();
        $this->assertNotNull(CourseCircleTeacher::query()->sole()->left_on);
    }

    public function test_a_circle_carries_its_custom_fields_through_the_api_and_shows_them_on_its_page(): void
    {
        $field = CustomField::factory()->create(['institute_id' => $this->institute->id, 'entity' => 'circle', 'type' => 'bool', 'label' => 'فيها مكيّف']);
        $studentField = CustomField::factory()->create(['institute_id' => $this->institute->id, 'entity' => 'student']);
        $courseCircle = $this->makeCourseCircle('حلقة الفجر');

        $this->putJson("/api/v1/admin/circles/{$courseCircle->circle->uuid}", [
            'name' => 'حلقة الفجر',
            'custom_fields' => [$field->uuid => 'true', $studentField->uuid => 'لا يُكتب'],
        ])->assertOk()->assertJsonPath('data.custom_fields', [$field->uuid => true]);

        $this->assertSame(1, $courseCircle->circle->customFieldValues()->count());

        $this->actingAs($this->admin)
            ->get(route('circles.show', $courseCircle))
            ->assertOk()
            ->assertSee('فيها مكيّف')
            ->assertSee('نعم');
    }
}
