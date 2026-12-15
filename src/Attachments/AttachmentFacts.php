<?php

namespace Chikara\Attachments;

use Illuminate\Support\Number;
use Illuminate\Support\Str;

/**
 * Type label and human size shown on an attachment card.
 *
 * The draft entry keeps size in bytes. These strings are added to the board payload and the
 * ajax response, and are not written back into attachments.json.
 */
final class AttachmentFacts
{
    /**
     * Uppercase type taken from the file name, or from the mime when the name has no extension.
     *
     * The two spreadsheet mimes already mapped by AttachmentIcon stay XLS and XLSX. Every other
     * mime uses the subtype: image/jpeg becomes JPEG, application/pdf becomes PDF.
     *
     * @param  string  $name  File name, including the extension when it has one.
     * @param  string  $mime  Full mime string stored on the entry.
     */
    public static function type(string $name, string $mime): string
    {
        $extension = pathinfo($name, PATHINFO_EXTENSION);

        if (is_string($extension) && $extension !== '') {
            return Str::upper($extension);
        }

        return match ($mime) {
            'application/vnd.ms-excel' => 'XLS',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'XLSX',
            default => self::subtype($mime),
        };
    }

    /**
     * Human size from the byte count, using Number::fileSize(int|float $bytes, int $precision = 0, ?int $maxPrecision = null).
     *
     * Precision stays at the framework default of 0.
     *
     * @param  int|float  $bytes  Size stored on the entry.
     */
    public static function fileSize(int|float $bytes): string
    {
        return Number::fileSize($bytes);
    }

    /**
     * Uppercase mime subtype, or the whole mime when it has no slash.
     */
    private static function subtype(string $mime): string
    {
        $slash = strpos($mime, '/');

        if ($slash === false) {
            return Str::upper($mime);
        }

        return Str::upper(substr($mime, $slash + 1));
    }
}
