<?php

namespace Tests\Feature;

use App\Support\PublicStats;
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

    public function test_the_numbers_are_cached_for_an_hour(): void
    {
        $this->assertSame(0, collect(PublicStats::get())->sum('value'));

        $this->buildInstitute();

        $this->assertSame(0, collect(PublicStats::get())->sum('value'));

        Cache::forget(PublicStats::CACHE_KEY);

        $this->assertGreaterThan(0, collect(PublicStats::get())->sum('value'));
    }
}
