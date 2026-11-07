<?php

namespace Tests\Feature;

use App\Enums\TeacherRole;
use App\Models\ChangeLog;
use App\Models\CourseCircleTeacher;
use App\Support\ChangeLogArchive;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsApiActor;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * سجلُّ التغييرات إلى أرشيفٍ يومي خارج القاعدة، ونسخُه القديمة تخرج منها — App\Support\ChangeLogArchive.
 */
class ChangeLogArchiveTest extends TestCase
{
    use BuildsApiActor, BuildsInstitute, RefreshDatabase;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = storage_path('framework/testing/change-log-'.Str::random(8));
        config(['nuzuln.change_log.archive_path' => $this->root, 'nuzuln.change_log.keep_days' => 30]);
        $this->travelTo(Carbon::parse('2026-12-01 09:00'));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);

        parent::tearDown();
    }

    private function entry(string $rowUuid, string $at, array $extra = []): ChangeLog
    {
        return ChangeLog::query()->create([
            'table_name' => 'attendances',
            'row_uuid' => $rowUuid,
            'operation' => 'update',
            'payload' => ['uuid' => $rowUuid, 'status' => 'present', 'at' => $at],
            'scope_key' => 'institute:test',
            'op_uuid' => (string) Str::uuid7(),
            'created_at' => Carbon::parse($at),
            ...$extra,
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function read(string $date): array
    {
        return collect(gzfile(ChangeLogArchive::make()->path($date)))
            ->map(fn (string $line) => json_decode($line, true))
            ->all();
    }

    public function test_every_past_day_is_archived_once_with_its_entries_as_they_were(): void
    {
        $row = (string) Str::uuid();
        $this->entry($row, '2026-11-29 18:30');
        $this->entry($row, '2026-11-29 19:00');
        $this->entry($row, '2026-11-30 18:30');
        $this->entry($row, '2026-12-01 08:00');

        $this->artisan('mousqe:archive-change-log', ['--no-compact' => true])->assertSuccessful();

        $archive = ChangeLogArchive::make();
        $this->assertCount(2, $this->read('2026-11-29'));
        $this->assertSame('present', $this->read('2026-11-29')[0]['payload']['status']);
        $this->assertCount(1, $this->read('2026-11-30'));
        $this->assertFalse($archive->has('2026-12-01'), 'اليومُ الجاري يُؤرشف غداً حين يكتمل.');

        $written = filemtime($archive->path('2026-11-29'));
        $this->entry($row, '2026-11-29 23:00');
        $this->artisan('mousqe:archive-change-log', ['--no-compact' => true])->assertSuccessful();
        $this->assertSame($written, filemtime($archive->path('2026-11-29')));
        $this->assertSame(4, ChangeLog::query()->count() - 1, 'بلا ضغطٍ لا يُحذف شيء.');
    }

    public function test_old_superseded_versions_leave_the_database_and_the_latest_state_stays(): void
    {
        $edited = (string) Str::uuid();
        $untouched = (string) Str::uuid();
        $first = $this->entry($edited, '2026-10-20 18:30');
        $second = $this->entry($edited, '2026-10-25 18:30');
        $recent = $this->entry($edited, '2026-11-25 18:30');
        $latest = $this->entry($edited, '2026-11-28 18:30');
        $only = $this->entry($untouched, '2026-10-20 19:00');

        $this->artisan('mousqe:archive-change-log')->assertSuccessful();

        // قبل ثلاثين يوماً ومحلولٌ بأحدث: يخرج. وما دونها، أو آخرُ حالٍ لصفّه، يبقى.
        $this->assertNull(ChangeLog::find($first->id));
        $this->assertNull(ChangeLog::find($second->id));
        $this->assertNotNull(ChangeLog::find($recent->id));
        $this->assertNotNull(ChangeLog::find($latest->id));
        $this->assertNotNull(ChangeLog::find($only->id));

        // والخارجُ من القاعدة محفوظٌ في أرشيف يومه.
        $this->assertSame([$first->id, $only->id], array_column($this->read('2026-10-20'), 'seq'));
    }

    public function test_nothing_leaves_the_database_before_its_day_is_archived(): void
    {
        $row = (string) Str::uuid();
        $old = $this->entry($row, '2026-10-01 18:30');
        $this->entry($row, '2026-11-28 18:30');

        $this->assertSame(0, ChangeLogArchive::make()->compact());
        $this->assertNotNull(ChangeLog::find($old->id));
    }

    public function test_a_device_operation_compacted_away_is_still_not_applied_twice(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->buildInstitute();
        $courseCircle = $this->makeCourseCircle();
        $teacher = $this->actingAsTeacher($this->institute);
        CourseCircleTeacher::create(['course_circle_id' => $courseCircle->id, 'teacher_id' => $teacher->id, 'role' => TeacherRole::Main]);

        $payload = fn (string $op) => [
            'device_uuid' => (string) Str::uuid7(),
            'operations' => [['op_uuid' => $op, 'type' => 'attendance.session.open', 'course_circle_uuid' => $courseCircle->uuid, 'session_date' => '2026-10-21']],
        ];
        $op = (string) Str::uuid7();

        $this->travelTo(Carbon::parse('2026-10-21 18:30'));
        $this->postJson('/api/v1/sync/push', $payload($op))->assertOk()->assertJson(['applied' => [$op]]);
        $pushed = ChangeLog::query()->where('op_uuid', $op)->sole();

        // نسخةٌ أحدث للصفّ نفسه بعد أيام، ثم الضغطُ بعد شهرين.
        $this->entry($pushed->row_uuid, '2026-10-23 18:30', ['table_name' => $pushed->table_name, 'scope_key' => $pushed->scope_key]);
        $this->travelTo(Carbon::parse('2026-12-30 09:00'));
        $this->artisan('mousqe:archive-change-log')->assertSuccessful();

        $this->assertFalse(ChangeLog::query()->where('op_uuid', $op)->exists());
        $this->assertTrue(DB::table('sync_applied_operations')->where('op_uuid', $op)->exists());

        $this->postJson('/api/v1/sync/push', $payload($op))->assertOk()->assertJson(['applied' => [], 'skipped' => [$op]]);
    }

    public function test_the_developer_downloads_a_day_and_others_cannot(): void
    {
        $this->entry((string) Str::uuid(), '2026-11-29 18:30');
        $this->artisan('mousqe:archive-change-log', ['--no-compact' => true])->assertSuccessful();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->buildInstitute();
        $this->get(route('system.change-log.archive', '2026-11-29'))->assertForbidden();

        $this->actingAsGlobalRole('developer');
        $this->actingAs(auth()->user());
        $this->get(route('system.change-log.archive', '2026-11-29'))->assertDownload('change-log-2026-11-29.jsonl.gz');
        $this->get(route('system.change-log.archive', '2026-11-28'))->assertNotFound();
        $this->get(route('system.change-log'))->assertOk()->assertSee('2026-11-29');
    }
}
