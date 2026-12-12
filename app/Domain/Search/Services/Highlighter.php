<?php

namespace App\Domain\Search\Services;

/** Computes match ranges as data; the server never emits markup. Offsets are UTF-16 code units (JS string indices). */
class Highlighter
{
    /** @return list<string> */
    public static function terms(string $query): array
    {
        $terms = array_filter(preg_split('/\s+/u', mb_strtolower($query)) ?: [], fn ($t) => mb_strlen($t) >= 2);

        return array_values(array_unique($terms));
    }

    /**
     * @param  list<string>  $terms
     * @return list<array{0:int,1:int}> [start, end) pairs, merged and sorted
     */
    public static function ranges(?string $text, array $terms): array
    {
        if ($text === null || $text === '' || $terms === []) {
            return [];
        }

        $pattern = '/'.implode('|', array_map(fn ($t) => preg_quote($t, '/'), $terms)).'/iu';
        if (@preg_match_all($pattern, $text, $m, PREG_OFFSET_CAPTURE) === false) {
            return [];
        }

        $ranges = [];
        foreach ($m[0] as [$match, $byteOffset]) {
            $start = intdiv(strlen(mb_convert_encoding(substr($text, 0, $byteOffset), 'UTF-16LE', 'UTF-8')), 2);
            $end = $start + intdiv(strlen(mb_convert_encoding($match, 'UTF-16LE', 'UTF-8')), 2);
            if ($ranges && $start <= $ranges[count($ranges) - 1][1]) {
                $ranges[count($ranges) - 1][1] = max($ranges[count($ranges) - 1][1], $end);
            } else {
                $ranges[] = [$start, $end];
            }
        }

        return $ranges;
    }
}
