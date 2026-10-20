<?php

namespace Tests\Feature\Support;

use App\Enums\MemorizationType;
use App\Enums\RecitationGrade;
use App\Support\PointsSettings;
use Tests\TestCase;

/**
 * نقاطُ القرآن للصفحة بنوع التسميع، والقيمةُ الواحدة القديمة تبقى للحفظ حتى يُعاد ضبطُها.
 */
class PointsSettingsTest extends TestCase
{
    public function test_each_type_earns_its_own_page_points(): void
    {
        $settings = PointsSettings::fromArray(['quran_hifz_per_page' => 12, 'quran_tilawah_per_page' => 3]);

        $this->assertEqualsWithDelta(12.0, $settings->quranPoints(15, RecitationGrade::Excellent, MemorizationType::Hifz), 0.01);
        $this->assertEqualsWithDelta(3.0, $settings->quranPoints(15, RecitationGrade::Excellent, MemorizationType::Tilawah), 0.01);
    }

    public function test_the_old_single_value_still_counts_for_hifz(): void
    {
        $settings = PointsSettings::fromArray(['quran_per_15_lines' => 8]);

        $this->assertEqualsWithDelta(8.0, $settings->quranHifzPerPage(), 0.01);
        $this->assertEqualsWithDelta(5.0, $settings->quranTilawahPerPage(), 0.01);
        $this->assertArrayNotHasKey('quran_per_15_lines', $settings->toArray());
    }

    public function test_a_review_sent_by_an_old_app_is_recorded_as_tilawah(): void
    {
        $this->assertSame(MemorizationType::Tilawah, MemorizationType::fromInput('murajaa'));
        $this->assertSame(MemorizationType::Hifz, MemorizationType::fromInput(null));
    }
}
