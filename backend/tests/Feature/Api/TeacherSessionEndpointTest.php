<?php

namespace Tests\Feature\Api;

use App\Enums\TeacherRole;
use App\Models\AttendanceSession;
use App\Models\CourseCircleTeacher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsApiActor;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * `GET teacher/sessions/{date}` — جلسةُ يومٍ لحلقةٍ من حلقات الأستاذ وحدها (🔄 1.3.0: كانت بلا اختبار).
 */
class TeacherSessionEndpointTest extends TestCase
{
    use BuildsApiActor, BuildsInstitute, RefreshDatabase;

    public function test_a_teacher_reads_the_session_of_his_circle_and_not_of_another(): void
    {
        $this->buildInstitute();
        $mine = $this->makeCourseCircle();
        $theirs = $this->makeCourseCircle();
        $teacher = $this->actingAsTeacher($this->institute);
        CourseCircleTeacher::create(['course_circle_id' => $mine->id, 'teacher_id' => $teacher->id, 'role' => TeacherRole::Main]);

        foreach ([$mine, $theirs] as $courseCircle) {
            AttendanceSession::factory()->create(['course_circle_id' => $courseCircle->id, 'session_date' => '2026-11-09']);
        }

        $this->getJson("/api/v1/teacher/sessions/2026-11-09?course_circle_uuid={$mine->uuid}")
            ->assertOk()
            ->assertJsonPath('data.course_circle_uuid', $mine->uuid);

        $this->getJson("/api/v1/teacher/sessions/2026-11-10?course_circle_uuid={$mine->uuid}")
            ->assertOk()
            ->assertJsonPath('data', null);

        $this->getJson("/api/v1/teacher/sessions/2026-11-09?course_circle_uuid={$theirs->uuid}")->assertNotFound();
    }
}
