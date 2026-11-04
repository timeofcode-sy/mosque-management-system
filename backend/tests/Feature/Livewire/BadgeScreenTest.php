<?php

namespace Tests\Feature\Livewire;

use App\Enums\BadgeMetric;
use App\Models\Badge;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\StudentBadge;
use App\Support\DefaultBadges;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * شاشتا الشارات في اللوحة — م.10.3: الكتالوجُ (يُبذر عند أوّل فتح) وسجلُّ الأوسمة بمنحه وسحبه.
 */
class BadgeScreenTest extends TestCase
{
    use BuildsInstitute, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildInstitute();
    }

    public function test_the_catalog_is_seeded_on_first_visit_and_renders_every_category(): void
    {
        $this->get(route('badges.index'))->assertOk()->assertSee('الأكثر حفظاً')->assertSee('متطوّع');

        $this->assertSame(count(DefaultBadges::all()), Badge::query()->where('institute_id', $this->institute->id)->count());
    }

    public function test_a_badge_is_created_with_the_rules_of_its_kind(): void
    {
        Livewire::test('pages::badges.index')
            ->call('create')
            ->set('form.name', 'قارئ الجمعة')
            ->set('form.kind', 'milestone')
            ->set('form.metric', BadgeMetric::LibraryBooks->value)
            ->set('form.threshold', null)
            ->call('save')
            ->assertHasErrors('form.threshold')
            ->set('form.threshold', 3)
            ->call('save')
            ->assertHasNoErrors();

        $badge = Badge::query()->where('name', 'قارئ الجمعة')->sole();
        $this->assertSame(3.0, (float) $badge->threshold);
        $this->assertFalse($badge->teacher_can_award);
    }

    public function test_a_badge_can_be_paused(): void
    {
        $badge = Badge::factory()->create(['institute_id' => $this->institute->id]);

        Livewire::test('pages::badges.index')->call('toggle', $badge->id);

        $this->assertFalse($badge->refresh()->is_active);
    }

    public function test_an_award_is_given_and_revoked_from_the_log(): void
    {
        $badge = Badge::factory()->create(['institute_id' => $this->institute->id, 'name' => 'متطوّع']);
        $student = Student::factory()->create(['institute_id' => $this->institute->id, 'first_name' => 'عمر']);
        Enrollment::factory()->create(['course_circle_id' => $this->makeCourseCircle()->id, 'student_id' => $student->id]);

        $screen = Livewire::test('pages::badges.awards')
            ->call('openAward')
            ->set('studentSearch', 'عمر')
            ->assertSee($student->full_name)
            ->call('choose', $student->id)
            ->set('badgeId', $badge->id)
            ->set('note', 'نظّف المصلّى')
            ->call('award')
            ->assertHasNoErrors();

        $award = StudentBadge::query()->sole();
        $this->assertSame('نظّف المصلّى', $award->note);
        $this->assertSame($this->admin->id, $award->awarded_by);

        $screen->call('revoke', $award->id);
        $this->assertSoftDeleted($award);
    }

    public function test_the_honour_wall_prints(): void
    {
        $this->get(route('badges.honour-wall'))->assertOk()->assertSee('جدار الشرف');
    }
}
