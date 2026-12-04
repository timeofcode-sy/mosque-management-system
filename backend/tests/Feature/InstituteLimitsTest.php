<?php

namespace Tests\Feature;

use App\Actions\ImportInstitute;
use App\Actions\InviteUser;
use App\Enums\PanelRole;
use App\Exceptions\InstituteLimitReached;
use App\Models\Circle;
use App\Models\Student;
use App\Models\Teacher;
use App\Support\InstituteLimits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\Concerns\BuildsImportWorkbook;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * ✅ م.11.5b — حدودُ المعهد: تُفرض عند إنشاء الصفّ أيّاً كان طريقُه، ويُقال السببُ بالعربية في كل طريق.
 */
class InstituteLimitsTest extends TestCase
{
    use BuildsImportWorkbook, BuildsInstitute, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildInstitute();
    }

    public function test_an_institute_without_limits_is_unlimited(): void
    {
        Student::factory()->count(5)->create(['institute_id' => $this->institute->id]);

        $this->assertNull(InstituteLimits::limitOf($this->institute, 'students'));
        $this->assertSame(5, InstituteLimits::usage($this->institute, 'students'));
    }

    public function test_the_row_itself_is_refused_beyond_the_limit_whatever_the_path(): void
    {
        $this->limit(['students' => 2, 'teachers' => 1, 'circles' => 3]);

        Student::factory()->count(2)->create(['institute_id' => $this->institute->id]);
        Teacher::factory()->create(['institute_id' => $this->institute->id]);

        $this->assertThrows(fn () => Student::factory()->create(['institute_id' => $this->institute->id]), InstituteLimitReached::class, 'بلغ المعهدُ حدَّ الطلاب (2)');
        $this->assertThrows(fn () => Teacher::factory()->create(['institute_id' => $this->institute->id]), InstituteLimitReached::class, 'حدَّ الأساتذة (1)');
        $this->assertSame(2, Student::query()->count());
    }

    public function test_a_soft_deleted_student_frees_its_place(): void
    {
        $this->limit(['students' => 1]);
        Student::factory()->create(['institute_id' => $this->institute->id])->delete();

        Student::factory()->create(['institute_id' => $this->institute->id]);

        $this->assertSame(1, InstituteLimits::usage($this->institute, 'students'));
    }

    public function test_the_api_answers_422_with_a_code(): void
    {
        $this->limit(['teachers' => 0]);
        Sanctum::actingAs($this->admin, ['*']);

        $this->postJson('/api/v1/admin/teachers', ['display_name' => 'أستاذ جديد', 'status' => 'active'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'institute_limit')
            ->assertJsonPath('limit', 'teachers');
    }

    public function test_a_device_push_is_rejected_for_good_with_the_reason(): void
    {
        $this->limit(['students' => 0]);
        Sanctum::actingAs($this->admin, ['*']);

        $response = $this->postJson('/api/v1/sync/push', ['operations' => [[
            'op_uuid' => (string) Str::uuid7(),
            'type' => 'student.save',
            'uuid' => (string) Str::uuid7(),
            'student' => ['first_name' => 'عمر', 'father_name' => 'خالد', 'family_name' => 'الحسن', 'gender' => 'male', 'status' => 'active'],
            'guardians' => ['father' => ['first_name' => 'خالد', 'family_name' => 'الحسن', 'phone' => null]],
        ]]]);

        $response->assertOk();
        $this->assertSame([], $response->json('deferred'), 'رفضٌ دائم لا عابر: لا يعيده الجهازُ عبثاً');
        $this->assertStringContainsString('بلغ المعهدُ حدَّ الطلاب', $response->json('conflicts.0.message'));
    }

    public function test_the_panel_says_so_before_saving_a_new_teacher(): void
    {
        $this->limit(['teachers' => 0]);

        Livewire::test('pages::teachers.index')
            ->call('create')
            ->set('display_name', 'الأستاذ عبد الله')
            ->call('save')
            ->assertDispatched('toast-show');

        $this->assertSame(0, Teacher::query()->count());
    }

    public function test_management_accounts_have_their_own_limit(): void
    {
        $this->limit(['admins' => 1]); // المديرُ الحالي يملؤه

        $this->expectException(InstituteLimitReached::class);
        $this->app->make(InviteUser::class)->handle($this->admin, ['first_name' => 'مشرف', 'last_name' => 'جديد'], PanelRole::Supervisor, $this->institute);
    }

    public function test_an_import_into_the_institute_lists_what_exceeds_and_writes_nothing(): void
    {
        $this->limit(['students' => 2, 'circles' => 10]);
        $workbook = $this->workbook();
        unset($workbook['المعهد']);

        $result = $this->app->make(ImportInstitute::class)->handle($workbook, into: $this->institute);

        $this->assertSame(['المصنّفُ يضيف 4 من الطلاب، ويبقى في حدّ المعهد (2) 2. تواصل مع فريق نزلاً لرفعه.'], $result['errors']);
        $this->assertSame(0, Student::query()->count());
        $this->assertSame(0, Circle::query()->where('institute_id', $this->institute->id)->count());
    }

    /**
     * @param  array<string, int>  $limits
     */
    private function limit(array $limits): void
    {
        $this->institute->forceFill(['limits' => $limits])->save();
    }
}
