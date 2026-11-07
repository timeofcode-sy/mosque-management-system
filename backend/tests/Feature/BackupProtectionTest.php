<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

/**
 * النسخةُ تخرج من الخادم حاملةً المعهد كلَّه: تُشفَّر، وتصل قرصاً آخر، وفشلُ وصولها لا يمرّ بصمت.
 */
class BackupProtectionTest extends TestCase
{
    use DatabaseMigrations;

    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = storage_path('framework/testing/backups-'.uniqid());
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);

        parent::tearDown();
    }

    private function archive(): string
    {
        return File::glob($this->directory.'/mousqe-*.zip')[0];
    }

    private function dumpName(): string
    {
        return config('database.default') === 'sqlite' ? 'database.sqlite' : 'database.sql';
    }

    public function test_a_password_encrypts_every_entry_of_the_archive(): void
    {
        config(['backup.password' => 'سرّ-النسخ']);

        $this->artisan('mousqe:backup', ['--path' => $this->directory])->assertSuccessful();

        $zip = new ZipArchive;
        $zip->open($this->archive());

        $this->assertSame(ZipArchive::EM_AES_256, $zip->statName($this->dumpName())['encryption_method']);
        $this->assertFalse($zip->getFromName($this->dumpName()));

        $zip->setPassword('سرّ-النسخ');
        $this->assertNotEmpty($zip->getFromName($this->dumpName()));
        $zip->close();
    }

    public function test_a_copy_reaches_the_offsite_disk(): void
    {
        Storage::fake('offsite');
        config(['backup.offsite_disk' => 'offsite']);

        $this->artisan('mousqe:backup', ['--path' => $this->directory])->assertSuccessful();

        Storage::disk('offsite')->assertExists(basename($this->archive()));
        $this->assertSame(filesize($this->archive()), Storage::disk('offsite')->size(basename($this->archive())));
    }

    public function test_an_unreachable_offsite_disk_fails_the_command(): void
    {
        config(['backup.offsite_disk' => 'no-such-disk']);

        $this->artisan('mousqe:backup', ['--path' => $this->directory])->assertFailed();

        $this->assertNotEmpty(File::glob($this->directory.'/mousqe-*.zip'));
    }
}
