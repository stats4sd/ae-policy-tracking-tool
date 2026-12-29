<?php

namespace App\Imports\Anchoring;

use Normalizer;

/**
 * A text folded for matching: Unicode-folded, lower-case, letters and digits only (spec 7, step 1). It remembers,
 * for every kept character, where it was in the raw text, in UTF-16 code units. The viewer works in those units
 * (JavaScript string indexes), so offsets that leave this class can be stored as they are.
 */
final class NormalisedText
{
    /** @param array<int, int> $starts raw UTF-16 offset where each kept character starts
     *  @param array<int, int> $ends raw UTF-16 offset just after each kept character */
    private function __construct(
        public readonly string $text,
        public readonly int $length,
        public readonly array $starts,
        public readonly array $ends,
        public readonly int $rawLength,
    ) {}

    public static function from(string $raw): self
    {
        $out = '';
        $starts = [];
        $ends = [];
        $units = 0;

        foreach (preg_split('//u', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $char) {
            $start = $units;
            $ord = ord($char[0]);
            $units += strlen($char) === 4 ? 2 : 1; // outside the BMP: a surrogate pair

            if ($ord < 128) {
                if (ctype_alnum($char)) {
                    $out .= strtolower($char);
                    $starts[] = $start;
                    $ends[] = $units;
                }

                continue;
            }

            $folded = Normalizer::normalize($char, Normalizer::FORM_KD);
            $folded = mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', '', (string) $folded) ?? '', 'UTF-8');
            foreach (preg_split('//u', $folded, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $kept) {
                $out .= $kept;
                $starts[] = $start;
                $ends[] = $units;
            }
        }

        return new self($out, count($starts), $starts, $ends, $units);
    }

    /** Positions (in kept characters) where $needle starts, up to $limit of them. The needle is already folded. @return list<int> */
    public function find(string $needle, int $limit = 40, int $from = 0, ?int $until = null): array
    {
        if ($needle === '' || $this->length === 0) {
            return [];
        }

        $found = [];
        $ascii = strlen($this->text) === $this->length;
        $byte = $ascii ? $from : strlen(mb_substr($this->text, 0, $from, 'UTF-8'));
        $needleLength = mb_strlen($needle, 'UTF-8');
        while (count($found) < $limit && ($byte = strpos($this->text, $needle, $byte)) !== false) {
            $position = $ascii ? $byte : mb_strlen(substr($this->text, 0, $byte), 'UTF-8');
            if ($until !== null && $position + $needleLength > $until) {
                break;
            }
            $found[] = $position;
            $byte++;
            while (! $ascii && $byte < strlen($this->text) && (ord($this->text[$byte]) & 0xC0) === 0x80) {
                $byte++; // step to the next character, not into the middle of one
            }
        }

        return $found;
    }
}
