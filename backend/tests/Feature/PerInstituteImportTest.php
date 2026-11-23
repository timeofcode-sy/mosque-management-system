<?php

namespace Tests\Feature;

use App\Actions\ImportInstitute;
use App\Models\ChangeLog;
use App\Models\Institute;
use App\Models\Student;
use App\Models\User;
use Tests\Concerns\BuildsImportWorkbook;
use Tests\Concerns\UsesInstituteFiles;
use Tests\TestCase;

/**
 * ✅ م.11.2b — استيرادُ معهدٍ من مصنّف في `per_institute`: المعهدُ الجديد يُنشأ بملفّه ثم يُكتب فيه، والإضافةُ إلى
 * معهدٍ قائم تُكتب في ملفّه، والرفضُ والتشغيلُ الجافّ لا يتركان معهداً ولا ملفّاً.
 */
class PerInstituteImportTest extends TestCase
{
    use BuildsImportWorkbook, UsesInstituteFiles;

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

    public function test_a_new_institute_is_imported_into_its_own_file(): void
    {
        $neighbour = $this->createInstituteWithFile('معهد مجاور');

        $result = $this->app->make(ImportInstitute::class)->handle($this->workbook());

        $this->assertSame([], $result['errors']);
        $institute = Institute::query()->where('name', 'معهد التجربة')->sole();
        $this->assertFileExists($this->instituteDatabases()->path($institute));
        $this->assertNull($this->instituteDatabases()->current(), 'يعود الاتصالُ إلى المركزية');

        [$students, $accounts, $streamed] = $this->instituteDatabases()->run($institute, fn (): array => [
            Student::query()->count(),
            Student::query()->whereNotNull('user_id')->pluck('user_id')->all(),
            ChangeLog::query()->where('table_name', 'institutes')->pluck('row_uuid')->all(),
        ]);

        $this->assertSame(4, $students);
        $this->assertCount(4, $accounts, 'لكل طالبٍ حسابٌ في المركزية');
        $this->assertSame(4, User::query()->whereIn('id', $accounts)->count());
        $this->assertSame([$institute->uuid], $streamed, 'التيّارُ مردومٌ بمعهده وحده لا بجاره');
        $this->assertSame(0, $this->instituteDatabases()->run($neighbour, fn (): int => Student::query()->count()));
    }

    public function test_a_dry_run_leaves_neither_an_institute_nor_a_file(): void
    {
        $result = $this->app->make(ImportInstitute::class)->handle($this->workbook(), dryRun: true);

        $this->assertSame([], $result['errors']);
        $this->assertSame(4, $result['counts']['الطلاب']);
        $this->assertSame(0, Institute::withTrashed()->count());
        $this->assertSame([], glob($this->instituteFilesDirectory.DIRECTORY_SEPARATOR.'institutes'.DIRECTORY_SEPARATOR.'*') ?: []);
    }

    public function test_circles_and_students_are_added_into_an_existing_institutes_file(): void
    {
        $institute = $this->createInstituteWithFile('معهد قائم');
        $workbook = $this->workbook();
        unset($workbook['المعهد']);

        $result = $this->app->make(ImportInstitute::class)->handle($workbook, into: $institute);

        $this->assertSame([], $result['errors']);
        $this->assertSame(4, $this->instituteDatabases()->run($institute, fn (): int => Student::query()->count()));
        $this->assertSame(1, Institute::query()->count());
    }
}
