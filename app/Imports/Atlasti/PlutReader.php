<?php

namespace App\Imports\Atlasti;

use App\Imports\Exceptions\UnsupportedSourceException;

/**
 * Reads the text of every page from an Atlas.ti "PLUT" attachment (layout: spec Appendix A). Character rectangles
 * are skipped. Every length and offset is checked against the bytes available, so a damaged or hostile file fails
 * with a message and never reads outside the string.
 */
final class PlutReader
{
    private const FILE_HEADER = 12;

    private const BLOCK_HEADER = 38;

    private const LAST = 0xFFFFFFFF;

    private const MAX_PAGES = 100_000;

    public function read(string $bytes): PlutPages
    {
        $len = strlen($bytes);
        if ($len < self::FILE_HEADER || substr($bytes, 0, 4) !== 'PLUT') {
            throw UnsupportedSourceException::damaged('Atlas.ti', 'a text file (PLUT) has no valid header.');
        }
        $h = unpack('vheader/vversion/Vunits', substr($bytes, 4, 8));
        if ($h['header'] !== 12 || $h['version'] !== 3 || $h['units'] !== 1000) {
            throw UnsupportedSourceException::unsupportedVersion('Atlas.ti text file (PLUT)', "{$h['header']}/{$h['version']}/{$h['units']}", ['12/3/1000']);
        }

        $pages = [];
        $warnings = [];
        $pos = self::FILE_HEADER;
        $previous = 0;
        $rectMismatch = 0;

        while ($pos < $len) {
            if ($pos + self::BLOCK_HEADER > $len) {
                throw UnsupportedSourceException::damaged('Atlas.ti', "a text file (PLUT) is cut off at byte {$pos}.");
            }
            $b = unpack('Vblen/vhlen/vpage', substr($bytes, $pos, 8));
            $t = unpack('Vn/Va/Vtlen', substr($bytes, $pos + 26, 12));
            $page = $b['page'];

            if ($b['hlen'] !== self::BLOCK_HEADER) {
                throw UnsupportedSourceException::damaged('Atlas.ti', "a PLUT block has header length {$b['hlen']}, expected ".self::BLOCK_HEADER.'.');
            }
            if ($page < 1 || $page <= $previous) {
                throw UnsupportedSourceException::damaged('Atlas.ti', "PLUT page numbers are not increasing (page {$page} after {$previous}).");
            }
            if (count($pages) >= self::MAX_PAGES) {
                throw UnsupportedSourceException::damaged('Atlas.ti', 'a PLUT file has too many pages.');
            }

            $last = $b['blen'] === self::LAST;
            $textStart = $pos + self::BLOCK_HEADER + ($t['n'] + $t['a']) * 16;
            $textEnd = $textStart + $t['tlen'];
            $blockEnd = $last ? $textEnd : $pos + $b['blen'];

            if ($textEnd > $len || (! $last && ($b['blen'] < self::BLOCK_HEADER || $blockEnd > $len || $textEnd > $blockEnd))) {
                throw UnsupportedSourceException::damaged('Atlas.ti', "PLUT page {$page} runs past the end of the data.");
            }

            $text = substr($bytes, $textStart, $t['tlen']);
            if (! mb_check_encoding($text, 'UTF-8')) {
                throw UnsupportedSourceException::damaged('Atlas.ti', "PLUT page {$page} is not valid UTF-8.");
            }
            if ($t['n'] !== mb_strlen($text, 'UTF-8')) {
                $rectMismatch++;
            }

            $pages[$page] = $text;
            $previous = $page;

            if ($last) {
                if ($len - $textEnd > 1) {
                    throw UnsupportedSourceException::damaged('Atlas.ti', 'a PLUT file has data after its last page.');
                }
                break;
            }
            $pos = $blockEnd;
        }

        if ($rectMismatch > 0) {
            $warnings[] = "{$rectMismatch} PLUT page(s) have a character rectangle count that differs from the text length.";
        }

        return new PlutPages($pages, $warnings);
    }
}
