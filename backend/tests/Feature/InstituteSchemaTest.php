<?php

namespace Tests\Feature;

use App\Support\CentralMigration;
use App\Support\InstituteMigration;
use App\Support\InstituteSchema;
use Illuminate\Database\Migrations\Migration;
use RuntimeException;
use Tests\TestCase;

/**
 * ✅ م.11.2 — خطّا الأساس (database/schema/central.sql و institute.sql) وقواعدُ ما بعدهما.
 */
class InstituteSchemaTest extends TestCase
{
    public function test_the_committed_baselines_match_what_the_migrations_build(): void
    {
        $this->artisan('institutes:schema', ['--check' => true])->assertSuccessful();
    }

    public function test_every_table_lives_on_exactly_one_side_except_migrations(): void
    {
        $central = $this->tablesIn(InstituteSchema::CENTRAL);
        $institute = $this->tablesIn(InstituteSchema::INSTITUTE);

        $this->assertSame(['migrations'], array_values(array_intersect($central, $institute)));
        $this->assertEqualsCanonicalizing(
            [...InstituteSchema::CENTRAL_TABLES, 'migrations'],
            $central,
            'كلُّ جدولٍ مركزيٍّ معلَنٌ في CENTRAL_TABLES وحاضرٌ في خطّ أساسه',
        );
        $this->assertContains('students', $institute);
        $this->assertContains('change_log', $institute);
        $this->assertNotContains('users', $institute);
    }

    public function test_the_institute_baseline_never_references_a_central_table(): void
    {
        $sql = (string) file_get_contents(InstituteSchema::path(InstituteSchema::INSTITUTE));
        $names = implode('|', InstituteSchema::CENTRAL_TABLES);

        $this->assertDoesNotMatchRegularExpression('/references\s+"('.$names.')"/i', $sql);
        $this->assertMatchesRegularExpression('/references\s+"students"/i', $sql, 'المراجعُ داخل ملف المعهد باقية');
    }

    public function test_both_baselines_record_the_whole_migration_history(): void
    {
        $migrations = collect(glob(database_path('migrations/*.php')) ?: [])
            ->map(fn (string $path): string => basename($path, '.php'))
            ->filter(fn (string $name): bool => $name <= InstituteSchema::LAST_UNSCOPED_MIGRATION)
            ->values();

        foreach ([InstituteSchema::CENTRAL, InstituteSchema::INSTITUTE] as $which) {
            $sql = (string) file_get_contents(InstituteSchema::path($which));

            foreach ($migrations as $migration) {
                $this->assertStringContainsString("'{$migration}'", $sql, "{$which} لا يسجّل {$migration}");
            }
        }
    }

    public function test_migrations_after_the_baseline_declare_their_target(): void
    {
        $this->assertFileExists(
            database_path('migrations/'.InstituteSchema::LAST_UNSCOPED_MIGRATION.'.php'),
            'LAST_UNSCOPED_MIGRATION يسمّي ترحيلاً موجوداً — وإلا انقلب الحدُّ بين التاريخ وما بعده',
        );

        foreach (glob(database_path('migrations/*.php')) ?: [] as $path) {
            if (basename($path, '.php') <= InstituteSchema::LAST_UNSCOPED_MIGRATION) {
                continue;
            }

            $migration = require $path;

            $this->assertInstanceOf(Migration::class, $migration);
            $this->assertTrue(
                $migration instanceof CentralMigration || $migration instanceof InstituteMigration,
                basename($path).' يمدّ CentralMigration أو InstituteMigration — وإلا لم يُعرف أين يعمل في per_institute',
            );
        }
    }

    public function test_foreign_keys_to_the_other_side_are_stripped_and_the_rest_kept(): void
    {
        $sql = 'CREATE TABLE "students" ("id" integer primary key, "name" varchar default \'a,b\', "user_id" integer, '
            .'"course_id" integer, foreign key("user_id") references "users"("id") on delete set null, '
            .'foreign key("course_id") references "courses"("id") on delete cascade)';

        $stripped = InstituteSchema::withoutReferencesTo($sql, ['users']);

        $this->assertStringNotContainsString('"users"', $stripped);
        $this->assertStringContainsString('references "courses"("id") on delete cascade', $stripped);
        $this->assertStringContainsString("default 'a,b'", $stripped, 'الفاصلةُ داخل نصٍّ مقتبس لا تقسم');
    }

    public function test_an_inline_column_reference_to_the_other_side_is_refused(): void
    {
        $this->expectException(RuntimeException::class);

        InstituteSchema::withoutReferencesTo('CREATE TABLE "x" ("user_id" integer references "users"("id"))', ['users'], 'x');
    }

    /**
     * @return list<string>
     */
    private function tablesIn(string $which): array
    {
        preg_match_all('/^CREATE TABLE "(\w+)"/m', (string) file_get_contents(InstituteSchema::path($which)), $matches);

        return $matches[1];
    }
}
