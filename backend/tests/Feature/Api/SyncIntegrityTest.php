<?php

namespace Tests\Feature\Api;

use App\Actions\ResolveAttendanceConflicts;
use App\Enums\AttendanceStatus;
use App\Exceptions\CrossInstituteWrite;
use App\Models\ChangeLog;
use App\Models\Course;
use App\Models\CourseCircle;
use App\Models\CourseCircleTeacher;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\Institute;
use App\Models\Student;
use App\Models\SyncConflict;
use App\Models\SyncDevice;
use App\Support\InstituteGuard;
use App\Support\SentryScrubber;
use App\Support\SyncSequence;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PDOException;
use RuntimeException;
use Tests\Concerns\BuildsApiActor;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * سلامةُ المزامنة قبل الانتقال إلى MySQL: ما كان يضيع بصمت صار يُرى أو يُعاد.
 */
class SyncIntegrityTest extends TestCase
{
    use BuildsApiActor, BuildsInstitute, RefreshDatabase;

    private CourseCircle $courseCircle;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildInstitute();
        $this->courseCircle = $this->makeCourseCircle();
        $this->student = Student::factory()->create(['institute_id' => $this->institute->id, 'national_id' => '01020304']);
        Enrollment::factory()->create(['course_circle_id' => $this->courseCircle->id, 'student_id' => $this->student->id]);

        $teacher = $this->actingAsTeacher($this->institute);
        CourseCircleTeacher::create(['course_circle_id' => $this->courseCircle->id, 'teacher_id' => $teacher->id, 'role' => 'main']);
    }

    /**
     * @param  array<int, array{student_uuid: string, status: string}>  $rows
     * @return array<string, mixed>
     */
    private function take(array $rows): array
    {
        return [
            'op_uuid' => (string) Str::uuid7(),
            'type' => 'attendance.take',
            'course_circle_uuid' => $this->courseCircle->uuid,
            'session_date' => '2026-09-01',
            'attendances' => $rows,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function open(): array
    {
        return [
            'op_uuid' => (string) Str::uuid7(),
            'type' => 'attendance.session.open',
            'course_circle_uuid' => $this->courseCircle->uuid,
            'session_date' => '2026-09-01',
        ];
    }

    private function failDatabaseWith(string $message): void
    {
        $this->mock(ResolveAttendanceConflicts::class)
            ->shouldReceive('handle')
            ->andThrow(new QueryException('sqlite', 'update attendances set note = ?', ['سرّ'], new PDOException($message)));
    }

    public function test_every_scope_counts_on_its_own_and_the_cursor_is_that_count(): void
    {
        $other = 'institute:'.Str::uuid7();

        $first = SyncSequence::next($other);
        $second = SyncSequence::next($other);

        $this->assertSame([1, 2], [$first, $second]);

        $body = $this->getJson('/api/v1/sync/pull?app=teacher')->assertOk()->json();

        $this->assertSame(
            ChangeLog::query()->where('scope_key', 'institute:'.$this->institute->uuid)->max('scope_seq'),
            $body['server_seq'],
        );
        $this->assertSame(collect($body['changes'])->pluck('server_seq')->sort()->values()->all(), collect($body['changes'])->pluck('server_seq')->all());
    }

    public function test_a_rolled_back_write_gives_its_number_back(): void
    {
        $scope = 'institute:'.$this->institute->uuid;
        $before = SyncSequence::current($scope);

        try {
            DB::transaction(function () use ($scope): void {
                SyncSequence::next($scope);

                throw new RuntimeException('تراجع');
            });
        } catch (RuntimeException) {
        }

        $this->assertSame($before, SyncSequence::current($scope));
    }

    public function test_a_cursor_ahead_of_the_server_asks_the_device_to_rebuild(): void
    {
        $this->getJson('/api/v1/sync/pull?app=teacher&since=99999999')
            ->assertOk()
            ->assertJsonPath('resync', true)
            ->assertJsonPath('sync_epoch', 1);

        $this->getJson('/api/v1/sync/pull?app=teacher')->assertOk()->assertJsonPath('resync', false);
    }

    public function test_a_passing_lock_is_deferred_and_stops_the_batch_in_order(): void
    {
        $this->failDatabaseWith('database is locked');

        $open = $this->open();
        $take = $this->take([['student_uuid' => $this->student->uuid, 'status' => AttendanceStatus::Present->value]]);
        $after = $this->open();

        $response = $this->postJson('/api/v1/sync/push', ['operations' => [$open, $take, $after]])->assertOk();

        $this->assertSame([$open['op_uuid']], $response->json('applied'));
        $this->assertSame([$take['op_uuid'], $after['op_uuid']], $response->json('deferred'));
        $this->assertSame([], $response->json('conflicts'));
        $this->assertDatabaseHas('sync_failures', ['op_uuid' => $take['op_uuid'], 'transient' => true]);
    }

    public function test_an_unexpected_error_is_recorded_and_never_shows_sql_to_the_user(): void
    {
        $this->failDatabaseWith('no such column: note');

        $open = $this->open();
        $take = $this->take([['student_uuid' => $this->student->uuid, 'status' => AttendanceStatus::Present->value]]);

        $response = $this->postJson('/api/v1/sync/push', ['operations' => [$open, $take]])->assertOk();

        $this->assertSame($take['op_uuid'], $response->json('conflicts.0.op_uuid'));
        $this->assertStringNotContainsString('update attendances', $response->json('conflicts.0.message'));
        $this->assertStringNotContainsString('no such column', $response->json('conflicts.0.message'));
        $this->assertDatabaseHas('sync_failures', ['op_uuid' => $take['op_uuid'], 'transient' => false]);
    }

    public function test_attendance_for_an_unknown_student_is_refused_not_dropped(): void
    {
        $open = $this->open();
        $take = $this->take([
            ['student_uuid' => $this->student->uuid, 'status' => AttendanceStatus::Present->value],
            ['student_uuid' => (string) Str::uuid7(), 'status' => AttendanceStatus::Present->value],
        ]);

        $response = $this->postJson('/api/v1/sync/push', ['operations' => [$open, $take]])->assertOk();

        $this->assertSame([$open['op_uuid']], $response->json('applied'));
        $this->assertSame($take['op_uuid'], $response->json('conflicts.0.op_uuid'));
    }

    public function test_a_deleted_student_does_not_hold_back_the_attendance_of_the_circle(): void
    {
        $gone = Student::factory()->create(['institute_id' => $this->institute->id]);
        $gone->delete();

        $open = $this->open();
        $take = $this->take([
            ['student_uuid' => $this->student->uuid, 'status' => AttendanceStatus::Present->value],
            ['student_uuid' => $gone->uuid, 'status' => AttendanceStatus::Present->value],
        ]);

        $response = $this->postJson('/api/v1/sync/push', ['operations' => [$open, $take]])->assertOk();

        $this->assertSame([$open['op_uuid'], $take['op_uuid']], $response->json('applied'));
        $this->assertDatabaseMissing('attendances', ['student_id' => $gone->id]);
    }

    public function test_the_national_id_reaches_managers_and_not_teachers(): void
    {
        Guardian::factory()->create(['institute_id' => $this->institute->id, 'national_id' => '998877']);

        $payloads = fn () => collect($this->getJson('/api/v1/sync/pull?app=teacher')->assertOk()->json('changes'))
            ->whereIn('table_name', ['students', 'guardians'])
            ->pluck('payload');

        $this->assertNotEmpty($payloads());
        $payloads()->each(fn (array $payload) => $this->assertArrayNotHasKey('national_id', $payload));

        $this->actingAsAdministrator($this->institute);

        $this->assertTrue($payloads()->contains(fn (array $payload) => ($payload['national_id'] ?? null) === '01020304'));
    }

    public function test_a_quiet_pull_writes_nothing(): void
    {
        $device = (string) Str::uuid7();
        $url = "/api/v1/sync/pull?app=teacher&device_uuid={$device}&since=";

        $seq = $this->getJson($url.'0')->assertOk()->json('server_seq');
        $stamped = SyncDevice::query()->where('device_uuid', $device)->value('last_pulled_at');

        $this->travel(2)->minutes();
        $this->getJson($url.$seq)->assertOk();

        $this->assertEquals($stamped, SyncDevice::query()->where('device_uuid', $device)->value('last_pulled_at'));

        $this->travel(11)->minutes();
        $this->getJson($url.$seq)->assertOk();

        $this->assertNotEquals($stamped, SyncDevice::query()->where('device_uuid', $device)->value('last_pulled_at'));
    }

    public function test_the_queue_of_a_device_is_visible_on_the_server(): void
    {
        $device = (string) Str::uuid7();
        $this->getJson("/api/v1/sync/pull?app=teacher&device_uuid={$device}")->assertOk();

        $this->postJson('/api/v1/sync/push', [
            'device_uuid' => $device,
            'operations' => [$this->open()],
            'queue' => ['pending' => 3, 'failed' => 1],
        ])->assertOk();

        $this->assertDatabaseHas('sync_devices', ['device_uuid' => $device, 'pending_ops' => 3, 'failed_ops' => 1]);
    }

    public function test_the_guard_refuses_a_write_into_another_institute(): void
    {
        $foreign = Student::factory()->create(['institute_id' => Institute::factory()->create()->id]);

        $this->expectException(CrossInstituteWrite::class);

        InstituteGuard::within($this->institute->id, fn () => $foreign->update(['notes' => 'عبور']));
    }

    public function test_the_guard_reaches_rows_that_know_their_institute_through_a_parent(): void
    {
        $other = Institute::factory()->create();
        $course = Course::factory()->create(['institute_id' => $other->id]);

        $this->expectException(CrossInstituteWrite::class);

        InstituteGuard::within($this->institute->id, fn () => $course->update(['name' => 'عبور']));
    }

    public function test_an_older_offline_form_does_not_erase_a_newer_edit(): void
    {
        $this->actingAsAdministrator($this->institute);
        $this->travel(1)->days();
        $this->student->update(['notes' => 'تعديل اللوحة']);

        $response = $this->postJson('/api/v1/sync/push', [
            'device_uuid' => (string) Str::uuid7(),
            'operations' => [[
                'op_uuid' => (string) Str::uuid7(),
                'type' => 'student.save',
                'uuid' => $this->student->uuid,
                'recorded_at' => now()->subHours(2)->toIso8601String(),
                'student' => ['first_name' => $this->student->first_name, 'notes' => 'نسخة قديمة'],
            ]],
        ])->assertOk();

        $this->assertCount(1, $response->json('applied'));
        $this->assertSame('تعديل اللوحة', $this->student->refresh()->notes);
        $this->assertSame(1, SyncConflict::query()->where('table_name', 'students')->count());
    }

    public function test_a_device_clock_running_behind_is_corrected_before_it_is_compared(): void
    {
        $this->actingAsAdministrator($this->institute);
        $this->travel(1)->days();
        $this->student->update(['notes' => 'تعديل اللوحة']);
        $this->travel(30)->minutes();

        // ساعةُ الجهاز متأخّرةٌ ساعةً: حرّر بعد تعديل اللوحة، وزمنُه يبدو قبله.
        $this->postJson('/api/v1/sync/push', [
            'device_uuid' => (string) Str::uuid7(),
            'sent_at' => now()->subHour()->toIso8601String(),
            'operations' => [[
                'op_uuid' => (string) Str::uuid7(),
                'type' => 'student.save',
                'uuid' => $this->student->uuid,
                'recorded_at' => now()->subHour()->subMinutes(10)->toIso8601String(),
                'student' => ['first_name' => $this->student->first_name, 'notes' => 'تعديل الجهاز'],
            ]],
        ])->assertOk();

        $this->assertSame('تعديل الجهاز', $this->student->refresh()->notes);
    }

    public function test_compaction_keeps_the_copy_of_a_shared_row_in_every_institute(): void
    {
        $row = (string) Str::uuid7();
        $write = fn (string $scope, $at) => ChangeLog::create([
            'table_name' => 'curricula', 'row_uuid' => $row, 'operation' => 'create', 'payload' => ['uuid' => $row],
            'scope_key' => $scope, 'scope_seq' => SyncSequence::next($scope),
            'op_uuid' => (string) Str::uuid7(), 'created_at' => $at,
        ]);

        $first = $write('institute:a', now()->subDays(90));
        $write('institute:b', now()->subDays(90));

        $this->artisan('mousqe:archive-change-log')->assertSuccessful();

        $this->assertTrue(ChangeLog::query()->whereKey($first->id)->exists());
    }

    public function test_the_audit_numbers_what_the_previous_release_wrote(): void
    {
        $row = ChangeLog::query()->latest('id')->first();
        $scope = $row->scope_key;
        $row->forceFill(['scope_seq' => null])->save();
        DB::table('sync_sequences')->where('scope_key', $scope)->decrement('last_seq');

        $this->artisan('sync:audit')->assertSuccessful();

        $this->assertNotNull($row->refresh()->scope_seq);
    }

    public function test_the_audit_fails_when_a_counter_disagrees_with_the_log(): void
    {
        DB::table('sync_sequences')->where('scope_key', 'institute:'.$this->institute->uuid)->increment('last_seq', 5);

        $this->artisan('sync:audit')->assertFailed();
    }

    public function test_a_pull_page_is_compressed_for_a_client_that_accepts_it(): void
    {
        $response = $this->withHeader('Accept-Encoding', 'gzip')->getJson('/api/v1/sync/pull?app=teacher')->assertOk();

        $this->assertSame('gzip', $response->headers->get('Content-Encoding'));
        $this->assertArrayHasKey('changes', json_decode(gzdecode($response->getContent()), true));
    }

    public function test_a_shift_reads_the_same_time_on_every_engine(): void
    {
        $this->shift->setRawAttributes(['starts_at' => '18:45:00', 'ends_at' => '20:00'], true);

        $this->assertSame('18:45', $this->shift->starts_at);
        $this->assertSame('20:00', $this->shift->toArray()['ends_at']);
    }

    public function test_sql_values_never_leave_for_the_crash_reports(): void
    {
        $this->assertSame(
            'SQLSTATE[23000]: Integrity constraint violation',
            SentryScrubber::clean('SQLSTATE[23000]: Integrity constraint violation (Connection: mysql, SQL: insert into students values (أحمد))'),
        );
    }
}
