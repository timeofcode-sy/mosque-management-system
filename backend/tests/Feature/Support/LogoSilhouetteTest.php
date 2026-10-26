<?php

namespace Tests\Feature\Support;

use App\Support\LogoSilhouette;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * الشعارُ الشفّاف يُرسم ليلاً ظِلّاً برونزيّاً بلا لوحةٍ بيضاء، والمصمتُ يبقى على لوحته.
 */
class LogoSilhouetteTest extends TestCase
{
    use BuildsInstitute, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->buildInstitute();
    }

    public function test_a_transparent_logo_is_drawn_as_a_silhouette_in_the_sidebar(): void
    {
        Storage::disk('public')->put('institutes/clear.png', $this->png(transparent: true));
        $this->institute->update(['logo_path' => 'institutes/clear.png']);

        $this->assertTrue(LogoSilhouette::fits('institutes/clear.png'));
        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('data-logo-silhouette', false)
            ->assertDontSee('dark:rounded-md dark:bg-white', false);
    }

    public function test_an_opaque_logo_keeps_its_white_plate(): void
    {
        Storage::disk('public')->put('institutes/solid.jpg', UploadedFile::fake()->image('solid.jpg')->getContent());
        Storage::disk('public')->put('institutes/solid.png', $this->png(transparent: false));
        $this->institute->update(['logo_path' => 'institutes/solid.jpg']);

        $this->assertFalse(LogoSilhouette::fits('institutes/solid.jpg'));
        $this->assertFalse(LogoSilhouette::fits('institutes/solid.png'));
        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('dark:rounded-md dark:bg-white', false)
            ->assertDontSee('data-logo-silhouette', false);
    }

    public function test_a_missing_file_is_not_a_silhouette(): void
    {
        $this->assertFalse(LogoSilhouette::fits('institutes/gone.png'));
        $this->assertFalse(LogoSilhouette::fits(null));
    }

    private function png(bool $transparent): string
    {
        $image = imagecreatetruecolor(40, 20);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, $transparent ? imagecolorallocatealpha($image, 0, 0, 0, 127) : imagecolorallocate($image, 255, 255, 255));
        imagefilledrectangle($image, 10, 5, 30, 15, imagecolorallocate($image, 125, 10, 10));

        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }
}
