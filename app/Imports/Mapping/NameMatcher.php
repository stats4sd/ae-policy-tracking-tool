<?php

namespace App\Imports\Mapping;

/**
 * Compares the name of a source code with the name of a default priority action (spec 6.3). It is a hint: a person
 * confirms every row. It is also the one place that decides how names are normalised for aliases.
 *
 * Source codes are short labels (`3.2_SDGs & climate contributions of AE`) and the default actions have a short name and
 * a long text, usually worded differently and without the team's abbreviations. So the similarity is the share of the
 * label's words that appear in the short name, averaged with the share that appear in the long text. Words are
 * compared after a crude stemming, so `policies` and `policy` match. One or two words in common are never enough on
 * their own: the label needs at least two words in common (or its only word).
 */
final class NameMatcher
{
    private const STOP_WORDS = [
        'a', 'an', 'and', 'are', 'as', 'at', 'be', 'by', 'for', 'from', 'in', 'into', 'is', 'of', 'on', 'or', 'that',
        'the', 'their', 'through', 'to', 'with',
    ];

    /** Abbreviations that the teams use and the default list spells out or writes differently. */
    private const ABBREVIATIONS = [
        'ae' => 'agroecology',
        'msme' => 'sme',
        'msmes' => 'sme',
        'smes' => 'sme',
    ];

    /** Longest stem kept, so that `investment` and `investments` or `research` and `researchers` meet. */
    private const STEM_LENGTH = 7;

    /** The `4.3` of `4.3_CFS-Horizontal knowledge sharing`, or null when the name has no number (`CFS_…`). */
    public static function number(string $codeName): ?string
    {
        return preg_match('/^\s*(\d+\.\d+)\s*_/u', $codeName, $m) === 1 ? $m[1] : null;
    }

    /** The name without its `4.3_` or `CFS_` prefix. */
    public static function withoutPrefix(string $codeName): string
    {
        return trim(preg_replace('/^\s*(\d+\.\d+|CFS)\s*_\s*/iu', '', $codeName) ?? $codeName);
    }

    /**
     * The key under which a confirmed code mapping is remembered: the exact name, ignoring case and runs of spaces.
     */
    public static function aliasKey(string $name): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $name) ?? $name));
    }

    /**
     * The key under which a document group is matched to a document type: lower case, without a leading country prefix
     * such as `KEN_`, without punctuation, and with every word in the singular (`Acts` and `Act`, `Policies` and `Policy`).
     */
    public static function groupKey(string $name): string
    {
        $name = mb_strtolower($name);
        $name = preg_replace('/^\s*[a-z]{2,4}_/u', '', $name) ?? $name;
        $name = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $name) ?? $name;

        $words = array_map(function (string $word): string {
            if (preg_match('/ies$/u', $word) === 1) {
                return preg_replace('/ies$/u', 'y', $word) ?? $word;
            }

            return preg_match('/[^s]s$/u', $word) === 1 ? mb_substr($word, 0, -1) : $word;
        }, preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: []);

        return implode(' ', $words);
    }

    /**
     * Similarity from 0 to 1 between a source code's label (prefix already removed) and a default action.
     */
    public static function similarity(string $label, string $shortName, string $fullName): float
    {
        $words = self::words($label);
        if ($words === []) {
            return 0.0;
        }

        $inShort = count(array_intersect($words, self::words($shortName)));
        $inFull = count(array_intersect($words, self::words($fullName)));

        if (max($inShort, $inFull) < min(2, count($words))) {
            return 0.0;
        }

        return round((($inShort / count($words)) + ($inFull / count($words))) / 2, 4);
    }

    /**
     * Distinct stems of the words of a text, without stop words.
     *
     * @return list<string>
     */
    public static function words(string $text): array
    {
        $text = mb_strtolower($text);
        $text = str_replace('&', ' and ', $text);
        $text = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text) ?? $text;

        $stems = [];
        foreach (preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            if (in_array($word, self::STOP_WORDS, true)) {
                continue;
            }
            $stem = self::stem(self::ABBREVIATIONS[$word] ?? $word);
            if ($stem !== '') {
                $stems[$stem] = true;
            }
        }

        return array_map('strval', array_keys($stems));
    }

    private static function stem(string $word): string
    {
        $word = preg_replace('/ies$/u', 'y', $word) ?? $word;
        $word = preg_replace('/(ing|ed|es|s|al)$/u', '', $word) ?? $word;

        return mb_substr($word, 0, self::STEM_LENGTH);
    }
}
