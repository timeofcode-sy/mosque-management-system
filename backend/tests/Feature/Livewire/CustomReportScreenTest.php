<?php

namespace Tests\Feature\Livewire;

use App\Enums\AttendanceStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\SessionStatus;
use App\Models\Attendance;
use App\Models\AttendanceSession;
use App\Models\CourseCircle;
use App\Models\Enrollment;
use App\Models\Student;
use App\Queries\ReportQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * 🔄 1.1.0 — صفحةُ التقرير المخصّص وطباعتُه في اللوحة.
 */
class CustomReportScreenTest extends TestCase
{
    use BuildsInstitute, RefreshDatabase;

    private CourseCircle $courseCircle;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildInstitute();

        $this->courseCircle = $this->makeCourseCircle('حلقة الفاروق');
        $this->student = Student::factory()->create(['institute_id' => $this->institute->id]);

        Enrollment::factory()->create([
            'course_circle_id' => $this->courseCircle->id,
            'student_id' => $this->student->id,
            'status' => EnrollmentStatus::Active,
            'enrolled_on' => '2026-08-01',
        ]);

        $session = AttendanceSession::factory()->create([
            'course_circle_id' => $this->courseCircle->id,
            'session_date' => Carbon::today()->toDateString(),
            'status' => SessionStatus::Completed,
        ]);

        Attendance::factory()->create([
            'attendance_session_id' => $session->id,
            'student_id' => $this->student->id,
            'status' => AttendanceStatus::Present,
        ]);
    }

    public function test_every_entity_and_type_renders_with_its_columns(): void
    {
        foreach (array_keys(ReportQuery::entities()) as $entity) {
            foreach (array_keys(ReportQuery::types()) as $type) {
                $component = Livewire::test('pages::reports.custom')
                    ->set('entity', $entity)
                    ->set('type', $type)
                    ->assertOk();

                foreach (ReportQuery::columns($type) as $column) {
                    $component->assertSee($column['label']);
                }
            }
        }
    }

    public function test_grouping_by_circle_titles_each_circle_and_the_print_carries_the_criteria(): void
    {
        Livewire::test('pages::reports.custom')
            ->set('group', 'circle')
            ->set('sort', 'asc')
            ->assertSee('حلقة الفاروق')
            ->assertSee($this->student->full_name)
            ->assertSee(route('reports.print.custom', ['entity' => 'students', 'type' => 'attendance', 'range' => 'week', 'sort' => 'asc', 'group' => 'circle']));

        $this->get(route('reports.print.custom', ['type' => 'attendance', 'group' => 'circle', 'circle' => $this->courseCircle->id]))
            ->assertOk()
            ->assertSee('تقرير الحضور')
            ->assertSee('حلقة الفاروق')
            ->assertSee($this->student->full_name);
    }

    public function test_the_reports_page_links_to_the_custom_report(): void
    {
        $this->get(route('reports.index'))->assertOk()->assertSee(route('reports.custom'));
    }
}
