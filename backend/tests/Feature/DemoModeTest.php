<?php

namespace Tests\Feature;

use App\Actions\ChangeUserPassword;
use App\Models\User;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * نسخةُ العرض (App\Support\Demo): لا تظهر ولا تعمل إلا حيث `NUZULN_DEMO=true`.
 */
class DemoModeTest extends TestCase
{
    use BuildsInstitute, RefreshDatabase;

    public function test_the_reset_refuses_to_wipe_a_real_installation(): void
    {
        $this->artisan('demo:reset')->assertFailed();
    }

    public function test_the_quick_logins_appear_on_the_demo_alone(): void
    {
        $this->get(route('login'))->assertOk()->assertDontSee('data-test="demo-accounts"', false);

        config(['nuzuln.demo.enabled' => true]);

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('data-test="demo-accounts"', false)
            ->assertSee('admin1000')
            ->assertSee('supervisor1000')
            ->assertSee('teacher1000')
            ->assertSee('demo1234')
            ->assertDontSee('dev1000')
            ->assertDontSee('sadmin1000')
            ->assertDontSee('guardian1000')
            ->assertDontSee('student1000');
    }

    public function test_the_demo_announces_itself_and_stays_out_of_search_engines(): void
    {
        $this->buildInstitute();

        $this->get(route('dashboard'))->assertOk()->assertDontSee('data-test="demo-banner"', false)
            ->assertHeaderMissing('X-Robots-Tag');

        config(['nuzuln.demo.enabled' => true]);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('data-test="demo-banner"', false)
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_the_demo_resets_nightly_and_takes_no_backups(): void
    {
        $this->app->make(ConsoleKernel::class)->all();
        $event = fn (string $command): Event => collect($this->app->make(Schedule::class)->events())
            ->first(fn (Event $event) => str_contains((string) $event->command, $command));

        $this->assertTrue($event('mousqe:backup')->filtersPass($this->app));
        $this->assertFalse($event('demo:reset')->filtersPass($this->app));

        config(['nuzuln.demo.enabled' => true]);

        $this->assertFalse($event('mousqe:backup')->filtersPass($this->app));
        $this->assertTrue($event('demo:reset')->filtersPass($this->app));
    }

    public function test_a_showcase_account_keeps_its_password_on_the_demo(): void
    {
        config(['nuzuln.demo.enabled' => true]);

        $developer = User::factory()->create();
        $developer->assignGlobalRole('developer');
        $showcase = User::factory()->create(['username' => 'teacher1000']);

        $this->expectException(RuntimeException::class);

        app(ChangeUserPassword::class)->handle($developer, $showcase);
    }
}
