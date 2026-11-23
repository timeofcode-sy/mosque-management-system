<?php

namespace Tests\Concerns;

use App\Actions\CreateInstitute;
use App\Models\Institute;
use App\Support\InstituteDatabase;
use App\Support\InstituteSchema;
use Illuminate\Support\Facades\DB;

/**
 * ✅ م.11.2 — تخطيطُ `per_institute` على ملفّاتٍ حقيقية في مجلدٍ مؤقّت: مركزيةٌ من central.sql، وملفٌّ لكل
 * معهدٍ يُنشأ بـ CreateInstitute. بديلُ RefreshDatabase في اختبارات هذا التخطيط — القاعدةُ في الذاكرة لا
 * تُلحق بها قاعدةٌ أخرى، ولا تبقى بين اتصالين.
 *
 * على المستعمل أن يستدعي setUpInstituteFiles() في setUp و tearDownInstituteFiles() في tearDown.
 */
trait UsesInstituteFiles
{
    protected string $instituteFilesDirectory;

    protected function setUpInstituteFiles(): void
    {
        $this->instituteFilesDirectory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'nuzuln-files-'.bin2hex(random_bytes(6));
        mkdir($this->instituteFilesDirectory, 0777, true);

        $central = $this->instituteFilesDirectory.DIRECTORY_SEPARATOR.'central.sqlite';
        touch($central);
        (new InstituteSchema)->load(InstituteSchema::CENTRAL, $central);

        config([
            'database.layout' => InstituteDatabase::LAYOUT_PER_INSTITUTE,
            'database.institutes_path' => $this->instituteFilesDirectory.DIRECTORY_SEPARATOR.'institutes',
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => $central,
            // ذاكرةُ Spatie بين الطلبات في الاختبار نفسه تحمل أدواراً من ملفٍّ سابق.
            'cache.default' => 'array',
        ]);

        DB::purge('sqlite');
        $this->app->forgetInstance(InstituteDatabase::class);
    }

    protected function tearDownInstituteFiles(): void
    {
        DB::purge('sqlite');

        $this->removeDirectory($this->instituteFilesDirectory);
    }

    /**
     * يحذف المجلدَ وما تحته — بلا GLOB_BRACE، فهو غائبٌ عن بعض أنظمة لينكس (musl).
     */
    private function removeDirectory(string $directory): void
    {
        foreach (scandir($directory) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $directory.DIRECTORY_SEPARATOR.$entry;
            is_dir($path) ? $this->removeDirectory($path) : @unlink($path);
        }

        @rmdir($directory);
    }

    protected function instituteDatabases(): InstituteDatabase
    {
        return $this->app->make(InstituteDatabase::class);
    }

    /**
     * معهدٌ بملفّه — والاتصالُ بعده على المركزية كما كان.
     */
    protected function createInstituteWithFile(string $name = 'معهد الاختبار'): Institute
    {
        return $this->app->make(CreateInstitute::class)->handle(['name' => $name, 'is_active' => true]);
    }
}
