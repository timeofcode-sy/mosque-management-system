<?php

namespace Tests\Feature;

use App\Models\Badge;
use App\Models\ChangeLog;
use App\Models\Curriculum;
use App\Models\Institute;
use App\Models\PersonalTrait;
use App\Models\Teacher;
use App\Queries\InstituteAdminQuery;
use App\Support\DateRange;
use Illuminate\Support\Carbon;
use Tests\Concerns\UsesInstituteFiles;
use Tests\TestCase;

/**
 * ✅ م.11.2c — ما يعمل على المعاهد كلِّها في `per_institute`: الكتالوجُ العامّ، والأوامرُ المجدولة، ومقارنةُ المعاهد.
 */
class PerInstituteOperationsTest extends TestCase
{
    use UsesInstituteFiles;

    private Institute $first;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpInstituteFiles();
        $this->first = $this->createInstituteWithFile('معهد النور');
    }

    protected function tearDown(): void
    {
        $this->tearDownInstituteFiles();

        parent::tearDown();
    }

    public function test_the_first_file_is_seeded_with_the_shared_catalog_and_streams_it(): void
    {
        [$traits, $quran, $streamed] = $this->instituteDatabases()->run($this->first, fn (): array => [
            PersonalTrait::query()->whereNull('institute_id')->count(),
            Curriculum::query()->whereNull('institute_id')->where('slug', 'quran')->exists(),
            ChangeLog::query()->where('table_name', 'traits')->count(),
        ]);

        $this->assertGreaterThan(0, $traits);
        $this->assertTrue($quran);
        $this->assertSame($traits, $streamed, 'كلُّ صفةٍ عامّةٍ في تيّار المعهد، فتراها أجهزتُه');
    }

    public function test_a_new_file_inherits_the_catalog_as_edited_in_an_older_one(): void
    {
        $this->instituteDatabases()->run($this->first, fn () => PersonalTrait::query()->whereNull('institute_id')->orderBy('id')->firstOrFail()->update(['name' => 'صفةٌ عدّلها المشرفُ الأعلى']));

        $second = $this->createInstituteWithFile('معهد الفرقان');

        $names = $this->instituteDatabases()->run($second, fn (): array => PersonalTrait::query()->whereNull('institute_id')->pluck('name')->all());

        $this->assertContains('صفةٌ عدّلها المشرفُ الأعلى', $names);
    }

    public function test_sync_catalog_spreads_a_new_shared_trait_to_every_other_file(): void
    {
        $second = $this->createInstituteWithFile('معهد الفرقان');

        $this->instituteDatabases()->run($this->first, fn () => PersonalTrait::query()->forceCreate([
            'institute_id' => null, 'name' => 'صبور', 'slug' => 'patient', 'polarity' => 'positive', 'sort_order' => 99,
        ]));

        $this->artisan('institutes:sync-catalog', ['--from' => $this->first->uuid])->assertSuccessful();

        $trait = $this->instituteDatabases()->run($second, fn (): ?PersonalTrait => PersonalTrait::query()->where('slug', 'patient')->first());

        $this->assertNotNull($trait);
        $this->assertTrue(
            $this->instituteDatabases()->run($second, fn (): bool => ChangeLog::query()->where('row_uuid', $trait->uuid)->exists()),
            'الصفةُ الجديدة في تيّار المعهد الآخر',
        );

        // متماثل: الإعادةُ لا تغيّر شيئاً.
        $this->artisan('institutes:sync-catalog', ['--from' => $this->first->uuid])
            ->expectsOutputToContain('0 صفّاً')
            ->assertSuccessful();
    }

    public function test_the_scheduled_commands_run_in_every_file(): void
    {
        $second = $this->createInstituteWithFile('معهد الفرقان');
        config(['nuzuln.change_log.archive_path' => $this->instituteFilesDirectory.DIRECTORY_SEPARATOR.'archive']);

        $this->artisan('sync:audit')->assertSuccessful();
        $this->artisan('mousqe:award-badges')->assertSuccessful();
        $this->artisan('mousqe:archive-change-log', ['--no-compact' => true])->assertSuccessful();
        $this->artisan('mousqe:recalculate-stats')->assertFailed(); // لا دورةَ جارية في المعهدين بعد — كما في single

        foreach ([$this->first, $second] as $institute) {
            $this->assertGreaterThan(0, $this->instituteDatabases()->run($institute, fn (): int => Badge::query()->count()), "الشاراتُ الافتراضية في ملف {$institute->name}");
        }
    }

    public function test_commands_that_erase_or_target_one_course_insist_on_an_institute(): void
    {
        $this->artisan('mousqe:purge-activity', ['--force' => true])->assertFailed();
        $this->artisan('mousqe:recalculate-stats', ['--course' => 1])->assertFailed();
    }

    public function test_the_overview_counts_each_institute_in_its_own_file(): void
    {
        $second = $this->createInstituteWithFile('معهد الفرقان');

        $this->instituteDatabases()->run($this->first, fn () => Teacher::factory()->count(2)->create(['institute_id' => $this->first->id]));
        $this->instituteDatabases()->run($second, fn () => Teacher::factory()->create(['institute_id' => $second->id]));

        $overview = $this->app->make(InstituteAdminQuery::class)->overview(DateRange::make('custom', from: Carbon::today()->subWeek()->toDateString(), to: Carbon::today()->toDateString()));
        $teachers = collect($overview['rows'])->mapWithKeys(fn (array $row): array => [$row['institute']->name => $row['teachers']]);

        $this->assertSame(['معهد الفرقان' => 1, 'معهد النور' => 2], $teachers->sortKeys()->all());
        $this->assertSame(3, $overview['totals']['teachers']);
    }

    /**
     * ✅ 2026-11-30 — صفحةُ «المعاهد» كانت تعدّ من المركزية فتعرض أصفاراً لكل معهد، ولا دورةَ جارية.
     */
    public function test_the_institutes_list_counts_each_institute_in_its_own_file(): void
    {
        $second = $this->createInstituteWithFile('معهد الفرقان');

        $this->instituteDatabases()->run($this->first, fn () => Teacher::factory()->count(2)->create(['institute_id' => $this->first->id]));
        $this->instituteDatabases()->run($second, fn () => Teacher::factory()->create(['institute_id' => $second->id]));

        $rows = collect($this->app->make(InstituteAdminQuery::class)->list()->items())->keyBy('name');

        $this->assertSame(2, $rows['معهد النور']->teachers_count);
        $this->assertSame(1, $rows['معهد الفرقان']->teachers_count);
        $this->assertTrue($rows['معهد الفرقان']->relationLoaded('courses'));
        $this->assertNull($this->instituteDatabases()->current(), 'يعود الاتصالُ إلى المركزية');
    }
}
