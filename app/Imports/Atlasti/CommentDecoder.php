<?php

namespace App\Imports\Atlasti;

/**
 * Decodes the text of a comment ("atext3" content entry). The entry is a container, not plain text: a 132-byte
 * header, the text as UTF-16LE, then formatting data. The text runs from the offset in the uint64 at byte 0x18 to
 * the offset in the uint64 at byte 0x20, and ends with U+2029 (paragraph separator).
 */
final class CommentDecoder
{
    private const MAGIC = '9940a8ac067011499db364b9ab812ff1';

    private const MAX_TEXT_BYTES = 1_048_576;

    /** Returns null if the entry is not recognised as a comment, so the caller can warn and carry on. */
    public function decode(string $bytes): ?string
    {
        if (strlen($bytes) < 0x84 || bin2hex(substr($bytes, 0, 16)) !== self::MAGIC) {
            return null;
        }
        $start = unpack('P', substr($bytes, 0x18, 8))[1];
        $end = unpack('P', substr($bytes, 0x20, 8))[1];

        if ($start < 0x84 || $end < $start || $end > strlen($bytes) || (($end - $start) % 2) !== 0 || $end - $start > self::MAX_TEXT_BYTES) {
            return null;
        }

        $utf16 = substr($bytes, $start, $end - $start);
        if (! mb_check_encoding($utf16, 'UTF-16LE')) {
            return null;
        }
        $text = mb_convert_encoding($utf16, 'UTF-8', 'UTF-16LE');

        if (str_ends_with($text, "\u{2029}")) {
            $text = substr($text, 0, -strlen("\u{2029}"));
        }

        return str_replace("\u{2029}", "\n", $text);
    }
}
