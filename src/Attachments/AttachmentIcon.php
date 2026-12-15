<?php

namespace Chikara\Attachments;

/**
 * Tabler icon name for a non-image file.
 *
 * The names are the ones present in the Tabler webfont the package already imports:
 * file-type-pdf, file-type-xls, and file. Images have no icon.
 */
final class AttachmentIcon
{
    /**
     * Map a mime type to a Tabler name without the ti- prefix.
     *
     * @param  string  $mime  Mime of the file that was kept.
     * @return string|null Null for image/*. A Tabler name for every other mime.
     */
    public static function forMime(string $mime): ?string
    {
        if (str_starts_with($mime, 'image/')) {
            return null;
        }

        if ($mime === 'application/pdf') {
            return 'file-type-pdf';
        }

        if (in_array($mime, [
            'application/vnd.ms-excel',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ], true)) {
            return 'file-type-xls';
        }

        return 'file';
    }
}
