<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;

/**
 * Shrinks uploaded JPEG/PNG/WebP images in place (same path, same file name, same format):
 *  - downscales so the longest side is at most $maxSide pixels (never upscales)
 *  - JPEG and WebP: re-encoded at quality 82, the EXIF orientation of a JPEG is applied
 *  - PNG : lossless re-compression, transparency is preserved
 *
 * The original file is only replaced when the result is meaningfully smaller.
 * Any failure leaves the original file untouched, so an upload never breaks because of this.
 */
class ImageOptimizer
{
    public const PRODUCT_MAX_SIDE = 1200;
    public const PROFILE_MAX_SIDE = 600;

    private const JPEG_QUALITY = 82;
    private const MEMORY_LIMIT = 256 * 1024 * 1024;
    private const MIN_SAVING_RATIO = 0.9; // replace only if new size <= 90% of the original

    /**
     * @return array{optimized: bool, before: int, after: int, reason: string}
     */
    public function optimize(string $path, int $maxSide): array
    {
        $before = @filesize($path) ?: 0;
        $result = ['optimized' => false, 'before' => $before, 'after' => $before, 'reason' => ''];

        try {
            if (!extension_loaded('gd') || !is_file($path)) {
                return ['reason' => 'gd missing or file not found'] + $result;
            }

            $info = @getimagesize($path);
            if ($info === false) {
                return ['reason' => 'not an image'] + $result;
            }

            [$width, $height, $type] = $info;
            if (!in_array($type, [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
                return ['reason' => 'unsupported type (GIF etc. are kept as-is)'] + $result;
            }
            if (!$this->fitsInMemory($width, $height)) {
                return ['reason' => 'too many pixels, kept original'] + $result;
            }

            $image = match ($type) {
                IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
                IMAGETYPE_PNG => @imagecreatefrompng($path),
                IMAGETYPE_WEBP => @imagecreatefromwebp($path),
            };
            if (!$image) {
                return ['reason' => 'could not decode'] + $result;
            }

            // Downscale if needed
            $scale = min(1, $maxSide / max($width, $height));
            if ($scale < 1) {
                $newW = max(1, (int) round($width * $scale));
                $newH = max(1, (int) round($height * $scale));
                $resized = imagecreatetruecolor($newW, $newH);
                if ($type !== IMAGETYPE_JPEG) {
                    imagealphablending($resized, false);
                    imagesavealpha($resized, true);
                    imagefill($resized, 0, 0, imagecolorallocatealpha($resized, 0, 0, 0, 127));
                }
                imagecopyresampled($resized, $image, 0, 0, 0, 0, $newW, $newH, $width, $height);
                imagedestroy($image);
                $image = $resized;
            }

            // Only after downscaling: rotating needs a second copy of the image, and a full-size phone photo
            // does not fit in memory twice
            if ($type === IMAGETYPE_JPEG) {
                $image = $this->applyExifOrientation($image, $path);
                if ($image === null) {
                    return ['reason' => 'unknown EXIF orientation, kept original'] + $result;
                }
            }

            $tmp = $path . '.opt-tmp';
            if ($type === IMAGETYPE_JPEG) {
                imageinterlace($image, true);
                $ok = imagejpeg($image, $tmp, self::JPEG_QUALITY);
            } else {
                imagealphablending($image, false);
                imagesavealpha($image, true);
                $ok = $type === IMAGETYPE_WEBP ? imagewebp($image, $tmp, self::JPEG_QUALITY) : imagepng($image, $tmp, 9);
            }
            imagedestroy($image);

            clearstatcache(true, $tmp);
            $after = $ok ? (int) @filesize($tmp) : 0;

            if (!$ok || $after === 0 || $after > $before * self::MIN_SAVING_RATIO) {
                @unlink($tmp);
                return ['reason' => 'no meaningful saving, kept original'] + $result;
            }

            if (!@rename($tmp, $path)) {
                // Windows: rename over an existing file can fail, fall back to copy
                $copied = @copy($tmp, $path);
                @unlink($tmp);
                if (!$copied) {
                    return ['reason' => 'could not replace file'] + $result;
                }
            }

            return ['optimized' => true, 'before' => $before, 'after' => $after, 'reason' => 'ok'];
        } catch (\Throwable $e) {
            Log::warning('ImageOptimizer failed: ' . $e->getMessage(), ['path' => $path]);
            if (isset($tmp)) {
                @unlink($tmp);
            }
            return ['reason' => 'error: ' . $e->getMessage()] + $result;
        }
    }

    /**
     * Running out of memory cannot be caught: the upload would end in a blank error page. So check first, and give
     * PHP more memory for a large photo, up to a limit that a small server can handle.
     */
    private function fitsInMemory(int $width, int $height): bool
    {
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));
        $needed = memory_get_usage(true) + $width * $height * 5 + 24 * 1024 * 1024;

        return $limit <= 0 || $needed <= $limit
            || ($needed <= self::MEMORY_LIMIT && ini_set('memory_limit', (string) self::MEMORY_LIMIT) !== false);
    }

    /**
     * Rotates/flips the image according to its EXIF orientation, because the EXIF data is
     * dropped when re-encoding (otherwise phone photos could show up rotated).
     * Returns null when the orientation cannot be determined safely.
     *
     * @param \GdImage $image
     */
    private function applyExifOrientation($image, string $path)
    {
        if (!function_exists('exif_read_data')) {
            return $image; // no EXIF support: most uploads have no orientation tag anyway
        }

        $exif = @exif_read_data($path);
        $orientation = (int) ($exif['Orientation'] ?? 1);

        switch ($orientation) {
            case 1:
                return $image;
            case 2:
                imageflip($image, IMG_FLIP_HORIZONTAL);
                return $image;
            case 3:
                return imagerotate($image, 180, 0);
            case 4:
                imageflip($image, IMG_FLIP_VERTICAL);
                return $image;
            case 5:
                imageflip($image, IMG_FLIP_HORIZONTAL);
                return imagerotate($image, 90, 0);
            case 6:
                return imagerotate($image, -90, 0);
            case 7:
                imageflip($image, IMG_FLIP_HORIZONTAL);
                return imagerotate($image, -90, 0);
            case 8:
                return imagerotate($image, 90, 0);
            default:
                return null;
        }
    }
}
