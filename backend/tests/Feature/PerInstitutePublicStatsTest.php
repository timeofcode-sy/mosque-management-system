<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Support\PublicStats;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\UsesInstituteFiles;
use Tests\TestCase;

/**
 * ✅ م.11 — أرقامُ الرئيسية في `per_institute`: الحلقاتُ والطلابُ والحضورُ في ملف كل معهد لا في المركزية، فتُعدّ ملفّاً ملفّاً
 * وتُجمع. كانت الرئيسيةُ تسقط بـ500 («no such table: course_circles») بعد نقل الإنتاج في 2026-11-30.
 */
class PerInstitutePublicStatsTest extends TestCase
{
    use UsesInstituteFiles;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpInstituteFiles();
        Cache::forget(PublicStats::CACHE_KEY);
    }

    protected function tearDown(): void
    {
        $this->tearDownInstituteFiles();

        parent::tearDown();
    }

    public function test_the_numbers_are_summed_across_institute_files(): void
    {
        $first = $this->createInstituteWithFile('معهد النور');
        $second = $this->createInstituteWithFile('معهد الفرقان');

        $this->instituteDatabases()->run($first, fn () => Student::factory()->count(3)->create(['institute_id' => $first->id]));
        $this->instituteDatabases()->run($second, fn () => Student::factory()->count(2)->create(['institute_id' => $second->id]));

        $stats = collect(PublicStats::get())->pluck('value', 'key');

        $this->assertSame(2, $stats['institutes']);
        $this->assertSame(5, $stats['students']);
        $this->assertNull($this->instituteDatabases()->current(), 'يعود الاتصالُ إلى المركزية');
    }

    public function test_the_home_page_renders_on_the_central_database(): void
    {
        $institute = $this->createInstituteWithFile('معهد النور');
        $this->instituteDatabases()->run($institute, fn () => Student::factory()->count(4)->create(['institute_id' => $institute->id]));

        $this->get('/')->assertOk();
    }
}
