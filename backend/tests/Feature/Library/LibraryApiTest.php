<?php

namespace Tests\Feature\Library;

use App\Actions\SaveLibrarySettings;
use App\Enums\GuardianRelation;
use App\Models\Enrollment;
use App\Models\GuardianStudent;
use App\Models\Institute;
use App\Models\LibraryBook;
use App\Models\LibraryLoan;
use App\Models\LibraryShelf;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\BuildsApiActor;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * المكتبة عبر الـ API — م.10.2: أمينُ المكتبة، والمكتبةُ الموقوفة، والإعارةُ والإرجاع، والغلاف،
 * وقراءةُ الطالب ووليّ أمره.
 */
class LibraryApiTest extends TestCase
{
    use BuildsApiActor, BuildsInstitute, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->buildInstitute();
    }

    public function test_a_disabled_library_answers_only_its_overview(): void
    {
        $this->actingAsAdministrator($this->institute, 'admin');

        $this->getJson('/api/v1/admin/library')->assertOk()->assertJsonPath('data.enabled', false)->assertJsonPath('data.counts', null);
        $this->getJson('/api/v1/admin/library/books')->assertNotFound();

        $this->putJson('/api/v1/admin/library/settings', ['library' => ['enabled' => true]])
            ->assertOk()
            ->assertJsonPath('data.enabled', true)
            ->assertJsonCount(5, 'data.shelves');

        $this->getJson('/api/v1/admin/library/books')->assertOk();
        $this->getJson('/api/v1/bootstrap')->assertOk()->assertJsonPath('institute.library.enabled', true);
    }

    public function test_the_admin_grants_a_supervisor_the_library_and_it_stays_in_its_institute(): void
    {
        $this->enable($this->institute);
        $supervisor = User::factory()->create();
        $this->assignRole($supervisor, 'supervisor');

        Sanctum::actingAs($supervisor, ['*']);
        $this->getJson('/api/v1/admin/library')->assertForbidden();

        $this->actingAsAdministrator($this->institute, 'admin');
        $this->putJson("/api/v1/admin/users/{$supervisor->id}/librarian", ['grant' => true])
            ->assertOk()
            ->assertJsonPath('data.is_librarian', true);

        Sanctum::actingAs($supervisor->refresh(), ['*']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->getJson('/api/v1/admin/library')->assertOk();
        $this->putJson('/api/v1/admin/library/settings', ['library' => ['enabled' => false]])->assertForbidden();

        // في معهدٍ ثانٍ يُشرف عليه لا أمانةَ له.
        $other = Institute::factory()->create();
        $this->enable($other);
        $this->assignInstituteRole($supervisor, $other, 'supervisor');
        Sanctum::actingAs($supervisor->refresh(), ['*']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->getJson('/api/v1/admin/library', ['X-Institute' => $other->uuid])->assertForbidden();
    }

    public function test_only_a_supervisor_can_be_made_librarian_and_only_by_who_manages_them(): void
    {
        $this->enable($this->institute);
        $teacher = $this->actingAsTeacher($this->institute)->user;
        $this->actingAsAdministrator($this->institute, 'admin');

        $this->putJson("/api/v1/admin/users/{$teacher->id}/librarian", ['grant' => true])->assertStatus(422);

        $supervisor = User::factory()->create();
        $this->assignRole($supervisor, 'supervisor');
        $this->actingAsAdministrator($this->institute, 'supervisor');
        $this->putJson("/api/v1/admin/users/{$supervisor->id}/librarian", ['grant' => true])->assertForbidden();
    }

    public function test_lend_return_and_cover_through_the_door(): void
    {
        Storage::fake('public');
        $this->enable($this->institute);
        $this->actingAsAdministrator($this->institute, 'admin');
        $shelf = LibraryShelf::query()->where('institute_id', $this->institute->id)->orderBy('sort_order')->first();
        $student = Student::factory()->create(['institute_id' => $this->institute->id]);
        Enrollment::factory()->create(['course_circle_id' => $this->makeCourseCircle()->id, 'student_id' => $student->id]);

        $book = $this->postJson('/api/v1/admin/library/books', [
            'code' => 'ق1', 'title' => 'جزيرة الكنز', 'author' => 'ستيفنسون', 'shelf_uuid' => $shelf->uuid, 'pages' => 160,
        ])->assertCreated()->assertJsonPath('data.available', 1)->json('data');

        $this->postJson('/api/v1/admin/library/books', ['code' => 'ق1', 'title' => 'آخر', 'shelf_uuid' => $shelf->uuid])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('code');

        $this->post("/api/v1/admin/library/books/{$book['uuid']}/cover", ['image' => UploadedFile::fake()->image('cover.jpg', 400, 600)])
            ->assertOk();
        $cover = LibraryBook::query()->where('uuid', $book['uuid'])->value('cover_path');
        Storage::disk('public')->assertExists($cover);

        $loan = $this->postJson('/api/v1/admin/library/loans', ['book_uuid' => $book['uuid'], 'student_uuid' => $student->uuid, 'days' => 7])
            ->assertCreated()
            ->assertJsonPath('data.days_left', 7)
            ->json('data');

        $this->postJson('/api/v1/admin/library/loans', ['book_uuid' => $book['uuid'], 'student_uuid' => $student->uuid])
            ->assertUnprocessable();

        $this->postJson("/api/v1/admin/library/loans/{$loan['uuid']}/return", ['level' => 'summary'])
            ->assertOk()
            ->assertJsonPath('data.points', 33)
            ->assertJsonPath('data.level_label', 'تلخيص');

        $this->getJson('/api/v1/admin/library/loans?status=returned')->assertOk()->assertJsonPath('data.0.uuid', $loan['uuid']);
        $this->getJson('/api/v1/admin/library/leaderboard')->assertOk()->assertJsonPath('data.levels.0.entries.0.name', $student->full_name);
    }

    public function test_a_student_reads_their_library_and_a_guardian_their_childs_only(): void
    {
        $this->enable($this->institute);
        $user = User::factory()->create();
        $student = Student::factory()->create(['institute_id' => $this->institute->id, 'user_id' => $user->id]);
        LibraryBook::factory()->create(['institute_id' => $this->institute->id, 'title' => 'رجال حول الرسول']);

        App::make(PermissionRegistrar::class)->setPermissionsTeamId($this->institute->id);
        $user->assignRole('student');
        Sanctum::actingAs($user, ['*']);

        $this->getJson('/api/v1/student/me/library')
            ->assertOk()
            ->assertJsonPath('data.reader_level.name', 'قارئ مبتدئ')
            ->assertJsonStructure(['data' => ['points', 'reader_level' => ['next_at', 'progress'], 'current', 'shelf', 'challenges']]);
        $this->getJson('/api/v1/student/me/library/catalog')->assertOk()->assertJsonPath('data.0.title', 'رجال حول الرسول');

        $guardian = $this->actingAsGuardian($this->institute);
        GuardianStudent::create([
            'guardian_id' => $guardian->id, 'student_id' => $student->id, 'relation' => GuardianRelation::Father,
            'is_primary' => true, 'can_view_reports' => true, 'can_submit_excuses' => true,
        ]);
        $stranger = Student::factory()->create(['institute_id' => $this->institute->id]);

        $this->getJson("/api/v1/guardian/children/{$student->uuid}/library")->assertOk();
        $this->getJson("/api/v1/guardian/children/{$stranger->uuid}/library")->assertNotFound();

        app(SaveLibrarySettings::class)->handle($this->institute->refresh(), ['enabled' => false]);
        $this->getJson("/api/v1/guardian/children/{$student->uuid}/library")->assertNotFound();
    }

    public function test_the_childs_card_counts_the_books_past_their_due_date(): void
    {
        $this->enable($this->institute);
        $student = Student::factory()->create(['institute_id' => $this->institute->id]);
        $guardian = $this->actingAsGuardian($this->institute);
        GuardianStudent::create([
            'guardian_id' => $guardian->id, 'student_id' => $student->id, 'relation' => GuardianRelation::Father,
            'is_primary' => true, 'can_view_reports' => true, 'can_submit_excuses' => true,
        ]);
        $book = LibraryBook::factory()->create(['institute_id' => $this->institute->id, 'copies' => 3]);

        foreach ([['due_on' => today()->subDays(3)], ['due_on' => today()], ['due_on' => today()->subDays(9), 'returned_on' => today()]] as $loan) {
            LibraryLoan::create([
                'library_book_id' => $book->id, 'student_id' => $student->id, 'loaned_on' => today()->subDays(20), ...$loan,
            ]);
        }

        // متأخّرٌ واحد: المفتوحُ الذي فات موعدُه — لا ما موعدُه اليوم، ولا ما أُرجع ولو متأخّراً.
        $this->getJson('/api/v1/guardian/children')->assertOk()->assertJsonPath('data.0.overdue_books', 1);

        app(SaveLibrarySettings::class)->handle($this->institute->refresh(), ['enabled' => false]);
        $this->getJson('/api/v1/guardian/children')->assertOk()->assertJsonPath('data.0.overdue_books', 0);
    }

    private function enable(Institute $institute): void
    {
        app(SaveLibrarySettings::class)->handle($institute, ['enabled' => true]);
    }
}
