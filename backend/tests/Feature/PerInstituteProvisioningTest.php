<?php

namespace Tests\Feature;

use App\Models\ChangeLog;
use App\Models\Course;
use App\Models\Institute;
use App\Support\InstituteDatabase;
use App\Support\InstituteSchema;
use Illuminate\Support\Facades\DB;
use Mockery;
use RuntimeException;
use Tests\Concerns\UsesInstituteFiles;
use Tests\TestCase;

/**
 * ✅ م.11.2 — إنشاءُ ملف المعهد وترحيلُه على ملفّاتٍ حقيقية: مركزيةٌ من central.sql وملفٌّ لكل معهد.
 */
class PerInstituteProvisioningTest extends TestCase
{
    use UsesInstituteFiles;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpInstituteFiles();
    }

    protected function tearDown(): void
    {
        $this->tearDownInstituteFiles();

        parent::tearDown();
    }

    public function test_creating_an_institute_provisions_its_file_with_the_first_course(): void
    {
        $institute = $this->createInstituteWithFile('معهد النور');

        $this->assertFileExists($this->instituteDatabases()->path($institute));
        $this->assertNull($this->instituteDatabases()->current(), 'CreateInstitute يعيد الاتصالَ إلى ما كان عليه');
        $this->assertSame(1, DB::table('institutes')->count(), 'السجلُّ في المركزية');

        $this->instituteDatabases()->run($institute, function () use ($institute): void {
            $this->assertSame(1, Course::query()->count());
            $this->assertTrue(
                ChangeLog::query()->where('table_name', 'institutes')->where('row_uuid', $institute->uuid)->exists(),
                'إنشاءُ المعهد في تيّار ملفّه — فتراه أجهزتُه من since=0',
            );
            $this->assertSame([], $this->mainTables(['users', 'institutes', 'roles']), 'لا جدولَ مركزيّاً في ملف المعهد');
        });
    }

    public function test_each_institute_gets_its_own_isolated_file(): void
    {
        $first = $this->createInstituteWithFile('معهد أ');
        $second = $this->createInstituteWithFile('معهد ب');

        $this->instituteDatabases()->run($first, fn () => Course::query()->update(['name' => 'دورة أ']));

        $this->assertSame('دورة أ', $this->instituteDatabases()->run($first, fn () => Course::query()->value('name')));
        $this->assertNotSame('دورة أ', $this->instituteDatabases()->run($second, fn () => Course::query()->value('name')));
        $this->assertSame(2, Institute::query()->count());
    }

    public function test_a_failed_provision_leaves_neither_the_row_nor_the_file(): void
    {
        $schema = Mockery::mock(InstituteSchema::class);
        $schema->shouldReceive('load')->andThrow(new RuntimeException('قرصٌ ممتلئ'));
        $this->app->instance(InstituteSchema::class, $schema);

        try {
            $this->createInstituteWithFile('معهد يفشل');
            $this->fail('كان يجب أن يفشل');
        } catch (RuntimeException $exception) {
            $this->assertSame('قرصٌ ممتلئ', $exception->getMessage());
        }

        $this->assertSame(0, Institute::withTrashed()->count());
        $this->assertSame([], glob($this->instituteFilesDirectory.DIRECTORY_SEPARATOR.'institutes'.DIRECTORY_SEPARATOR.'*') ?: []);
    }

    public function test_an_existing_file_is_never_overwritten(): void
    {
        $institute = $this->createInstituteWithFile('معهد قائم');

        $this->expectExceptionMessage('وجودٌ سابق');
        $this->instituteDatabases()->create($institute);
    }

    public function test_institutes_migrate_runs_institute_migrations_in_every_file_and_central_ones_centrally(): void
    {
        $first = $this->createInstituteWithFile('معهد أ');
        $second = $this->createInstituteWithFile('معهد ب');
        $this->registerProbeMigrations();

        $this->artisan('institutes:migrate')->assertSuccessful();
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();

        foreach ([$first, $second] as $institute) {
            $this->assertSame(['probe_institute'], $this->instituteDatabases()->run($institute, fn () => $this->mainTables(['probe_institute', 'probe_central'])));
        }

        $this->assertSame(['probe_central'], $this->mainTables(['probe_institute', 'probe_central']));

        // متماثل: الإعادةُ لا تكرّر شيئاً.
        $this->artisan('institutes:migrate')->assertSuccessful();
    }

    public function test_a_missing_file_fails_the_command_without_stopping_the_others(): void
    {
        $lost = $this->createInstituteWithFile('معهد ضاع ملفُّه');
        $kept = $this->createInstituteWithFile('معهد سليم');
        $this->registerProbeMigrations();
        DB::purge('sqlite');
        unlink($this->instituteDatabases()->path($lost));

        $this->artisan('institutes:migrate')->assertFailed();

        $this->assertSame(['probe_institute'], $this->instituteDatabases()->run($kept, fn () => $this->mainTables(['probe_institute'])));
    }

    public function test_editing_an_institute_from_another_file_records_the_change_in_its_own_file(): void
    {
        $working = $this->createInstituteWithFile('المعهد العامل');
        $edited = $this->createInstituteWithFile('معهد يُعدَّل');

        $this->instituteDatabases()->use($working);
        $edited->update(['name' => 'معهد عُدّل اسمه']);

        $updates = fn (): int => ChangeLog::query()->where('row_uuid', $edited->uuid)->where('operation', 'update')->count();

        $this->assertSame(0, $updates(), 'لا يُكتب في ملف المعهد العامل');
        $this->assertSame($working->id, $this->instituteDatabases()->current()?->id, 'ويبقى العاملُ عاملاً بعده');
        $this->assertSame(1, $this->instituteDatabases()->run($edited, $updates));
    }

    public function test_the_single_layout_keeps_institutes_migrate_a_no_op(): void
    {
        config(['database.layout' => InstituteDatabase::LAYOUT_SINGLE]);

        $this->artisan('institutes:migrate')->expectsOutputToContain('single')->assertSuccessful();
    }

    /**
     * أسماءُ ما يوجد من هذه الجداول في القاعدة الرئيسة وحدها (لا الملحقة).
     *
     * @param  array<int, string>  $tables
     * @return list<string>
     */
    private function mainTables(array $tables): array
    {
        return DB::table('main.sqlite_master')
            ->where('type', 'table')
            ->whereIn('name', $tables)
            ->orderBy('name')
            ->pluck('name')
            ->all();
    }

    /**
     * ترحيلان مؤقّتان: أحدُهما لملف المعهد والآخرُ للمركزية — في مجلدٍ يُسجَّل لدى الـ Migrator.
     */
    private function registerProbeMigrations(): void
    {
        $path = $this->instituteFilesDirectory.DIRECTORY_SEPARATOR.'migrations';
        @mkdir($path);

        $template = <<<'PHP'
<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends App\Support\%s
{
    public function up(): void
    {
        Schema::create('%s', fn (Blueprint $table) => $table->id());
    }
};
PHP;

        file_put_contents($path.'/2099_01_01_000000_create_probe_institute.php', sprintf($template, 'InstituteMigration', 'probe_institute'));
        file_put_contents($path.'/2099_01_01_000001_create_probe_central.php', sprintf($template, 'CentralMigration', 'probe_central'));

        $this->app->make('migrator')->path($path);
    }
}
