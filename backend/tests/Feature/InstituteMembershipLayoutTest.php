<?php

namespace Tests\Feature;

use App\Models\Institute;
use App\Models\Teacher;
use App\Models\User;
use App\Support\InstituteDatabase;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsApiActor;
use Tests\TestCase;

/**
 * ✅ م.11.1 — من أين تُعرف معاهدُ المستخدم في كل تخطيط.
 *
 * في `single` كما كانت: سجلُّه (أستاذ/وليّ أمر/طالب) ثم أدوارُه. وفي `per_institute` أدوارُه وحدها، لأن
 * سجلَّه في ملف معهده ولا يُقرأ ملفٌّ قبل أن يُعرف أيُّه.
 */
class InstituteMembershipLayoutTest extends TestCase
{
    use BuildsApiActor, RefreshDatabase;

    private Institute $recordInstitute;

    private Institute $roleInstitute;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        // سجلُّ أستاذٍ في معهد، ودورٌ في معهدٍ آخر — حالةٌ يفترق فيها المصدران عمداً.
        $this->recordInstitute = Institute::factory()->create();
        $this->roleInstitute = Institute::factory()->create();

        $this->user = User::factory()->create();
        Teacher::factory()->create(['institute_id' => $this->recordInstitute->id, 'user_id' => $this->user->id]);
        $this->assignInstituteRole($this->user, $this->roleInstitute, 'supervisor');
    }

    public function test_single_layout_reads_the_record_then_the_roles(): void
    {
        $this->assertSame(
            [$this->recordInstitute->id, $this->roleInstitute->id],
            $this->user->fresh()->instituteIds(),
        );
        $this->assertSame($this->recordInstitute->id, $this->user->fresh()->homeInstituteId());
    }

    public function test_per_institute_layout_reads_the_roles_alone(): void
    {
        config(['database.layout' => InstituteDatabase::LAYOUT_PER_INSTITUTE]);

        $this->assertSame([$this->roleInstitute->id], $this->user->fresh()->instituteIds());
        $this->assertSame($this->roleInstitute->id, $this->user->fresh()->homeInstituteId());
        $this->assertFalse($this->user->fresh()->canAccessInstitute($this->recordInstitute));
    }

    public function test_generated_accounts_carry_their_institute_in_the_roles(): void
    {
        config(['database.layout' => InstituteDatabase::LAYOUT_PER_INSTITUTE]);

        // GenerateAccount (مراقبُ الأستاذ) يُسند دورَ الأستاذ في معهد سجلّه — فلا يفقد في per_institute معهدَه.
        $teacher = Teacher::factory()->create(['institute_id' => $this->recordInstitute->id]);
        $account = User::query()->findOrFail($teacher->fresh()->user_id);

        $this->assertSame([$this->recordInstitute->id], $account->instituteIds());
        $this->assertSame($this->recordInstitute->id, $account->homeInstituteId());
    }
}
