<?php

namespace Tests\Feature;

use App\Models\Institute;
use App\Support\InstituteDatabase;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\Concerns\BuildsApiActor;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * ✅ م.11.1 — حسمُ المعهد العامل يحسم ملفَّه معه، في السطحين: ApiScope (التطبيقات) و PanelScope (اللوحة).
 */
class InstituteScopeDatabaseWiringTest extends TestCase
{
    use BuildsApiActor, BuildsInstitute, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->buildInstitute();
    }

    public function test_the_api_scope_switches_to_the_institute_database(): void
    {
        $databases = $this->spy(InstituteDatabase::class);
        $this->actingAsTeacher($this->institute);

        $this->getJson('/api/v1/teacher/circles')->assertOk();

        $databases->shouldHaveReceived('use')
            ->with(Mockery::on(fn (?Institute $institute): bool => $institute?->is($this->institute)))
            ->atLeast()->once();
    }

    public function test_the_panel_scope_switches_to_the_institute_database(): void
    {
        $databases = $this->spy(InstituteDatabase::class);
        $admin = $this->actingAsAdministrator($this->institute);

        $this->actingAs($admin)->get(route('dashboard'))->assertOk();

        $databases->shouldHaveReceived('use')
            ->with(Mockery::on(fn (?Institute $institute): bool => $institute?->is($this->institute)))
            ->atLeast()->once();
    }
}
