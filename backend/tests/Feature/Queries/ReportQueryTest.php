<?php

namespace Tests\Feature\Queries;

use App\Actions\RecalculateCircleStats;
use App\Enums\AttendanceStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\NotePolarity;
use App\Enums\SessionStatus;
use App\Models\Attendance;
use App\Models\AttendanceSession;
use App\Models\CourseCircle;
use App\Models\Enrollment;
use App\Models\MemorizationLog;
use App\Models\Student;
use App\Queries\ReportQuery;
use App\Support\DateRange;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * 🔄 1.1.0 — التقريرُ المخصّص: كلُّ نوعٍ بأعمدته، والترتيبُ في الاتجاهين، والتجميعُ بالمعهد أو بالحلقة،
 * والصفوفُ كلّها لا رأسُها وذيلُها.
 */
class ReportQueryTest extends TestCase
{
    use BuildsInstitute, RefreshDatabase;

    private CourseCircle $first;

    private CourseCircle $second;

    private Student $diligent;

    private Student $idle;

    private Student $quiet;

    private string $today;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildInstitute();
        $this->today = Carbon::today()->toDateString();

        $this->first = $this->makeCourseCircle('حلقة الفاروق');
        $this->second = $this->makeCourseCircle('حلقة الصدّيق');

        $this->diligent = $this->enroll($this->first);
        $this->idle = $this->enroll($this->second);
        $this->quiet = $this->enroll($this->second);

        $this->record($this->first, $this->diligent, AttendanceStatus::Present, NotePolarity::Positive);
        $this->record($this->second, $this->idle, AttendanceStatus::Absent, NotePolarity::Negative);

        MemorizationLog::factory()->create([
            'student_id' => $this->diligent->id,
            'course_circle_id' => $this->first->id,
            'date' => $this->today,
            'grade' => 'excellent',
            'new_lines' => 30,
        ]);
    }

    public function test_the_attendance_report_lists_every_student_with_counts_and_rate(): void
    {
        $report = $this->report(['entity' => 'students', 'type' => 'attendance']);

        $this->assertSame(['present', 'late', 'excused', 'absent', 'rate'], array_column($report['columns'], 'key'));
        $this->assertSame('rate', $report['sort_key']);

        $rows = $report['groups'][0]['rows'];
        $this->assertCount(3, $rows, 'الصفوفُ كلّها، ومن لا سجلَّ له بأصفار.');
        $this->assertSame($this->diligent->full_name, $rows[0]['name']);
        $this->assertSame(1, $rows[0]['values']['present']);
        $this->assertEqualsWithDelta(100.0, $rows[0]['values']['rate'], 0.01);
        $this->assertSame('حلقة الفاروق', $rows[0]['circle']);
        $this->assertArrayNotHasKey('course_circle_id', $rows[0]);
    }

    public function test_ascending_puts_the_lowest_first(): void
    {
        $rows = $this->report(['entity' => 'students', 'type' => 'manners', 'sort' => 'asc'])['groups'][0]['rows'];

        $this->assertSame($this->idle->full_name, $rows[0]['name']);
        $this->assertSame(-1, $rows[0]['values']['net']);
        $this->assertSame($this->diligent->full_name, end($rows)['name']);
    }

    public function test_grouping_by_circle_gives_one_section_per_circle(): void
    {
        $groups = $this->report(['entity' => 'students', 'type' => 'recitation', 'group' => 'circle'])['groups'];

        // بترتيب الدوام ثم الاسم.
        $this->assertSame(['حلقة الصدّيق', 'حلقة الفاروق'], array_column($groups, 'title'));
        $this->assertCount(2, $groups[0]['rows']);
        $this->assertCount(1, $groups[1]['rows']);
        $this->assertSame(1, $groups[1]['rows'][0]['values']['records']);
        $this->assertSame(1, $groups[1]['rows'][0]['values']['excellent']);
        $this->assertEqualsWithDelta(30.0, $groups[1]['rows'][0]['values']['lines'], 0.01);
    }

    public function test_the_circle_report_rows_are_circles_and_ignore_grouping(): void
    {
        $report = $this->report(['entity' => 'circles', 'type' => 'points', 'group' => 'circle']);

        $this->assertSame('institute', $report['group']);
        $rows = $report['groups'][0]['rows'];
        $this->assertSame(['حلقة الفاروق', 'حلقة الصدّيق'], array_column($rows, 'name'));
        $this->assertGreaterThan(0, $rows[0]['values']['total']);
    }

    public function test_a_circle_filter_keeps_its_students_only(): void
    {
        $rows = $this->report(['entity' => 'students', 'type' => 'attendance', 'course_circle_id' => $this->second->id])['groups'][0]['rows'];

        $this->assertEqualsCanonicalizing([$this->idle->full_name, $this->quiet->full_name], array_column($rows, 'name'));
    }

    public function test_the_api_serves_the_report_and_the_stats_behind_reports_view(): void
    {
        $this->actingAs($this->admin, 'sanctum');

        $this->getJson('/api/v1/admin/reports?entity=students&type=attendance&group=circle&range=month')
            ->assertOk()
            ->assertJsonPath('data.group', 'circle')
            ->assertJsonPath('data.groups.0.title', 'حلقة الصدّيق')
            ->assertJsonPath('data.range', 'month');

        $this->getJson('/api/v1/admin/reports?range=custom&from='.$this->today.'&to='.$this->today.'&course_circle_uuid='.$this->first->uuid)
            ->assertOk()
            ->assertJsonCount(1, 'data.groups.0.rows');

        $this->getJson('/api/v1/admin/stats?entity=circles&metric=attendance&sort=asc')
            ->assertOk()
            ->assertJsonPath('data.rows.0.name', 'حلقة الصدّيق')
            ->assertJsonPath('data.unit', '%')
            ->assertJsonStructure(['data' => ['breakdown' => ['present', 'absent', 'late', 'excused'], 'trend']]);

        $this->getJson('/api/v1/admin/reports?range=custom')->assertUnprocessable();
    }

    /**
     * @param  array<string, mixed>  $criteria
     * @return array<string, mixed>
     */
    private function report(array $criteria): array
    {
        return app(ReportQuery::class)->run($this->course, DateRange::make(DateRange::WEEK, $this->course), $criteria);
    }

    private function enroll(CourseCircle $courseCircle): Student
    {
        $student = Student::factory()->create(['institute_id' => $this->institute->id]);

        Enrollment::factory()->create([
            'course_circle_id' => $courseCircle->id,
            'student_id' => $student->id,
            'status' => EnrollmentStatus::Active,
            'enrolled_on' => '2026-08-01',
        ]);

        return $student;
    }

    private function record(CourseCircle $courseCircle, Student $student, AttendanceStatus $status, NotePolarity $polarity): void
    {
        $session = AttendanceSession::factory()->create([
            'course_circle_id' => $courseCircle->id,
            'session_date' => $this->today,
            'status' => SessionStatus::Completed,
        ]);

        Attendance::factory()->create([
            'attendance_session_id' => $session->id,
            'student_id' => $student->id,
            'status' => $status,
            'note' => 'ملاحظة',
            'note_polarity' => $polarity,
        ]);

        app(RecalculateCircleStats::class)->handle($courseCircle->shift_id, $this->today);
    }
}
