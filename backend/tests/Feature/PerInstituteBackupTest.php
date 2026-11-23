<?php

namespace Tests\Feature;

use App\Models\BackupUpload;
use App\Models\Institute;
use App\Models\Student;
use App\Models\Teacher;
use App\Support\InstituteSyncEpoch;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Tests\Concerns\UsesInstituteFiles;
use Tests\TestCase;
use ZipArchive;

/**
 * ✅ م.11.4 — النسخُ الاحتياطية في `per_institute`: أرشيفٌ مشفّر للمركزية ولكل ملف معهد، يُرسل إلى Telegram، ويُبقي
 * الخادمُ آخرَه وحده — واستعادةُ معهدٍ واحد من أرشيفه دون أن يرجع غيرُه.
 */
class PerInstituteBackupTest extends TestCase
{
    use UsesInstituteFiles;

    private const string PASSWORD = 'كلمة-النسخ-السرّية';

    private Institute $first;

    private Institute $second;

    private string $backups;

    /** ما يردّ به Telegram المزيّف: قبولٌ أو رفض. */
    private bool $telegramAccepts = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpInstituteFiles();
        Storage::fake('public');
        // مهلُ إعادة المحاولة بين رسالتين حقيقيةٌ في الإنتاج، ولا معنى لانتظارها هنا.
        Sleep::fake();

        $this->backups = $this->instituteFilesDirectory.DIRECTORY_SEPARATOR.'backups';
        config([
            'backup.path' => $this->backups,
            'backup.password' => self::PASSWORD,
            'backup.telegram.token' => 'test-token',
            'backup.telegram.chat_id' => '-100123',
            'backup.telegram.pause_ms' => 0,
        ]);
        $this->fakeTelegram();

        $this->first = $this->createInstituteWithFile('معهد النور');
        $this->second = $this->createInstituteWithFile('معهد الفرقان');
    }

    protected function tearDown(): void
    {
        $this->tearDownInstituteFiles();

        parent::tearDown();
    }

    public function test_the_central_database_and_every_file_reach_telegram_encrypted(): void
    {
        $this->instituteDatabases()->run($this->first, function (): void {
            Storage::disk('public')->put('students/omar.jpg', 'صورة');
            Student::factory()->create(['institute_id' => $this->first->id, 'photo_path' => 'students/omar.jpg']);
        });

        $this->artisan('mousqe:backup')->assertSuccessful();

        Http::assertSentCount(3);
        $this->assertSame(3, BackupUpload::query()->where('status', BackupUpload::SENT)->count());
        $this->assertCount(1, glob($this->backups.'/central/nuzuln-central-*.zip'));

        $zip = new ZipArchive;
        $zip->open($this->latestArchive($this->first));

        $this->assertNotSame(0, $zip->statName('institute.sqlite')['encryption_method'], 'مشفّر');
        $zip->setPassword(self::PASSWORD);
        $this->assertSame($this->first->uuid, json_decode((string) $zip->getFromName('manifest.json'), true)['institute_uuid']);
        $this->assertSame('صورة', $zip->getFromName('uploads/students/omar.jpg'), 'صورُ المعهد معه');
        $zip->close();
    }

    public function test_an_unchanged_file_is_skipped_and_the_server_keeps_only_the_latest(): void
    {
        $this->artisan('mousqe:backup')->assertSuccessful();
        $this->travel(2)->minutes();

        $this->instituteDatabases()->run($this->first, fn () => Teacher::factory()->create(['institute_id' => $this->first->id]));
        $this->artisan('mousqe:backup')->expectsOutputToContain('لم يتغيّر')->assertSuccessful();

        Http::assertSentCount(5); // 3 ثم المركزيةُ والمعهدُ الذي تغيّر
        $this->assertCount(1, glob($this->instituteFilesDirectory.'/backups/institutes/'.$this->first->uuid.'/*.zip'), 'آخرُ نسخةٍ وحدها على الخادم');
        $this->assertSame(2, BackupUpload::query()->where('institute_id', $this->first->id)->count());
        $this->assertSame(1, BackupUpload::query()->where('institute_id', $this->second->id)->count());
    }

    public function test_a_failed_upload_keeps_the_local_archives_and_fails(): void
    {
        $this->telegramAccepts = false;

        $this->artisan('mousqe:backup')->assertFailed();
        $this->travel(2)->minutes();
        $this->artisan('mousqe:backup', ['--all' => true])->assertFailed();

        $this->assertSame(6, BackupUpload::query()->where('status', BackupUpload::FAILED)->count());
        $this->assertStringContainsString('chat not found', (string) BackupUpload::query()->value('error'));
        $this->assertCount(2, glob($this->instituteFilesDirectory.'/backups/institutes/'.$this->first->uuid.'/*.zip'), 'لا تُحذف نسخةٌ لم تصل');
    }

    public function test_a_large_archive_goes_in_parts(): void
    {
        config(['backup.telegram.part_bytes' => 16 * 1024]);

        $this->artisan('mousqe:backup')->assertSuccessful();

        $upload = BackupUpload::query()->where('institute_id', $this->first->id)->sole();

        $this->assertGreaterThan(1, $upload->parts);
        $this->assertCount($upload->parts, $upload->message_ids);
        Http::assertSent(fn (Request $request): bool => str_contains((string) $request->body(), '.zip.002'));
    }

    public function test_nothing_is_sent_without_a_password(): void
    {
        config(['backup.password' => null]);

        $this->artisan('mousqe:backup')->assertFailed();

        Http::assertNothingSent();
    }

    public function test_without_telegram_the_archives_stay_on_the_server(): void
    {
        config(['backup.telegram.token' => null]);

        $this->artisan('mousqe:backup')->assertSuccessful();

        Http::assertNothingSent();
        $this->assertSame(3, BackupUpload::query()->where('status', BackupUpload::LOCAL)->count());
    }

    public function test_the_telegram_test_sends_a_message(): void
    {
        $this->artisan('mousqe:backup', ['--telegram-test' => true])->assertSuccessful();

        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/sendMessage'));
        $this->assertSame(0, BackupUpload::query()->count());
    }

    public function test_restoring_one_institute_brings_its_data_back_without_touching_the_other(): void
    {
        $this->instituteDatabases()->run($this->first, function (): void {
            Storage::disk('public')->put('teachers/before.jpg', 'قبل');
            Teacher::factory()->create(['institute_id' => $this->first->id, 'display_name' => 'أستاذ قبل النسخة', 'photo_path' => 'teachers/before.jpg']);
        });
        $this->artisan('mousqe:backup')->assertSuccessful();
        $archive = $this->latestArchive($this->first);
        $epochBefore = $this->instituteDatabases()->run($this->first, fn (): int => InstituteSyncEpoch::for($this->first));

        // بعد النسخة: خطأٌ في المعهد الأوّل يُراد التراجعُ عنه، وعملٌ صحيح في الثاني يجب أن يبقى.
        $this->instituteDatabases()->run($this->first, function (): void {
            Teacher::query()->where('display_name', 'أستاذ قبل النسخة')->forceDelete();
            Teacher::factory()->create(['institute_id' => $this->first->id, 'display_name' => 'أستاذ بعد النسخة']);
        });
        Storage::disk('public')->delete('teachers/before.jpg');
        $this->instituteDatabases()->run($this->second, fn () => Teacher::factory()->create(['institute_id' => $this->second->id, 'display_name' => 'أستاذ المعهد الجار']));

        $this->artisan('institutes:restore', ['institute' => $this->first->uuid, '--file' => $archive, '--force' => true])
            ->assertSuccessful();

        $names = fn (Institute $institute): array => $this->instituteDatabases()->run($institute, fn (): array => Teacher::query()->pluck('display_name')->all());

        $this->assertContains('أستاذ قبل النسخة', $names($this->first));
        $this->assertNotContains('أستاذ بعد النسخة', $names($this->first));
        $this->assertContains('أستاذ المعهد الجار', $names($this->second), 'الجارُ لا يرجع إلى الوراء');
        $this->assertSame('قبل', Storage::disk('public')->get('teachers/before.jpg'), 'والصورةُ الناقصة تعود');
        $this->assertSame($epochBefore + 1, $this->instituteDatabases()->run($this->first, fn (): int => InstituteSyncEpoch::for($this->first)), 'أجهزتُه تعيد البناء');
        $this->assertSame((int) config('nuzuln.sync.epoch'), $this->instituteDatabases()->run($this->second, fn (): int => InstituteSyncEpoch::for($this->second)), 'وأجهزةُ الجار لا');
        $this->assertCount(1, glob($this->instituteDatabases()->path($this->first).'.before-restore-*'), 'الملفُّ السابق جانباً لا محذوفاً');
    }

    public function test_an_archive_of_another_institute_is_refused(): void
    {
        $this->artisan('mousqe:backup')->assertSuccessful();

        $this->artisan('institutes:restore', ['institute' => $this->second->uuid, '--file' => $this->latestArchive($this->first), '--force' => true])
            ->expectsOutputToContain('لمعهدٍ آخر')
            ->assertFailed();
    }

    private function fakeTelegram(): void
    {
        $messageId = 100;

        Http::fake(['api.telegram.org/*' => function () use (&$messageId) {
            return $this->telegramAccepts
                ? Http::response(['ok' => true, 'result' => ['message_id' => ++$messageId]])
                : Http::response(['ok' => false, 'description' => 'Bad Request: chat not found'], 400);
        }]);
    }

    private function latestArchive(Institute $institute): string
    {
        $archives = glob($this->backups.'/institutes/'.$institute->uuid.'/*.zip') ?: [];
        sort($archives);

        return (string) end($archives);
    }
}
