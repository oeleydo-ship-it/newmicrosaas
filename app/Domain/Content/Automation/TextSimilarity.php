<?php

namespace App\Domain\Content\Automation;

/** Word-based similarity, for near-duplicate topics and articles. Works on any script; no external service. */
final class TextSimilarity
{
    private const STOPWORDS = [
        'a', 'an', 'the', 'and', 'or', 'of', 'to', 'in', 'on', 'for', 'with', 'your', 'you', 'our', 'my', 'is', 'are', 'be', 'by', 'at',
        'from', 'as', 'it', 'its', 'this', 'that', 'how', 'what', 'why', 'when', 'which', 'who', 'do', 'does', 'can', 'should', 'will',
        'guide', 'complete', 'ultimate', 'best', 'top', 'tips', 'way', 'ways', 'step', 'steps', 'everything', 'need', 'know', 'about', 'into', 'vs',
    ];

    /** @return list<string> unique significant words, lightly stemmed */
    public static function tokens(string $text): array
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $out = [];
        foreach ($words as $w) {
            if (in_array($w, self::STOPWORDS, true) || preg_match('/^(19|20)\d{2}$/', $w)) {
                continue; // "in 2026" does not make it another topic
            }
            if (preg_match('/^[a-z]{4,}s$/', $w) && ! preg_match('/(ss|us|is|aas)$/', $w)) {
                $w = substr($w, 0, -1);
            }
            $w = preg_match('/^[a-z]{6,}ing$/', $w) ? substr($w, 0, -3) : $w;
            $w = preg_match('/^[a-z]{4,}e$/', $w) ? substr($w, 0, -1) : $w;
            $out[$w] = true;
        }

        return array_map('strval', array_keys($out));
    }

    public static function fingerprint(string $text): string
    {
        $tokens = self::tokens($text);
        sort($tokens);

        return sha1($tokens === [] ? mb_strtolower(trim($text)) : implode(' ', $tokens));
    }

    /** 0 (nothing in common) to 1 (the same words). */
    public static function score(string $a, string $b): float
    {
        $ta = self::tokens($a);
        $tb = self::tokens($b);
        $union = count(array_unique([...$ta, ...$tb]));

        return $union === 0 ? 0.0 : count(array_intersect($ta, $tb)) / $union;
    }

    /** Share of the shorter text's 5-word phrases that also appear in the other one. */
    public static function phraseOverlap(string $a, string $b): float
    {
        $sa = self::phrases($a);
        $sb = self::phrases($b);
        $min = min(count($sa), count($sb));

        return $min === 0 ? 0.0 : count(array_intersect_key($sa, $sb)) / $min;
    }

    /** @return array<int, true> */
    private static function phrases(string $text): array
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $out = [];
        for ($i = 0, $n = count($words) - 4; $i < $n; $i++) {
            $out[crc32(implode(' ', array_slice($words, $i, 5)))] = true;
        }

        return $out;
    }
}
