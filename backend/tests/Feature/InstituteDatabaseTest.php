<?php

namespace Tests\Feature;

use App\Models\Institute;
use App\Support\InstituteDatabase;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;
use Tests\TestCase;

/**
 * ✅ م.11.1 — ملفُّ SQLite لكل معهد، والمركزيةُ ملحقةٌ به (InstituteDatabase).
 *
 * يُبنى هنا تخطيطٌ حقيقي على ملفّات مؤقتة: مركزيةٌ فيها `users`، وملفّا معهدين فيهما `students`.
 * لا RefreshDatabase: القاعدةُ في الذاكرة لا تصلح لتبديل الملفّات، والاختبارُ يملك ملفّاته.
 */
class InstituteDatabaseTest extends TestCase
{
    private string $directory;

    private Institute $first;

    private Institute $second;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'nuzuln-institutes-'.bin2hex(random_bytes(6));
        mkdir($this->directory.DIRECTORY_SEPARATOR.'institutes', 0777, true);

        $central = $this->directory.DIRECTORY_SEPARATOR.'central.sqlite';
        $this->makeDatabase($central, [
            'CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT NOT NULL)',
            "INSERT INTO users (id, name) VALUES (1, 'أستاذ أ'), (2, 'أستاذ ب')",
        ]);

        $this->first = $this->institute(1, 'معهد أ');
        $this->second = $this->institute(2, 'معهد ب');

        $this->makeDatabase($this->institutePath($this->first), [
            'CREATE TABLE students (id INTEGER PRIMARY KEY, name TEXT NOT NULL, user_id INTEGER)',
            "INSERT INTO students (id, name, user_id) VALUES (1, 'طالب من أ', 1)",
        ]);
        $this->makeDatabase($this->institutePath($this->second), [
            'CREATE TABLE students (id INTEGER PRIMARY KEY, name TEXT NOT NULL, user_id INTEGER)',
            "INSERT INTO students (id, name, user_id) VALUES (1, 'طالب من ب', 2)",
        ]);

        config([
            'database.layout' => InstituteDatabase::LAYOUT_PER_INSTITUTE,
            'database.institutes_path' => $this->directory.DIRECTORY_SEPARATOR.'institutes',
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => $central,
        ]);

        DB::purge('sqlite');
        $this->app->forgetInstance(InstituteDatabase::class);
    }

    protected function tearDown(): void
    {
        // ويندوز لا يحذف ملفاً مفتوحاً: يُغلق الاتصالُ أوّلاً.
        DB::purge('sqlite');

        foreach (glob($this->directory.DIRECTORY_SEPARATOR.'institutes'.DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
            @unlink($file);
        }

        @rmdir($this->directory.DIRECTORY_SEPARATOR.'institutes');
        @unlink($this->directory.DIRECTORY_SEPARATOR.'central.sqlite');
        @rmdir($this->directory);

        parent::tearDown();
    }

    public function test_the_institute_file_becomes_the_main_database_and_sees_central_tables(): void
    {
        $this->databases()->use($this->first);

        $this->assertSame(['طالب من أ'], DB::table('students')->pluck('name')->all());
        $this->assertSame(2, DB::table('users')->count(), 'الحساباتُ تُقرأ من المركزية الملحقة');
        $this->assertSame($this->first->id, $this->databases()->current()?->id);
    }

    public function test_switching_institutes_switches_files(): void
    {
        $this->databases()->use($this->first);
        $this->databases()->use($this->second);

        $this->assertSame(['طالب من ب'], DB::table('students')->pluck('name')->all());
    }

    public function test_a_join_across_the_two_files_works_unqualified(): void
    {
        $this->databases()->use($this->second);

        $teacher = DB::table('students')
            ->join('users', 'users.id', '=', 'students.user_id')
            ->value('users.name');

        $this->assertSame('أستاذ ب', $teacher);
    }

    public function test_writes_to_central_tables_land_in_the_central_file(): void
    {
        $this->databases()->use($this->first);

        DB::table('users')->insert(['id' => 3, 'name' => 'مدير جديد']);
        DB::purge('sqlite');

        $central = new PDO('sqlite:'.$this->databases()->centralPath());

        $this->assertSame(3, (int) $central->query('SELECT COUNT(*) FROM users')->fetchColumn());
        $this->assertSame(1, (int) $this->pdo($this->institutePath($this->first))
            ->query("SELECT COUNT(*) FROM sqlite_master WHERE name = 'students'")->fetchColumn());
        $this->assertSame(0, (int) $this->pdo($this->institutePath($this->first))
            ->query("SELECT COUNT(*) FROM sqlite_master WHERE name = 'users'")->fetchColumn(), 'لا جدولَ مركزيّاً يُنشأ في ملف المعهد');
    }

    public function test_without_an_institute_no_institute_table_is_reachable(): void
    {
        $this->databases()->use($this->first);
        $this->databases()->use(null);

        $this->assertSame(2, DB::table('users')->count());

        $this->expectException(QueryException::class);
        DB::table('students')->count();
    }

    public function test_run_restores_the_previous_institute(): void
    {
        $this->databases()->use($this->first);

        $inside = $this->databases()->run($this->second, fn () => DB::table('students')->value('name'));

        $this->assertSame('طالب من ب', $inside);
        $this->assertSame($this->first->id, $this->databases()->current()?->id);
        $this->assertSame('طالب من أ', DB::table('students')->value('name'));
    }

    public function test_run_restores_even_when_the_callback_throws(): void
    {
        try {
            $this->databases()->run($this->second, fn () => throw new RuntimeException('فشل'));
        } catch (RuntimeException) {
        }

        $this->assertNull($this->databases()->current());
        $this->assertSame(2, DB::table('users')->count());
    }

    public function test_an_institute_without_its_file_is_refused_and_no_empty_file_is_created(): void
    {
        $missing = $this->institute(3, 'معهد بلا ملف');

        try {
            $this->databases()->use($missing);
            $this->fail('كان يجب أن يُرفض');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('معهد بلا ملف', $exception->getMessage());
        }

        $this->assertFileDoesNotExist($this->institutePath($missing));
        $this->assertNull($this->databases()->current());
    }

    public function test_switching_inside_a_transaction_is_refused(): void
    {
        $this->databases()->use($this->first);

        DB::beginTransaction();

        try {
            $this->expectExceptionMessage('لا يُبدَّل المعهدُ داخل معاملة.');
            $this->databases()->use($this->second);
        } finally {
            DB::rollBack();
        }
    }

    public function test_using_the_same_institute_again_keeps_the_open_connection(): void
    {
        $this->databases()->use($this->first);
        $pdo = DB::connection()->getPdo();

        $this->databases()->use($this->first);

        $this->assertSame($pdo, DB::connection()->getPdo());
    }

    public function test_the_single_layout_never_touches_the_connection(): void
    {
        config(['database.layout' => InstituteDatabase::LAYOUT_SINGLE]);
        $this->app->forgetInstance(InstituteDatabase::class);
        $before = config('database.connections.sqlite.database');

        $this->databases()->use($this->first);

        $this->assertNull($this->databases()->current());
        $this->assertSame($before, config('database.connections.sqlite.database'));
    }

    private function databases(): InstituteDatabase
    {
        return $this->app->make(InstituteDatabase::class);
    }

    private function institute(int $id, string $name): Institute
    {
        return (new Institute)->forceFill(['id' => $id, 'uuid' => 'test-institute-'.$id, 'name' => $name]);
    }

    private function institutePath(Institute $institute): string
    {
        return $this->directory.DIRECTORY_SEPARATOR.'institutes'.DIRECTORY_SEPARATOR.$institute->uuid.'.sqlite';
    }

    /**
     * @param  array<int, string>  $statements
     */
    private function makeDatabase(string $path, array $statements): void
    {
        $pdo = $this->pdo($path);

        foreach ($statements as $statement) {
            $pdo->exec($statement);
        }
    }

    private function pdo(string $path): PDO
    {
        $pdo = new PDO('sqlite:'.$path);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        return $pdo;
    }
}
