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
        $thumb = $this->scale($source);

        if (! $thumb instanceof \GdImage) {
            return null;
        }

        $name = $basename.'.thumb.png';
        $written = imagepng($thumb, $directory.'/'.$name);
        imagedestroy($thumb);

        return $written ? $name : null;
    }

    /**
     * Build the PNG thumbnail bytes of one image.
     *
     * The source is read, scaled, and released before the bytes are returned. The result is the
     * preview, not the original file.
     *
     * @param  string  $source  Absolute path of the image.
     * @return string|null PNG bytes, or null when GD cannot read the image.
     */
    public function png(string $source): ?string
    {
        $thumb = $this->scale($source);

        if (! $thumb instanceof \GdImage) {
            return null;
        }

        ob_start();
        $written = imagepng($thumb);
        $bytes = ob_get_clean();
        imagedestroy($thumb);

        if ($written !== true || ! is_string($bytes) || $bytes === '') {
            return null;
        }

        return $bytes;
    }

    /**
     * Scale an image so its longest side is at most EDGE.
     *
     * The file bytes and the decoded source are released before the thumbnail is returned.
     *
     * @param  string  $source  Absolute path of the image.
     */
    private function scale(string $source): ?\GdImage
    {
        if (! function_exists('imagecreatefromstring') || ! function_exists('imagecreatetruecolor') || ! function_exists('imagepng')) {
            return null;
        }

        $bytes = file_get_contents($source);

        if ($bytes === false) {
            return null;
        }

        $image = @imagecreatefromstring($bytes);
        unset($bytes);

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
        imagedestroy($image);

        return $thumb;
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
