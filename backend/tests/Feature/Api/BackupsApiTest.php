<?php

namespace Tests\Feature\Api;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\File;
use Tests\Concerns\BuildsApiActor;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;
use ZipArchive;

/**
 * «النسخ الاحتياطية» في برنامج الإدارة — `/api/v1/admin/backups`، للمبرمج وحده (`system.debug`).
 */
class BackupsApiTest extends TestCase
{
    /**
     * `DatabaseMigrations` لا `RefreshDatabase`: `VACUUM INTO` في sqlite لا يعمل داخل معاملة.
     */
    use BuildsApiActor, BuildsInstitute, DatabaseMigrations;

    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildInstitute();

        $this->directory = storage_path('framework/testing/backups-'.uniqid());
        config(['backup.path' => $this->directory]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);

        parent::tearDown();
    }

    public function test_the_developer_exports_then_downloads_the_archive(): void
    {
        $this->actingAsGlobalRole('developer');

        $name = $this->postJson('/api/v1/admin/backups')
            ->assertCreated()
            ->assertJsonStructure(['data' => ['name', 'bytes', 'created_at']])
            ->json('data.name');

        $this->assertMatchesRegularExpression('/^mousqe-\d{4}-\d{2}-\d{2}_\d{6}\.zip$/', $name);

        $this->getJson('/api/v1/admin/backups')
            ->assertOk()
            ->assertJsonPath('data.0.name', $name)
            ->assertJsonPath('driver', config('database.default'));

        $response = $this->get("/api/v1/admin/backups/{$name}")->assertOk()->assertDownload($name);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname(), ZipArchive::RDONLY));
        $this->assertNotFalse($zip->statName(config('database.default') === 'sqlite' ? 'database.sqlite' : 'database.sql'));
        $zip->close();
    }

    public function test_an_unknown_archive_is_not_found(): void
    {
        $this->actingAsGlobalRole('developer');

        $this->getJson('/api/v1/admin/backups/mousqe-2026-10-24_030000.zip')->assertNotFound();
        $this->getJson('/api/v1/admin/backups/..%2F.env')->assertNotFound();
    }

    public function test_the_super_admin_cannot_export(): void
    {
        File::ensureDirectoryExists($this->directory);
        File::put($this->directory.'/mousqe-2026-10-25_030000.zip', 'zip-bytes');

        $this->actingAsGlobalRole('super_admin');

        $this->getJson('/api/v1/admin/backups')->assertForbidden();
        $this->postJson('/api/v1/admin/backups')->assertForbidden();
        $this->getJson('/api/v1/admin/backups/mousqe-2026-10-25_030000.zip')->assertForbidden();

        $this->assertCount(1, File::files($this->directory));
    }

    public function test_bootstrap_hands_the_developer_alone_the_backup_permission(): void
    {
        $this->actingAsGlobalRole('developer');
        $this->assertContains('system.debug', $this->getJson('/api/v1/bootstrap')->json('user.permissions'));

        $this->actingAsGlobalRole('super_admin');
        $permissions = $this->getJson('/api/v1/bootstrap')->json('user.permissions');
        $this->assertNotContains('system.debug', $permissions);
        $this->assertContains('institutes.manage', $permissions);
    }
}
