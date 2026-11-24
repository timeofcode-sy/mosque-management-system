<?php

namespace Tests\Feature;

use App\Actions\AssignUserRole;
use App\Actions\CloseOwnInstitute;
use App\Actions\SetInstituteStatus;
use App\Enums\InstituteStatus;
use App\Enums\PanelRole;
use App\Models\BackupUpload;
use App\Models\Institute;
use App\Models\InstituteEvent;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Tests\Concerns\UsesInstituteFiles;
use Tests\TestCase;

/**
 * ✅ م.11.9b — الحذفُ النهائيّ في `per_institute`: نسخةٌ أخيرة تصل Telegram أوّلاً، ثم الملفُّ والصور وحساباتُ أهله
 * الذين لا معهدَ آخرَ لهم. وبلا نسخةٍ وصلت لا يُمسّ شيء، ولا يُحذف معهدٌ أعاده الفريق.
 */
class PerInstitutePurgeTest extends TestCase
{
    use UsesInstituteFiles;

    private Institute $closing;

    private Institute $neighbour;

    private User $director;

    private bool $telegramAccepts = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpInstituteFiles();
        Storage::fake('public');
        Sleep::fake();

        config([
            'backup.password' => 'كلمة-النسخ',
            'backup.telegram.token' => 'test-token',
            'backup.telegram.chat_id' => '-100123',
            'backup.telegram.pause_ms' => 0,
        ]);
        Http::fake(['api.telegram.org/*' => fn () => $this->telegramAccepts
            ? Http::response(['ok' => true, 'result' => ['message_id' => 55]])
            : Http::response(['ok' => false, 'description' => 'Bad Request: chat not found'], 400)]);

        $this->closing = $this->createInstituteWithFile('معهد يُغلق');
        $this->neighbour = $this->createInstituteWithFile('معهد مجاور');
        $this->director = $this->member($this->closing, PanelRole::Admin);
    }

    protected function tearDown(): void
    {
        $this->tearDownInstituteFiles();

        parent::tearDown();
    }

    public function test_a_closed_institute_is_backed_up_then_removed_with_its_lone_accounts(): void
    {
        Storage::disk('public')->put('logos/closing.png', 'شعار');
        Institute::query()->whereKey($this->closing->id)->toBase()->update(['logo_path' => 'logos/closing.png']);
        $both = $this->member($this->closing, PanelRole::Supervisor);
        $this->app->make(AssignUserRole::class)->system($both, PanelRole::Supervisor, $this->neighbour);

        $this->close();
        $this->artisan('institutes:prune-inactive')->assertSuccessful();

        $this->assertFileDoesNotExist($this->instituteDatabases()->path($this->closing));
        $this->assertFileExists($this->instituteDatabases()->path($this->neighbour));
        $this->assertNull(Institute::query()->find($this->closing->id));
        $this->assertNotNull(Institute::withTrashed()->find($this->closing->id), 'اسمُه وسجلُّه يبقيان للتدقيق');
        Storage::disk('public')->assertMissing('logos/closing.png');

        $this->assertNull(User::query()->find($this->director->id), 'لا معهدَ آخرَ له');
        $this->assertNotNull(User::query()->find($both->id), 'له دورٌ في المعهد المجاور');

        $this->assertSame(BackupUpload::SENT, BackupUpload::query()->where('institute_id', $this->closing->id)->sole()->status);
        $purged = InstituteEvent::query()->where('event', InstituteEvent::PURGED)->sole();
        $this->assertSame(1, $purged->data['accounts_removed']);
        Http::assertSent(fn ($request): bool => str_contains($request->url(), 'sendDocument'));
    }

    public function test_nothing_is_removed_when_the_last_backup_does_not_reach_telegram(): void
    {
        $this->telegramAccepts = false;
        $this->close();

        $this->artisan('institutes:prune-inactive')->assertFailed();

        $this->assertFileExists($this->instituteDatabases()->path($this->closing));
        $this->assertNotNull(Institute::query()->find($this->closing->id));
        $this->assertNotNull(User::query()->find($this->director->id));
    }

    public function test_nothing_is_removed_without_a_telegram_channel(): void
    {
        config(['backup.telegram.token' => null]);
        $this->close();

        $this->artisan('institutes:prune-inactive')->assertFailed();

        $this->assertFileExists($this->instituteDatabases()->path($this->closing));
    }

    public function test_an_institute_the_team_brought_back_is_not_removed_when_archived_again(): void
    {
        $this->close();
        $team = User::factory()->create();
        $team->assignGlobalRole('developer');
        $this->app->make(SetInstituteStatus::class)->handle($team, $this->closing->refresh(), InstituteStatus::Active);
        $this->app->make(SetInstituteStatus::class)->handle($team, $this->closing->refresh(), InstituteStatus::Archived);

        $this->travel(40)->days();
        $this->artisan('institutes:prune-inactive')->assertSuccessful();

        $this->assertFileExists($this->instituteDatabases()->path($this->closing));
    }

    public function test_it_waits_for_the_grace_period(): void
    {
        $this->app->make(CloseOwnInstitute::class)->handle($this->director, $this->closing, $this->closing->name);
        $this->travel(29)->days();

        $this->artisan('institutes:prune-inactive')->assertSuccessful();

        $this->assertFileExists($this->instituteDatabases()->path($this->closing));
    }

    private function close(): void
    {
        $this->app->make(CloseOwnInstitute::class)->handle($this->director, $this->closing->refresh(), $this->closing->name);
        $this->travel(31)->days();
    }

    private function member(Institute $institute, PanelRole $role): User
    {
        $user = User::factory()->create();
        $this->app->make(AssignUserRole::class)->system($user, $role, $institute);

        return $user;
    }
}
