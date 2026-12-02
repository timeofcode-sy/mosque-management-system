<?php

namespace Tests\Feature\Support;

use App\Support\TrimmedLogo;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * شعارُ بطاقة الطالب بلا هوامشه: الرسمُ وحده، والأصلُ لا يُمسّ.
 */
class TrimmedLogoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    public function test_white_and_transparent_margins_are_cut_away(): void
    {
        foreach (['white' => false, 'clear' => true] as $name => $transparent) {
            Storage::disk('public')->put("institutes/$name.png", $this->logo($transparent));

            $url = TrimmedLogo::url("institutes/$name.png");

            $this->assertStringContainsString('institutes/trimmed/', $url);
            $trimmed = imagecreatefromstring(Storage::disk('public')->get('institutes/trimmed/'.sha1("institutes/$name.png").'.png'));
            $this->assertSame([40, 60], [imagesx($trimmed), imagesy($trimmed)], $name);
            $this->assertTrue(Storage::disk('public')->exists("institutes/$name.png"));
        }
    }

    public function test_a_logo_without_margins_or_file_falls_back_to_the_original(): void
    {
        $image = imagecreatetruecolor(50, 50);
        imagefill($image, 0, 0, imagecolorallocate($image, 120, 10, 10));
        ob_start();
        imagepng($image);
        Storage::disk('public')->put('institutes/full.png', (string) ob_get_clean());

        $this->assertSame(Storage::url('institutes/full.png'), TrimmedLogo::url('institutes/full.png'));
        $this->assertSame(Storage::url('institutes/gone.png'), TrimmedLogo::url('institutes/gone.png'));
        $this->assertNull(TrimmedLogo::url(null));
    }

    /** لوحةٌ 400×200 والرسمُ مستطيلٌ عنّابيّ 40×60 في وسطها. */
    private function logo(bool $transparent): string
    {
        $image = imagecreatetruecolor(400, 200);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 255, 255, 255, $transparent ? 127 : 0));
        imagefilledrectangle($image, 180, 70, 219, 129, imagecolorallocate($image, 125, 10, 10));

        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }
}
