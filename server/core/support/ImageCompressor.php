<?php
declare(strict_types=1);

namespace core\support;

/**
 * 服务端图片自动等比缩放与 EXIF 方向矫正工具（基于 GD）
 *
 * 支持 JPEG / PNG / WebP / BMP；自动跳过 GIF 与无 GD 环境。
 */
final class ImageCompressor
{
    private const SKIP_SIZE_BYTES = 200 * 1024;

    /**
     * @return array{compressed: bool, original_size: int, final_size: int, width: int, height: int}
     */
    public static function compressFile(string $filePath, int $maxEdge = 1600, int $quality = 82): array
    {
        $maxEdge = max(64, min(4096, $maxEdge));
        $quality = max(45, min(95, $quality));

        if (!is_file($filePath)) {
            return [
                'compressed'    => false,
                'original_size' => 0,
                'final_size'    => 0,
                'width'         => 0,
                'height'        => 0,
            ];
        }

        $origSize = (int) (@filesize($filePath) ?: 0);
        $info = @getimagesize($filePath);
        if (!is_array($info) || empty($info[0]) || empty($info[1]) || empty($info[2])) {
            return [
                'compressed'    => false,
                'original_size' => $origSize,
                'final_size'    => $origSize,
                'width'         => 0,
                'height'        => 0,
            ];
        }

        $width = (int) $info[0];
        $height = (int) $info[1];
        $type = (int) $info[2];

        $passthrough = [
            'compressed'    => false,
            'original_size' => $origSize,
            'final_size'    => $origSize,
            'width'         => $width,
            'height'        => $height,
        ];

        $supportedTypes = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_BMP];
        if (!extension_loaded('gd') || $type === IMAGETYPE_GIF || !in_array($type, $supportedTypes, true)) {
            return $passthrough;
        }

        $orientation = 1;
        if ($type === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $exif = @exif_read_data($filePath);
            if (is_array($exif) && isset($exif['Orientation'])) {
                $orientation = (int) $exif['Orientation'];
            }
        }
        $needRotate = in_array($orientation, [3, 6, 8], true);

        $effW = in_array($orientation, [6, 8], true) ? $height : $width;
        $effH = in_array($orientation, [6, 8], true) ? $width : $height;
        $longEdge = max($effW, $effH);
        $scale = $longEdge > $maxEdge ? ($maxEdge / $longEdge) : 1.0;

        if ($scale >= 1.0 && $origSize <= self::SKIP_SIZE_BYTES && !$needRotate) {
            return $passthrough;
        }

        $src = self::loadImage($filePath, $type);
        if (!$src) {
            return $passthrough;
        }

        if ($needRotate && function_exists('imagerotate')) {
            $angle = match ($orientation) {
                3 => 180,
                6 => -90,
                8 => 90,
                default => 0,
            };
            if ($angle !== 0) {
                $rotated = @imagerotate($src, $angle, 0);
                if ($rotated !== false) {
                    $src = $rotated;
                }
            }
        }

        $srcW = imagesx($src);
        $srcH = imagesy($src);
        $dstW = $scale < 1.0 ? max(1, (int) round($srcW * $scale)) : $srcW;
        $dstH = $scale < 1.0 ? max(1, (int) round($srcH * $scale)) : $srcH;

        if ($scale < 1.0) {
            $dst = imagecreatetruecolor($dstW, $dstH);
            if (!$dst) {
                return $passthrough;
            }
            if ($type === IMAGETYPE_PNG || $type === IMAGETYPE_WEBP) {
                imagealphablending($dst, false);
                imagesavealpha($dst, true);
                $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
                imagefilledrectangle($dst, 0, 0, $dstW, $dstH, $transparent);
            }
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);
        } else {
            $dst = $src;
            if ($type === IMAGETYPE_PNG || $type === IMAGETYPE_WEBP) {
                imagesavealpha($dst, true);
            }
        }

        $tmpFile = $filePath . '.tmp.' . bin2hex(random_bytes(4));
        $ok = self::saveImage($dst, $tmpFile, $type, $quality);

        if (!$ok || !is_file($tmpFile)) {
            @unlink($tmpFile);
            return $passthrough;
        }

        $finalSize = (int) (@filesize($tmpFile) ?: 0);
        if ($finalSize <= 0 || ($finalSize >= $origSize && $scale >= 1.0 && !$needRotate)) {
            @unlink($tmpFile);
            return $passthrough;
        }

        $replaced = @rename($tmpFile, $filePath);
        if (!$replaced) {
            $replaced = @copy($tmpFile, $filePath);
            @unlink($tmpFile);
        }
        if (!$replaced) {
            return $passthrough;
        }

        return [
            'compressed'    => true,
            'original_size' => $origSize,
            'final_size'    => $finalSize,
            'width'         => $dstW,
            'height'        => $dstH,
        ];
    }

    private static function loadImage(string $filePath, int $type): mixed
    {
        return match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($filePath),
            IMAGETYPE_PNG  => @imagecreatefrompng($filePath),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($filePath) : false,
            IMAGETYPE_BMP  => function_exists('imagecreatefrombmp') ? @imagecreatefrombmp($filePath) : false,
            default        => false,
        };
    }

    private static function saveImage(mixed $img, string $destPath, int $type, int $quality): bool
    {
        if ($type === IMAGETYPE_JPEG) {
            @imageinterlace($img, true);
            return (bool) @imagejpeg($img, $destPath, $quality);
        }

        if ($type === IMAGETYPE_PNG) {
            $pngLevel = $quality <= 55 ? 9 : ($quality <= 75 ? 7 : 6);
            imagesavealpha($img, true);
            return (bool) @imagepng($img, $destPath, $pngLevel);
        }

        if ($type === IMAGETYPE_WEBP && function_exists('imagewebp')) {
            return (bool) @imagewebp($img, $destPath, $quality);
        }

        if ($type === IMAGETYPE_BMP && function_exists('imagebmp')) {
            return (bool) @imagebmp($img, $destPath, true);
        }

        return false;
    }
}
