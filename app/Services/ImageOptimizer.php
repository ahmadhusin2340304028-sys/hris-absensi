<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Mengecilkan dan menyimpan ulang foto sebagai JPEG. Selain menghemat ruang, ini membuang metadata EXIF
 * (termasuk koordinat GPS) dan memastikan isi file benar-benar gambar. Jika GD tidak tersedia atau
 * gambar terlalu besar untuk diproses dengan aman, file asli disimpan apa adanya.
 */
class ImageOptimizer
{
    private const MAX_PIXELS = 40_000_000;

    public function store(UploadedFile $file, string $directory, string $disk, int $maxSide = 720, int $quality = 85): string
    {
        $encoded = $this->reencode($file->getRealPath(), $maxSide, $quality);

        if ($encoded === null) {
            return (string) $file->store($directory, $disk);
        }

        $path = trim($directory, '/').'/'.Str::random(40).'.jpg';
        Storage::disk($disk)->put($path, $encoded);

        return $path;
    }

    private function reencode(string|false $realPath, int $maxSide, int $quality): ?string
    {
        if ($realPath === false || ! function_exists('imagecreatefromstring')) {
            return null;
        }

        $data = @file_get_contents($realPath);
        $size = $data === false ? false : @getimagesizefromstring($data);

        if ($size === false || $size[0] * $size[1] > self::MAX_PIXELS) {
            return null;
        }

        $source = @imagecreatefromstring($data);

        if ($source === false) {
            return null;
        }

        $source = $this->applyOrientation($source, $data);
        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, $maxSide / max($width, $height));
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));

        $canvas = imagecreatetruecolor($newWidth, $newHeight);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255)); // latar putih untuk PNG transparan
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        ob_start();
        imagejpeg($canvas, null, $quality);
        $output = ob_get_clean();

        return $output === false || $output === '' ? null : $output;
    }

    private function applyOrientation(\GdImage $image, string $data): \GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($data));
        $angle = match ($exif['Orientation'] ?? 1) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        return $angle === 0 ? $image : (imagerotate($image, $angle, 0) ?: $image);
    }
}
