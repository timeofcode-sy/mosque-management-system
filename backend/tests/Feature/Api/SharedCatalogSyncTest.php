<?php

namespace Tests\Feature\Api;

use App\Enums\CurriculumType;
use App\Models\ChangeLog;
use App\Models\Curriculum;
use App\Models\CurriculumItem;
use App\Models\Institute;
use App\Models\PersonalTrait;
use App\Support\SyncRecorder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsApiActor;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * الصفاتُ العامّة والمناهجُ العامّة لا معهدَ لها، فكان المسجّلُ يتخطّاها ولا تصل جهازاً — فخلت استمارةُ الطالب
 * في تطبيق الإدارة من الصفات والمحفوظات. صارت تُكتب في نطاق كل معهد (SharedAcrossInstitutes).
 */
class SharedCatalogSyncTest extends TestCase
{
    use BuildsApiActor, BuildsInstitute, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->buildInstitute();
    }

    public function test_a_shared_trait_and_curriculum_reach_every_institute_and_an_own_one_stays_home(): void
    {
        $other = Institute::factory()->create();

        $trait = PersonalTrait::factory()->create(['institute_id' => null, 'name' => 'هادئ']);
        $quran = Curriculum::factory()->create(['institute_id' => null, 'type' => CurriculumType::Quran]);
        $juz = CurriculumItem::factory()->create(['curriculum_id' => $quran->id, 'meta' => ['juz' => 1]]);
        $own = PersonalTrait::factory()->create(['institute_id' => $this->institute->id]);

        $mine = $this->pulledUuids();

        $this->assertContains($trait->uuid, $mine);
        $this->assertContains($quran->uuid, $mine);
        $this->assertContains($juz->uuid, $mine);
        $this->assertContains($own->uuid, $mine);

        $this->assertSame(1, ChangeLog::where('scope_key', 'institute:'.$other->uuid)->where('row_uuid', $trait->uuid)->count());
        $this->assertSame(0, ChangeLog::where('scope_key', 'institute:'.$other->uuid)->where('row_uuid', $own->uuid)->count());

        $trait->update(['name' => 'رزين']);

        $this->assertSame(2, ChangeLog::where('row_uuid', $trait->uuid)->where('operation', 'update')->count());
    }

    public function test_a_new_institute_receives_the_shared_catalog_that_came_before_it(): void
    {
        $trait = PersonalTrait::factory()->create(['institute_id' => null]);
        $quran = Curriculum::factory()->create(['institute_id' => null, 'type' => CurriculumType::Quran]);
        $juz = CurriculumItem::factory()->create(['curriculum_id' => $quran->id]);
        $foreign = PersonalTrait::factory()->create(['institute_id' => $this->institute->id]);

        $later = Institute::factory()->create();

        $rows = ChangeLog::where('scope_key', 'institute:'.$later->uuid)->where('table_name', '!=', 'institutes')->orderBy('id')->pluck('row_uuid')->all();

        $this->assertSame([$trait->uuid, $quran->uuid, $juz->uuid], $rows);
        $this->assertNotContains($foreign->uuid, $rows);
    }

    public function test_the_backfill_seeds_the_shared_catalog_once(): void
    {
        $trait = app(SyncRecorder::class)->without(fn () => PersonalTrait::factory()->create(['institute_id' => null]));

        $this->artisan('sync:backfill-change-log')->assertSuccessful();
        $this->artisan('sync:backfill-change-log')->assertSuccessful();

        $this->assertSame(1, ChangeLog::where('scope_key', 'institute:'.$this->institute->uuid)->where('row_uuid', $trait->uuid)->count());
    }

    /**
     * @return list<string>
     */
    private function pulledUuids(): array
    {
        $this->actingAsAdministrator($this->institute, 'admin');

        return collect($this->getJson('/api/v1/sync/pull?since=0&app=admin_desktop')->assertOk()->json('changes'))->pluck('row_uuid')->all();
    }
}
