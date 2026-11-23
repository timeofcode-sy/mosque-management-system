<?php

namespace Tests\Feature;

use App\Actions\CreateInstitute;
use App\Models\Institute;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Support\InstituteDatabase;
use App\Support\InstituteRows;
use App\Support\InstituteSchema;
use Database\Seeders\PersonalTraitSeeder;
use Illuminate\Support\Facades\DB;
use PDO;
use Tests\TestCase;

/**
 * ✅ م.11.3 — `institutes:split` من قاعدةٍ واحدة حقيقية (ملفُّ SQLite مرحَّل ببيانات معهدين) إلى مركزيةٍ وملفَّين،
 * ثم الخادمُ نفسُه بتخطيط `per_institute` على الناتج: التوكنُ القديم يعمل، ومؤشّرُ الجهاز صالحٌ بلا إعادة سحب.
 */
class InstitutesSplitTest extends TestCase
{
    private const string PASSWORD = 'كلمة-سر-الاختبار-1';

    private string $directory;

    private string $source;

    private string $target;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'nuzuln-split-'.bin2hex(random_bytes(6));
        $this->source = $this->directory.DIRECTORY_SEPARATOR.'single.sqlite';
        $this->target = $this->directory.DIRECTORY_SEPARATOR.'databases';
        mkdir($this->directory, 0777, true);
        touch($this->source);

        config([
            'database.layout' => InstituteDatabase::LAYOUT_SINGLE,
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => $this->source,
            'cache.default' => 'array',
        ]);
        DB::purge('sqlite');
        $this->app->forgetInstance(InstituteDatabase::class);

        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
    }

    protected function tearDown(): void
    {
        DB::purge('sqlite');
        DB::purge('split_target');
        $this->removeDirectory($this->directory);

        parent::tearDown();
    }

    public function test_every_institute_table_has_a_condition(): void
    {
        preg_match_all('/^CREATE TABLE "(\w+)"/m', (string) file_get_contents(InstituteSchema::path(InstituteSchema::INSTITUTE)), $matches);

        $this->assertEqualsCanonicalizing(
            array_values(array_diff($matches[1], ['migrations'])),
            InstituteRows::tables(),
            'جدولُ معهدٍ بلا شرطٍ في InstituteRows يوقف التقسيم — يُضاف هناك',
        );
    }

    public function test_a_single_database_splits_into_files_that_serve_the_same_devices(): void
    {
        [$first, $second, $teacher] = $this->buildTwoInstitutes();
        $token = $this->tokenFor($teacher);
        $before = $this->withToken($token)->getJson('/api/v1/sync/pull?since=0&app=teacher')->assertOk();
        $sourceHash = hash_file('sha256', $this->source);
        DB::purge('sqlite');

        $this->artisan('institutes:split', ['--to' => $this->target])
            ->expectsOutputToContain('تطابق')
            ->assertSuccessful();

        $this->assertSame($sourceHash, hash_file('sha256', $this->source), 'لا يُكتب في المصدر');
        $this->assertSame(2, $this->countIn($this->filePath($first), 'students'));
        $this->assertSame(1, $this->countIn($this->filePath($second), 'students'));
        $this->assertSame(0, $this->countIn($this->target.'/central.sqlite', 'sqlite_master', "name = 'students'"), 'لا جدولَ معهدٍ في المركزية');

        $this->switchToTheSplit();

        $after = $this->withToken($token)->getJson('/api/v1/sync/pull?since='.$before->json('server_seq').'&app=teacher');

        $after->assertOk();
        $this->assertSame([], $after->json('changes'), 'المؤشّرُ القديم صالح: لا جديدَ بعده');
        $this->assertFalse($after->json('resync'), 'ولا يُطلب من الجهاز إعادةُ البناء');
        $this->assertSame(
            $before->json('server_seq'),
            $this->withToken($token)->getJson('/api/v1/sync/pull?since=0&app=teacher')->json('server_seq'),
            'التيّارُ نفسُه بأرقامه',
        );
    }

    public function test_verify_catches_a_row_that_differs(): void
    {
        [$first] = $this->buildTwoInstitutes();
        DB::purge('sqlite');
        $this->artisan('institutes:split', ['--to' => $this->target])->assertSuccessful();

        $file = new PDO('sqlite:'.$this->filePath($first));
        $file->exec("UPDATE students SET first_name = 'مُعدَّل' WHERE id = (SELECT MIN(id) FROM students)");
        $file = null;

        $this->artisan('institutes:split', ['--to' => $this->target, '--verify' => true])
            ->expectsOutputToContain('students')
            ->assertFailed();
    }

    public function test_a_non_empty_target_needs_force(): void
    {
        $this->buildTwoInstitutes();
        DB::purge('sqlite');
        $this->artisan('institutes:split', ['--to' => $this->target])->assertSuccessful();

        $this->artisan('institutes:split', ['--to' => $this->target])->assertFailed();
        $this->artisan('institutes:split', ['--to' => $this->target, '--force' => true])->assertSuccessful();
    }

    public function test_a_source_off_the_baseline_is_refused(): void
    {
        DB::table('migrations')->insert(['migration' => '2099_01_01_000000_not_in_the_baseline', 'batch' => 9]);

        $this->artisan('institutes:split', ['--to' => $this->target])
            ->expectsOutputToContain('2099_01_01_000000_not_in_the_baseline')
            ->assertFailed();
    }

    public function test_the_per_institute_layout_refuses_to_split_again(): void
    {
        config(['database.layout' => InstituteDatabase::LAYOUT_PER_INSTITUTE]);

        $this->artisan('institutes:split', ['--to' => $this->target])->assertFailed();
    }

    /**
     * معهدان في القاعدة الواحدة: صفاتٌ عامّة، وأستاذٌ وطالبان في الأوّل، وطالبٌ في الثاني.
     *
     * @return array{0: Institute, 1: Institute, 2: User}
     */
    private function buildTwoInstitutes(): array
    {
        (new PersonalTraitSeeder)->run();

        $create = $this->app->make(CreateInstitute::class);
        $first = $create->handle(['name' => 'معهد النور', 'is_active' => true]);
        $second = $create->handle(['name' => 'معهد الفرقان', 'is_active' => true]);

        $teacher = Teacher::factory()->create(['institute_id' => $first->id]);
        Student::factory()->count(2)->create(['institute_id' => $first->id]);
        Student::factory()->create(['institute_id' => $second->id]);

        $user = User::query()->findOrFail($teacher->user_id);
        $user->forceFill(['password' => self::PASSWORD])->save();

        return [$first, $second, $user];
    }

    private function tokenFor(User $user): string
    {
        return (string) $this->postJson('/api/v1/auth/login', [
            'username' => $user->username,
            'password' => self::PASSWORD,
            'device_name' => 'هاتف الأستاذ',
        ])->assertOk()->json('token');
    }

    private function switchToTheSplit(): void
    {
        config([
            'database.layout' => InstituteDatabase::LAYOUT_PER_INSTITUTE,
            'database.connections.sqlite.database' => $this->target.DIRECTORY_SEPARATOR.'central.sqlite',
            'database.institutes_path' => $this->target.DIRECTORY_SEPARATOR.'institutes',
        ]);
        DB::purge('sqlite');
        $this->app->forgetInstance(InstituteDatabase::class);
    }

    private function filePath(Institute $institute): string
    {
        return $this->target.DIRECTORY_SEPARATOR.'institutes'.DIRECTORY_SEPARATOR.$institute->uuid.'.sqlite';
    }

    private function countIn(string $path, string $table, string $where = '1 = 1'): int
    {
        $pdo = new PDO('sqlite:'.$path);

        return (int) $pdo->query("SELECT COUNT(*) FROM \"{$table}\" WHERE {$where}")->fetchColumn();
    }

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
}
