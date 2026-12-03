<?php

namespace Tests\Feature;

use App\Services\ImageOptimizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImageOptimizerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (! function_exists('imagecreatetruecolor')) {
            $this->markTestSkipped('Ekstensi GD tidak aktif.');
        }

        Storage::fake('local');
    }

    private function jpeg(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        ob_start();
        imagejpeg($image);

        return (string) ob_get_clean();
    }

    /** @return array{0: int, 1: int, 2: int} */
    private function dimensions(string $path): array
    {
        $size = getimagesizefromstring(Storage::disk('local')->get($path));

        return [$size[0], $size[1], $size[2]];
    }

    public function test_large_images_are_scaled_down_and_saved_as_jpeg(): void
    {
        $file = UploadedFile::fake()->createWithContent('besar.jpg', $this->jpeg(2000, 1000));

        $path = (new ImageOptimizer())->store($file, 'employee-photos', 'local', 720);

        Storage::disk('local')->assertExists($path);
        $this->assertStringStartsWith('employee-photos/', $path);
        $this->assertStringEndsWith('.jpg', $path);
        $this->assertSame([720, 360, IMAGETYPE_JPEG], $this->dimensions($path));
    }

    public function test_small_images_are_not_enlarged(): void
    {
        $file = UploadedFile::fake()->createWithContent('kecil.jpg', $this->jpeg(100, 50));

        $path = (new ImageOptimizer())->store($file, 'attendance-selfies/2026/11', 'local', 720);

        $this->assertSame([100, 50, IMAGETYPE_JPEG], $this->dimensions($path));
    }

    public function test_transparent_png_gets_a_white_background(): void
    {
        $png = imagecreatetruecolor(10, 10);
        imagealphablending($png, false);
        imagesavealpha($png, true);
        imagefill($png, 0, 0, imagecolorallocatealpha($png, 0, 0, 0, 127));
        ob_start();
        imagepng($png);
        $data = (string) ob_get_clean();

        $path = (new ImageOptimizer())->store(UploadedFile::fake()->createWithContent('logo.png', $data), 'employee-photos', 'local');

        $rgb = imagecolorat(imagecreatefromstring(Storage::disk('local')->get($path)), 5, 5);
        foreach ([($rgb >> 16) & 0xFF, ($rgb >> 8) & 0xFF, $rgb & 0xFF] as $channel) {
            $this->assertGreaterThan(245, $channel);
        }
    }

    public function test_content_that_is_not_an_image_falls_back_to_plain_storage(): void
    {
        $path = (new ImageOptimizer())->store(UploadedFile::fake()->createWithContent('catatan.jpg', 'bukan gambar'), 'employee-photos', 'local');

        Storage::disk('local')->assertExists($path);
        $this->assertSame('bukan gambar', Storage::disk('local')->get($path));
    }
}
