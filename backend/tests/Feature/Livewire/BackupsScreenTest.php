<?php

namespace Tests\Feature\Livewire;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\File;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;
use ZipArchive;

/**
 * «النسخ الاحتياطية» — تصديرُ قاعدة البيانات كاملةً من اللوحة، للمبرمج وحده.
 */
class BackupsScreenTest extends TestCase
{
    /**
     * `DatabaseMigrations` لا `RefreshDatabase`: `VACUUM INTO` في sqlite لا يعمل داخل معاملة
     * (انظر BackupCommandTest).
     */
    use BuildsInstitute, DatabaseMigrations;

    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildInstitute();

        $this->directory = storage_path('framework/testing/backups-'.uniqid());
        config(['backup.path' => $this->directory]);

        $developer = User::factory()->create();
        $developer->assignGlobalRole('developer');
        $this->actingAs($developer);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);

        parent::tearDown();
    }

    public function test_exporting_hands_over_an_archive_that_holds_the_database(): void
    {
        $response = $this->post(route('system.backups.store'))->assertOk()->assertDownload();

        $path = $response->baseResponse->getFile()->getPathname();

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path, ZipArchive::RDONLY));
        $this->assertNotFalse($zip->statName(config('database.default') === 'sqlite' ? 'database.sqlite' : 'database.sql'));
        $zip->close();

        // والنسخةُ تبقى بين النسخ تُنزَّل ثانيةً.
        $this->get(route('system.backups'))->assertOk()->assertSee(basename($path));
    }

    public function test_a_stored_backup_downloads_by_its_name(): void
    {
        File::ensureDirectoryExists($this->directory);
        File::put($this->directory.'/mousqe-2026-10-25_030000.zip', 'zip-bytes');

        $this->get(route('system.backups'))
            ->assertOk()
            ->assertSee('mousqe-2026-10-25_030000.zip');

        $this->get(route('system.backups.download', 'mousqe-2026-10-25_030000.zip'))
            ->assertOk()
            ->assertDownload('mousqe-2026-10-25_030000.zip');

        $this->get(route('system.backups.download', 'mousqe-2026-10-24_030000.zip'))->assertNotFound();
        $this->get('system/backups/..%2F.env')->assertNotFound();
    }

    public function test_only_the_developer_reaches_the_export(): void
    {
        File::ensureDirectoryExists($this->directory);
        File::put($this->directory.'/mousqe-2026-10-25_030000.zip', 'zip-bytes');

        $superAdmin = User::factory()->create();
        $superAdmin->assignGlobalRole('super_admin');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($superAdmin);

        $this->get(route('system.backups'))->assertForbidden();
        $this->post(route('system.backups.store'))->assertForbidden();
        $this->get(route('system.backups.download', 'mousqe-2026-10-25_030000.zip'))->assertForbidden();

        $this->assertSame(['mousqe-2026-10-25_030000.zip'], array_map('basename', File::files($this->directory)));
    }
}
