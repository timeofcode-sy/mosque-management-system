<?php

namespace Tests\Feature\Reports;

use App\Http\Controllers\StudentCardsPrintController;
use App\Models\Student;
use App\Support\CardPhoto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * بطاقاتُ الطلاب المطبوعة: النسخةُ المصغّرة للصورة، وتقسيمُ الطباعة إلى دفعات، وبقاءُ الصورة فوق نقش البطاقة.
 */
class StudentCardsPrintTest extends TestCase
{
    use BuildsInstitute, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildInstitute();
    }

    public function test_a_big_photo_is_printed_as_a_small_square_thumbnail(): void
    {
        if (! function_exists('imagecreatetruecolor') || ! function_exists('imagejpeg')) {
            $this->markTestSkipped('GD غير مفعّلة.');
        }

        Storage::fake('public');

        $image = imagecreatetruecolor(1200, 800);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 20, 90, 60));
        ob_start();
        imagejpeg($image, null, 95);
        $original = (string) ob_get_clean();
        Storage::disk('public')->put('students/big.jpg', $original);

        $student = Student::factory()->create(['institute_id' => $this->institute->id, 'photo_path' => 'students/big.jpg']);

        $thumb = CardPhoto::thumbPath('students/big.jpg');

        $this->get(route('student-cards.print', ['students' => (string) $student->id]))
            ->assertOk()
            ->assertSee($thumb, false)
            ->assertDontSee('students/big.jpg', false);

        Storage::disk('public')->assertExists($thumb);
        [$width, $height] = getimagesizefromstring(Storage::disk('public')->get($thumb));
        $this->assertSame([CardPhoto::SIZE, CardPhoto::SIZE], [$width, $height]);
        $this->assertLessThan(strlen($original), strlen(Storage::disk('public')->get($thumb)));
        $this->assertSame($original, Storage::disk('public')->get('students/big.jpg'), 'الأصلُ لا يُمسّ');
    }

    public function test_a_photo_that_cannot_be_read_falls_back_to_the_original(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('students/broken.jpg', 'not an image');

        $this->assertSame(Storage::url('students/broken.jpg'), CardPhoto::url('students/broken.jpg'));
        $this->assertSame(Storage::url('students/missing.jpg'), CardPhoto::url('students/missing.jpg'));
        $this->assertNull(CardPhoto::url(null));
    }

    public function test_forgetting_a_photo_removes_its_thumbnail(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put(CardPhoto::thumbPath('students/old.jpg'), 'x');

        CardPhoto::forget('students/old.jpg');

        Storage::disk('public')->assertMissing(CardPhoto::thumbPath('students/old.jpg'));
    }

    public function test_cards_are_printed_in_batches(): void
    {
        Student::factory()->count(StudentCardsPrintController::PER_BATCH + 5)
            ->create(['institute_id' => $this->institute->id]);

        $first = $this->get(route('student-cards.print'))->assertOk();
        $this->assertSame(StudentCardsPrintController::PER_BATCH, substr_count($first->getContent(), 'data-test="student-card"'));
        $first->assertSee('الدفعة 1 من 2', false)
            ->assertSee('data-test="cards-next-batch"', false)
            ->assertDontSee('data-test="cards-prev-batch"', false);

        $second = $this->get(route('student-cards.print', ['batch' => 2]))->assertOk();
        $this->assertSame(5, substr_count($second->getContent(), 'data-test="student-card"'));
        $second->assertSee('الدفعة 2 من 2', false)
            ->assertSee('data-test="cards-prev-batch"', false)
            ->assertDontSee('data-test="cards-next-batch"', false);

        // رقمٌ فوق الأخيرة يُقرَّب إلى الأخيرة لا صفحةً فارغة.
        $beyond = $this->get(route('student-cards.print', ['batch' => 99]))->assertOk();
        $this->assertSame(5, substr_count($beyond->getContent(), 'data-test="student-card"'));
    }

    public function test_a_small_selection_has_no_batch_navigation(): void
    {
        $student = Student::factory()->create(['institute_id' => $this->institute->id]);

        $this->get(route('student-cards.print', ['students' => (string) $student->id]))
            ->assertOk()
            ->assertDontSee('data-test="cards-next-batch"', false)
            ->assertDontSee('data-test="cards-prev-batch"', false);
    }
}
