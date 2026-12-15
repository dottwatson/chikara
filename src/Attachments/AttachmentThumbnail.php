<?php

namespace Chikara\Attachments;

/**
 * Small PNG preview written beside a draft image.
 *
 * The longest side is 160 pixels. That size is not part of the contract. GD is the library
 * already available to PHP; when it is missing the upload still succeeds and the preview is null.
 */
final class AttachmentThumbnail
{
    public const int EDGE = 160;

    /**
     * Write a PNG thumbnail next to the temporary file.
     *
     * @param  string  $source  Absolute path of the image that was kept.
     * @param  string  $directory  Draft directory that already exists.
     * @param  string  $basename  Temporary file name, without a directory.
     * @return string|null Thumbnail file name, or null when GD cannot read the image.
     */
    public function write(string $source, string $directory, string $basename): ?string
    {
        if (! function_exists('imagecreatefromstring') || ! function_exists('imagecreatetruecolor') || ! function_exists('imagepng')) {
            return null;
        }

        $bytes = file_get_contents($source);

        if ($bytes === false) {
            return null;
        }

        $image = @imagecreatefromstring($bytes);

        if ($image === false) {
            return null;
        }

        $width = imagesx($image);
        $height = imagesy($image);

        if ($width < 1 || $height < 1) {
            imagedestroy($image);

            return null;
        }

        $scale = min(self::EDGE / $width, self::EDGE / $height, 1);
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));
        $thumb = imagecreatetruecolor($targetWidth, $targetHeight);

        if ($thumb === false) {
            imagedestroy($image);

            return null;
        }

        imagealphablending($thumb, false);
        imagesavealpha($thumb, true);
        $transparent = imagecolorallocatealpha($thumb, 0, 0, 0, 127);

        if ($transparent !== false) {
            imagefill($thumb, 0, 0, $transparent);
        }

        imagecopyresampled($thumb, $image, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

        $name = $basename.'.thumb.png';
        $written = imagepng($thumb, $directory.'/'.$name);
        imagedestroy($image);
        imagedestroy($thumb);

        return $written ? $name : null;
    }

    /**
     * Build a data URL from raw bytes.
     *
     * @param  string  $mime  Mime placed in the data URL.
     * @param  string  $bytes  File contents.
     */
    public static function dataUrl(string $mime, string $bytes): string
    {
        return 'data:'.$mime.';base64,'.base64_encode($bytes);
    }
}
