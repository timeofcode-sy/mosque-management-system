<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\CourseCircle;
use App\Models\Institute;
use App\Models\Student;
use App\Support\PublicStats;
use Database\Seeders\TrialInstituteSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * أرقامُ «نزلاً» على الرئيسية: أعدادٌ مجمّعةٌ محفوظةٌ ساعة، ولا تظهر أصفاراً على نسخةٍ بلا بيانات.
 */
class PublicStatsTest extends TestCase
{
    use BuildsInstitute, RefreshDatabase;

    public function test_a_fresh_install_shows_no_numbers(): void
    {
        $this->get(route('home'))->assertOk()->assertDontSee('data-test="public-stats"', false);
    }

    public function test_the_home_page_counts_the_whole_system(): void
    {
        $this->buildInstitute();

        $stats = collect(PublicStats::get())->keyBy('key');

        $this->assertSame(1, $stats['institutes']['value']);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('data-test="public-stats"', false)
            ->assertSee('data-count-to="1"', false);
    }

    public function test_the_trial_institute_is_left_out_of_every_number(): void
    {
        $this->buildInstitute();
        $this->institute->update(['name' => TrialInstituteSeeder::IDENTITY['name']]);
        $trialCircle = $this->makeCourseCircle();
        $trialStudent = Student::factory()->create(['institute_id' => $this->institute->id]);
        Attendance::factory()->create(['student_id' => $trialStudent->id]);

        $this->buildInstitute();
        $this->makeCourseCircle();
        $student = Student::factory()->create(['institute_id' => $this->institute->id]);
        Attendance::factory()->create(['student_id' => $student->id]);

        $stats = collect(PublicStats::get())->keyBy('key')->map(fn (array $stat): int => $stat['value']);

        // مصنعُ الحضور يبني جلسته في معهدٍ آخر، فالمتوقَّعُ «الكلُّ ناقصَ التجريبي».
        $this->assertSame(Institute::query()->where('is_active', true)->count() - 1, $stats['institutes']);
        $this->assertSame(CourseCircle::query()->whereKeyNot($trialCircle->id)->count(), $stats['circles']);
        $this->assertSame(
            Student::query()->where('institute_id', '!=', $trialStudent->institute_id)->count(),
            $stats['students'],
        );
        $this->assertSame(
            Attendance::query()->whereKeyNot(Attendance::query()->where('student_id', $trialStudent->id)->value('id'))->count(),
            $stats['attendances'],
        );
    }

    public function test_the_numbers_are_cached_for_an_hour(): void
    {
        $this->assertSame(0, collect(PublicStats::get())->sum('value'));

        $this->buildInstitute();

        $this->assertSame(0, collect(PublicStats::get())->sum('value'));

        Cache::forget(PublicStats::CACHE_KEY);

        $this->assertGreaterThan(0, collect(PublicStats::get())->sum('value'));
    }
}
