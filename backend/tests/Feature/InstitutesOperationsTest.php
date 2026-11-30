<?php

namespace Tests\Feature;

use App\Actions\CloseOwnInstitute;
use App\Console\Commands\InstitutesUsageCommand;
use App\Enums\InstituteStatus;
use App\Models\AttendanceSession;
use App\Models\ChangeLog;
use App\Models\Institute;
use App\Models\InstituteEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * ✅ م.11.9 — تشغيلُ المعاهد كلَّ ليلة في `single`: السعةُ وآخرُ نشاط، والتنبيهُ على الخامل، وأرشفةُ ما سجّل نفسَه ولم
 * يبدأ. والحذفُ النهائيّ في PerInstitutePurgeTest: هنا يُرفض لأن بيانات المعاهد في قاعدةٍ واحدة.
 */
class InstitutesOperationsTest extends TestCase
{
    use BuildsInstitute, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildInstitute();
        config(['backup.telegram.token' => null, 'backup.telegram.chat_id' => null]);
    }

    public function test_usage_records_the_last_write_as_activity_and_keeps_the_report(): void
    {
        ChangeLog::query()->update(['created_at' => '2026-11-01 10:00:00']);
        $this->institute->forceFill(['last_activity_at' => null])->saveQuietly();

        $this->artisan('institutes:usage')->assertSuccessful();

        $this->assertSame('2026-11-01', $this->institute->refresh()->last_activity_at?->toDateString());
        $this->assertSame(1, Cache::get(InstitutesUsageCommand::CACHE_KEY)['institutes']);

        $this->actingAsTeam();
        $this->get(route('institutes.overview'))->assertSee('السعة');
    }

    public function test_usage_warns_the_team_on_telegram_when_the_quota_crosses_a_threshold(): void
    {
        $directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'nuzuln-usage-'.uniqid();
        mkdir($directory);
        file_put_contents($directory.DIRECTORY_SEPARATOR.'big.bin', str_repeat('x', 900));

        config([
            'nuzuln.tenancy.usage.path' => $directory,
            'nuzuln.tenancy.usage.disk_quota_gb' => 1000 / 1024 ** 3, // ألفُ بايت
            'backup.telegram.token' => 'test-token',
            'backup.telegram.chat_id' => '-100123',
        ]);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 7]])]);

        $this->artisan('institutes:usage')->assertSuccessful();

        Http::assertSent(fn ($request): bool => str_contains((string) $request['text'], 'القرص: 90') && str_contains((string) $request['text'], 'فوق 80%'));
        $this->assertSame(90.0, Cache::get(InstitutesUsageCommand::CACHE_KEY)['disk_percent']);

        @unlink($directory.DIRECTORY_SEPARATOR.'big.bin');
        @rmdir($directory);
    }

    /**
     * ✅ 2026-11-30 — بلا حصّةٍ مضبوطة يقيس قرصَ الخادم المشترك كلِّه: يُعرض الرقمُ ولا يُنبَّه به (نبّه 74% والحصّةُ 2%).
     */
    public function test_usage_does_not_warn_from_the_shared_server_disk_without_a_quota(): void
    {
        config([
            'nuzuln.tenancy.usage.disk_quota_gb' => null,
            'nuzuln.tenancy.usage.inode_quota' => null,
            'nuzuln.tenancy.usage.warn_at' => [0],
            'backup.telegram.token' => 'test-token',
            'backup.telegram.chat_id' => '-100123',
        ]);
        Http::fake();

        $this->artisan('institutes:usage')->assertSuccessful();

        Http::assertNothingSent();
        $this->assertNotNull(Cache::get(InstitutesUsageCommand::CACHE_KEY)['disk_percent'], 'الرقمُ يُعرض');
    }

    public function test_a_self_signup_that_never_started_is_archived_after_sixty_days(): void
    {
        $this->idleFor(61, source: 'self_signup');

        $this->artisan('institutes:prune-inactive')->assertSuccessful();

        $this->assertSame(InstituteStatus::Archived, $this->institute->refresh()->status);
        $archived = InstituteEvent::query()->where('event', InstituteEvent::INACTIVE_ARCHIVED)->sole();
        $this->assertSame(now()->subDays(61)->addDays(120)->toDateString(), $archived->data['purge_after']);
    }

    public function test_an_institute_with_data_is_only_warned_once_however_long_it_rests(): void
    {
        $this->idleFor(90, source: 'self_signup');
        AttendanceSession::factory()->create(['course_circle_id' => $this->makeCourseCircle()->id]);
        ChangeLog::query()->update(['created_at' => now()->subDays(90)]);

        $this->artisan('institutes:prune-inactive')->assertSuccessful();
        $this->artisan('institutes:prune-inactive')->assertSuccessful();

        $this->assertSame(InstituteStatus::Active, $this->institute->refresh()->status);
        $this->assertSame(1, InstituteEvent::query()->where('event', InstituteEvent::INACTIVITY_WARNED)->count());
    }

    public function test_an_institute_the_team_created_is_never_archived_by_the_schedule(): void
    {
        $this->idleFor(200, source: 'admin');

        $this->artisan('institutes:prune-inactive')->assertSuccessful();

        $this->assertSame(InstituteStatus::Active, $this->institute->refresh()->status);
        $this->assertSame(1, InstituteEvent::query()->where('event', InstituteEvent::INACTIVITY_WARNED)->count());
    }

    public function test_a_recent_institute_is_left_alone_and_a_dry_run_writes_nothing(): void
    {
        $this->idleFor(5, source: 'self_signup');
        $this->artisan('institutes:prune-inactive')->expectsOutputToContain('لا معهدَ خاملاً')->assertSuccessful();

        $this->idleFor(61, source: 'self_signup');
        $this->artisan('institutes:prune-inactive --dry-run')->expectsOutputToContain('يُؤرشف')->assertSuccessful();

        $this->assertSame(InstituteStatus::Active, $this->institute->refresh()->status);
        $this->assertSame(0, InstituteEvent::query()->count());
    }

    public function test_a_closed_institute_due_for_purge_is_refused_in_the_single_layout(): void
    {
        $this->app->make(CloseOwnInstitute::class)->handle($this->admin, $this->institute, $this->institute->name);
        $this->travel(31)->days();

        $this->artisan('institutes:prune-inactive')->assertFailed();

        $this->assertNotNull(Institute::query()->find($this->institute->id), 'لم يُحذف');
        $this->assertSame(0, InstituteEvent::query()->where('event', InstituteEvent::PURGED)->count());
    }

    private function idleFor(int $days, string $source): void
    {
        $since = now()->subDays($days);
        ChangeLog::query()->update(['created_at' => $since]);
        $this->institute->forceFill(['source' => $source, 'last_activity_at' => $since, 'signed_up_at' => $since])->saveQuietly();
    }

    private function actingAsTeam(): void
    {
        $this->admin->assignGlobalRole('developer');
    }
}
