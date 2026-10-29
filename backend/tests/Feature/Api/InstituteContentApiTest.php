<?php

namespace Tests\Feature\Api;

use App\Models\Announcement;
use App\Models\CustomField;
use App\Models\PersonalTrait;
use App\Models\Student;
use App\Models\Teacher;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsApiActor;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * ما كان في اللوحة وحدها فصار في برنامج الإدارة: الأساتذةُ والإعلاناتُ والواصفاتُ والصفات —
 * بحرّاس اللوحة نفسِها وأفعالِها.
 */
class InstituteContentApiTest extends TestCase
{
    use BuildsApiActor, BuildsInstitute, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->buildInstitute();
    }

    public function test_an_admin_adds_edits_and_removes_a_teacher(): void
    {
        $this->actingAsAdministrator($this->institute, 'admin');

        $uuid = $this->postJson('/api/v1/admin/teachers', [
            'display_name' => 'أحمد الشامي',
            'phone' => '0933000000',
            'status' => 'active',
        ])->assertCreated()->assertJsonPath('data.display_name', 'أحمد الشامي')->json('data.uuid');

        $teacher = Teacher::query()->where('uuid', $uuid)->sole();
        $this->assertSame($this->institute->id, $teacher->institute_id);

        $this->putJson("/api/v1/admin/teachers/{$uuid}", [
            'display_name' => 'أحمد الشامي',
            'specialization' => 'تجويد',
            'status' => 'active',
        ])->assertOk();

        $this->assertSame('تجويد', $teacher->refresh()->specialization);

        $this->deleteJson("/api/v1/admin/teachers/{$uuid}")->assertOk();
        $this->assertSoftDeleted($teacher);
    }

    public function test_a_teacher_form_carries_every_field_and_its_custom_fields(): void
    {
        $this->actingAsAdministrator($this->institute, 'admin');
        $field = CustomField::factory()->create(['institute_id' => $this->institute->id, 'entity' => 'teacher', 'type' => 'text']);
        $studentField = CustomField::factory()->create(['institute_id' => $this->institute->id, 'entity' => 'student']);

        $uuid = $this->postJson('/api/v1/admin/teachers', [
            'display_name' => 'سعيد',
            'national_id' => '010101',
            'hired_on' => '2024-09-01',
            'status' => 'active',
            'custom_fields' => [$field->uuid => 'حافظ', $studentField->uuid => 'لا يُكتب'],
        ])->assertCreated()->json('data.uuid');

        $this->getJson("/api/v1/admin/teachers/{$uuid}")
            ->assertOk()
            ->assertJsonPath('data.national_id', '010101')
            ->assertJsonPath('data.hired_on', '2024-09-01')
            ->assertJsonPath('data.custom_fields', [$field->uuid => 'حافظ']);

        // الإفراغُ يمحو القيمة.
        $this->putJson("/api/v1/admin/teachers/{$uuid}", [
            'display_name' => 'سعيد',
            'status' => 'active',
            'custom_fields' => [$field->uuid => ''],
        ])->assertOk()->assertJsonPath('data.custom_fields', []);
    }

    public function test_an_announcement_image_is_uploaded_after_saving_and_reaches_its_readers(): void
    {
        Storage::fake('public');
        $this->actingAsAdministrator($this->institute, 'admin');

        $uuid = $this->postJson('/api/v1/admin/announcements', [
            'title' => 'صورة',
            'body' => 'نصّ.',
            'scope' => 'all',
            'audience' => ['students'],
        ])->assertCreated()->assertJsonPath('data.image_path', null)->json('data.uuid');

        $path = $this->post("/api/v1/admin/announcements/{$uuid}/image", [
            'image' => UploadedFile::fake()->image('a.jpg', 800, 450),
        ], ['Accept' => 'application/json'])->assertOk()->json('data.image_path');

        Storage::disk('public')->assertExists($path);
        $this->getJson('/api/v1/admin/announcements')->assertJsonPath('data.0.image_path', $path);

        $this->deleteJson("/api/v1/admin/announcements/{$uuid}/image")->assertOk()->assertJsonPath('data.image_path', null);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_a_supervisor_cannot_manage_teachers(): void
    {
        $this->actingAsAdministrator($this->institute, 'supervisor');

        $this->postJson('/api/v1/admin/teachers', ['display_name' => 'x', 'status' => 'active'])->assertForbidden();
    }

    public function test_announcements_are_listed_written_and_withdrawn(): void
    {
        $this->actingAsAdministrator($this->institute, 'admin');

        $uuid = $this->postJson('/api/v1/admin/announcements', [
            'title' => 'عطلة',
            'body' => 'لا دوام يوم الخميس.',
            'scope' => 'all',
            'audience' => ['students', 'guardians'],
        ])->assertCreated()->assertJsonPath('data.audience', ['students', 'guardians'])->json('data.uuid');

        $this->getJson('/api/v1/admin/announcements')->assertOk()->assertJsonPath('data.0.uuid', $uuid);

        $this->putJson("/api/v1/admin/announcements/{$uuid}", [
            'title' => 'عطلة رسمية',
            'body' => 'لا دوام يوم الخميس.',
            'scope' => 'all',
            'audience' => ['students'],
            'publish' => true,
        ])->assertOk()->assertJsonPath('data.title', 'عطلة رسمية');

        $this->postJson("/api/v1/admin/announcements/{$uuid}/unpublish")->assertOk()->assertJsonPath('data.published_at', null);
        $this->assertNull(Announcement::query()->where('uuid', $uuid)->value('published_at'));
    }

    public function test_custom_fields_and_traits_are_written_through_the_panel_actions(): void
    {
        $this->actingAsAdministrator($this->institute, 'admin');

        $field = $this->postJson('/api/v1/admin/custom-fields', [
            'entity' => 'student',
            'label' => 'فصيلة الدم',
            'type' => 'select',
            'options' => ['A+', 'O+'],
        ])->assertCreated()->json('data.uuid');

        $this->assertSame(['A+', 'O+'], CustomField::query()->where('uuid', $field)->value('options'));

        // العنوانُ يتغيّر والمفتاحُ يبقى: القيمُ المحفوظة معلَّقةٌ عليه.
        $key = CustomField::query()->where('uuid', $field)->value('key');
        $this->assertNotSame('', $key);
        $this->putJson("/api/v1/admin/custom-fields/{$field}", [
            'entity' => 'student',
            'label' => 'زمرة الدم',
            'type' => 'select',
            'options' => ['A+', 'O+', 'B+'],
        ])->assertOk();
        $this->assertSame($key, CustomField::query()->where('uuid', $field)->value('key'));

        $trait = $this->postJson('/api/v1/admin/traits', [
            'name' => 'مبادر',
            'polarity' => 'positive',
        ])->assertCreated()->json('data.uuid');

        // صفةٌ مسنَدةٌ إلى طالبٍ لا تُحذف، كما في اللوحة.
        $personalTrait = PersonalTrait::query()->where('uuid', $trait)->sole();
        Student::factory()->create(['institute_id' => $this->institute->id])->personalTraits()->attach($personalTrait->id, ['uuid' => (string) Str::uuid()]);

        $this->deleteJson("/api/v1/admin/traits/{$trait}")->assertUnprocessable();
        $this->deleteJson("/api/v1/admin/custom-fields/{$field}")->assertOk();
    }

    public function test_only_global_roles_write_the_shared_traits(): void
    {
        $global = PersonalTrait::factory()->create(['institute_id' => null, 'name' => 'هادئ']);

        $this->actingAsAdministrator($this->institute, 'admin');

        // مديرُ المعهد يكتب صفاتِ معهده ولا يمسّ العامّة.
        $this->postJson('/api/v1/admin/traits', ['name' => 'عامّة', 'polarity' => 'positive', 'scope' => 'global'])->assertForbidden();
        $this->putJson("/api/v1/admin/traits/{$global->uuid}", ['name' => 'تعديل', 'polarity' => 'positive'])->assertNotFound();
        $this->deleteJson("/api/v1/admin/traits/{$global->uuid}")->assertNotFound();

        $this->actingAsGlobalRole('super_admin');

        $this->putJson("/api/v1/admin/traits/{$global->uuid}", ['name' => 'رزين', 'polarity' => 'positive'])->assertOk();
        $this->assertSame('رزين', $global->refresh()->name);
        $this->assertNull($global->institute_id);

        $created = $this->postJson('/api/v1/admin/traits', ['name' => 'مبادر', 'polarity' => 'positive', 'scope' => 'global'])
            ->assertCreated()->json('data.uuid');
        $this->assertNull(PersonalTrait::query()->where('uuid', $created)->value('institute_id'));

        $this->deleteJson("/api/v1/admin/traits/{$global->uuid}")->assertOk();
    }

    public function test_traits_and_fields_are_reordered_by_dragging(): void
    {
        $this->actingAsAdministrator($this->institute, 'admin');

        $first = PersonalTrait::factory()->create(['institute_id' => $this->institute->id, 'sort_order' => 0]);
        $second = PersonalTrait::factory()->create(['institute_id' => $this->institute->id, 'sort_order' => 1]);
        $foreign = PersonalTrait::factory()->create(['institute_id' => null, 'sort_order' => 0]);

        $this->postJson('/api/v1/admin/traits/reorder', ['uuids' => [$second->uuid, $first->uuid]])->assertOk();
        $this->assertSame([0, 1], [$second->refresh()->sort_order, $first->refresh()->sort_order]);

        // صفةٌ عامّة في ترتيب صفات المعهد: ليست من القائمة.
        $this->postJson('/api/v1/admin/traits/reorder', ['uuids' => [$foreign->uuid]])->assertUnprocessable();

        $a = CustomField::factory()->create(['institute_id' => $this->institute->id, 'sort_order' => 0]);
        $b = CustomField::factory()->create(['institute_id' => $this->institute->id, 'sort_order' => 1]);

        $this->postJson('/api/v1/admin/custom-fields/reorder', ['uuids' => [$b->uuid, $a->uuid]])->assertOk();
        $this->assertSame([0, 1], [$b->refresh()->sort_order, $a->refresh()->sort_order]);
    }
}
