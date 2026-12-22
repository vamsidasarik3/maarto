<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ImageCropService
{
    /**
     * Center-crop an uploaded image to fixed dimensions and encode as WebP.
     */
    public function storeCroppedWebp(
        UploadedFile $file,
        string $directory,
        int $targetWidth,
        int $targetHeight,
        bool $preserveAlpha = false,
        int $quality = 82
    ): string {
        $raw = @file_get_contents($file->getRealPath());
        $src = $raw !== false ? @imagecreatefromstring($raw) : false;

        if (! $src || ! function_exists('imagewebp')) {
            return $file->store($directory, 'public');
        }

        $sw = imagesx($src);
        $sh = imagesy($src);

        $dst = imagecreatetruecolor($targetWidth, $targetHeight);
        if ($preserveAlpha) {
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
            imagefilledrectangle($dst, 0, 0, $targetWidth, $targetHeight, $transparent);

            $scale = min(($targetWidth * 0.94) / $sw, ($targetHeight * 0.96) / $sh);
            $nw = max(1, (int) round($sw * $scale));
            $nh = max(1, (int) round($sh * $scale));
            $dx = (int) round(($targetWidth - $nw) / 2);
            $dy = $targetHeight - $nh;
            imagecopyresampled($dst, $src, $dx, $dy, 0, 0, $nw, $nh, $sw, $sh);
        } else {
            $scale = max($targetWidth / $sw, $targetHeight / $sh);
            $cw = (int) round($targetWidth / $scale);
            $ch = (int) round($targetHeight / $scale);
            $cx = (int) max(0, ($sw - $cw) / 2);
            $cy = (int) max(0, ($sh - $ch) / 3);
            imagecopyresampled($dst, $src, 0, 0, $cx, $cy, $targetWidth, $targetHeight, $cw, $ch);
        }

        ob_start();
        imagewebp($dst, null, $quality);
        $webpData = ob_get_clean();

        imagedestroy($src);
        imagedestroy($dst);

        if ($webpData === false || $webpData === '') {
            return $file->store($directory, 'public');
        }

        $path = trim($directory, '/') . '/' . Str::random(32) . '.webp';
        Storage::disk('public')->put($path, $webpData);

        return $path;
    }
}
