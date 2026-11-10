<?php

namespace Tests\Feature\Api;

use App\Models\ChangeLog;
use App\Models\Institute;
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
 * الصورُ من برنامج الإدارة: صورةُ الطالب والأستاذ وشعارُ المعهد — رفعاً واستبدالاً وحذفاً، وبتكرارٍ آمن
 * لأن الجهازَ يعيد ما لم تصله استجابتُه.
 */
class MediaUploadApiTest extends TestCase
{
    use BuildsApiActor, BuildsInstitute, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->buildInstitute();
    }

    public function test_an_admin_uploads_a_student_photo_that_reaches_the_change_log(): void
    {
        $this->actingAsAdministrator($this->institute, 'admin');
        $student = Student::factory()->create(['institute_id' => $this->institute->id]);
        $upload = (string) Str::uuid();

        $path = $this->post("/api/v1/admin/students/{$student->uuid}/photo", [
            'image' => UploadedFile::fake()->image('face.jpg', 400, 400),
            'upload_uuid' => $upload,
        ], ['Accept' => 'application/json'])->assertOk()->json('data.photo_path');

        $this->assertSame("students/{$upload}.jpg", $path);
        $this->assertSame($path, $student->refresh()->photo_path);
        Storage::disk('public')->assertExists($path);

        $this->assertTrue(ChangeLog::query()
            ->where('table_name', 'students')
            ->where('row_uuid', $student->uuid)
            ->get()
            ->contains(fn (ChangeLog $row): bool => ($row->payload['photo_path'] ?? null) === $path));
    }

    /**
     * 🔄 1.3.0 — اسمُ الملفّ معرّفٌ يولّده الجهاز: معرّفُ صورةِ طالبٍ آخر (ولو في معهدٍ آخر) لا يكتب فوقها.
     */
    public function test_an_upload_never_overwrites_a_file_that_belongs_to_another_record(): void
    {
        $this->actingAsAdministrator($this->institute, 'admin');
        $victim = Student::factory()->create(['institute_id' => $this->institute->id, 'photo_path' => 'students/taken.jpg']);
        Storage::disk('public')->put('students/taken.jpg', 'the-original');
        $student = Student::factory()->create(['institute_id' => $this->institute->id]);

        $path = $this->post("/api/v1/admin/students/{$student->uuid}/photo", [
            'image' => UploadedFile::fake()->image('face.jpg'),
            'upload_uuid' => 'taken',
        ], ['Accept' => 'application/json'])->json('data.photo_path');

        // `taken` ليس uuid فيُردّ؛ والمعرّفُ الصحيح المأخوذ يُعطى اسماً جديداً.
        $this->assertNull($path);

        $taken = (string) Str::uuid();
        $victim->update(['photo_path' => "students/{$taken}.jpg"]);
        Storage::disk('public')->put("students/{$taken}.jpg", 'the-original');

        $path = $this->post("/api/v1/admin/students/{$student->uuid}/photo", [
            'image' => UploadedFile::fake()->image('face.jpg'),
            'upload_uuid' => $taken,
        ], ['Accept' => 'application/json'])->assertOk()->json('data.photo_path');

        $this->assertNotSame("students/{$taken}.jpg", $path);
        $this->assertSame('the-original', Storage::disk('public')->get("students/{$taken}.jpg"));
        $this->assertSame($path, $student->refresh()->photo_path);
    }

    public function test_repeating_an_upload_with_the_same_uuid_changes_nothing(): void
    {
        $this->actingAsAdministrator($this->institute, 'admin');
        $student = Student::factory()->create(['institute_id' => $this->institute->id]);
        $upload = (string) Str::uuid();
        $send = fn () => $this->post("/api/v1/admin/students/{$student->uuid}/photo", [
            'image' => UploadedFile::fake()->image('face.jpg'),
            'upload_uuid' => $upload,
        ], ['Accept' => 'application/json'])->assertOk();

        $send();
        $logged = ChangeLog::query()->count();
        $send();

        $this->assertSame($logged, ChangeLog::query()->count());
        $this->assertCount(1, Storage::disk('public')->files('students'));
    }

    public function test_replacing_a_photo_removes_the_previous_file_and_deleting_clears_it(): void
    {
        $this->actingAsAdministrator($this->institute, 'admin');
        $student = Student::factory()->create(['institute_id' => $this->institute->id]);

        $first = $this->post("/api/v1/admin/students/{$student->uuid}/photo", [
            'image' => UploadedFile::fake()->image('a.png'),
        ], ['Accept' => 'application/json'])->assertOk()->json('data.photo_path');

        $second = $this->post("/api/v1/admin/students/{$student->uuid}/photo", [
            'image' => UploadedFile::fake()->image('b.jpg'),
        ], ['Accept' => 'application/json'])->assertOk()->json('data.photo_path');

        Storage::disk('public')->assertMissing($first);
        Storage::disk('public')->assertExists($second);

        $this->deleteJson("/api/v1/admin/students/{$student->uuid}/photo")
            ->assertOk()
            ->assertJsonPath('data.photo_path', null);

        $this->assertNull($student->refresh()->photo_path);
        Storage::disk('public')->assertMissing($second);

        // حذفُ ما حُذف نتيجةٌ محقَّقة لا 404 — الجهازُ قد يعيده.
        $this->deleteJson("/api/v1/admin/students/{$student->uuid}/photo")->assertOk();
    }

    public function test_a_teacher_photo_is_uploaded_and_removed(): void
    {
        $this->actingAsAdministrator($this->institute, 'admin');
        $teacher = Teacher::factory()->create(['institute_id' => $this->institute->id]);

        $path = $this->post("/api/v1/admin/teachers/{$teacher->uuid}/photo", [
            'image' => UploadedFile::fake()->image('t.jpg'),
        ], ['Accept' => 'application/json'])->assertOk()->json('data.photo_path');

        $this->assertStringStartsWith('teachers/', $path);
        $this->assertSame($path, $teacher->refresh()->photo_path);

        $this->deleteJson("/api/v1/admin/teachers/{$teacher->uuid}/photo")->assertOk();
        $this->assertNull($teacher->refresh()->photo_path);
    }

    public function test_the_institute_logo_is_uploaded_and_removed(): void
    {
        $this->actingAsAdministrator($this->institute, 'admin');

        $path = $this->post('/api/v1/admin/institute/logo', [
            'image' => UploadedFile::fake()->image('logo.png', 600, 200),
        ], ['Accept' => 'application/json'])->assertOk()->json('data.logo_path');

        $this->assertStringStartsWith('institutes/', $path);
        $this->assertSame($path, $this->institute->refresh()->logo_path);
        $this->getJson('/api/v1/bootstrap')->assertJsonPath('institute.logo_path', $path);

        $this->deleteJson('/api/v1/admin/institute/logo')->assertOk();
        $this->assertNull($this->institute->refresh()->logo_path);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_a_file_that_is_not_an_image_is_rejected(): void
    {
        $this->actingAsAdministrator($this->institute, 'admin');
        $student = Student::factory()->create(['institute_id' => $this->institute->id]);

        $this->post("/api/v1/admin/students/{$student->uuid}/photo", [
            'image' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('image');

        $this->post("/api/v1/admin/students/{$student->uuid}/photo", [
            'image' => UploadedFile::fake()->image('huge.jpg')->size(5000),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('image');

        $this->assertNull($student->refresh()->photo_path);
    }

    public function test_a_student_of_another_institute_is_not_found(): void
    {
        $this->actingAsAdministrator($this->institute, 'admin');
        $stranger = Student::factory()->create(['institute_id' => Institute::factory()->create()->id]);

        $this->post("/api/v1/admin/students/{$stranger->uuid}/photo", [
            'image' => UploadedFile::fake()->image('x.jpg'),
        ], ['Accept' => 'application/json'])->assertNotFound();

        $this->assertNull($stranger->refresh()->photo_path);
    }

    public function test_each_image_is_behind_its_form_permission(): void
    {
        $this->actingAsAdministrator($this->institute, 'supervisor');
        $teacher = Teacher::factory()->create(['institute_id' => $this->institute->id]);

        $this->post("/api/v1/admin/teachers/{$teacher->uuid}/photo", [
            'image' => UploadedFile::fake()->image('t.jpg'),
        ], ['Accept' => 'application/json'])->assertForbidden();

        $this->post('/api/v1/admin/institute/logo', [
            'image' => UploadedFile::fake()->image('logo.png'),
        ], ['Accept' => 'application/json'])->assertForbidden();

        $this->actingAsTeacher($this->institute);
        $student = Student::factory()->create(['institute_id' => $this->institute->id]);

        $this->post("/api/v1/admin/students/{$student->uuid}/photo", [
            'image' => UploadedFile::fake()->image('s.jpg'),
        ], ['Accept' => 'application/json'])->assertForbidden();
    }
}
