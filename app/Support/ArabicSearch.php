<?php

namespace App\Support;

/**
 * People write the same Arabic word in different shapes: أحمد or احمد, مصطفى or
 * مصطفي, and sometimes with tashkeel or a tatweel. Search treats them as one
 * word instead of returning nothing for a name the site obviously has.
 */
class ArabicSearch
{
    /** The letters that get written more than one way, mapped to one shape. */
    private const LETTERS = [
        'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا',
        'ى' => 'ي', 'ئ' => 'ي', 'ؤ' => 'و', 'ة' => 'ه',
    ];

    /** Tashkeel, the Quranic marks and tatweel: noise in a search box. */
    private const MARKS = '/[\x{0610}-\x{061A}\x{064B}-\x{065F}\x{0670}\x{06D6}-\x{06ED}\x{0640}]/u';

    /** What the person typed, in the one shape the comparison uses. */
    public static function normalize(string $text): string
    {
        $bare = preg_replace(self::MARKS, '', $text);

        return str_replace(array_keys(self::LETTERS), array_values(self::LETTERS), $bare ?? $text);
    }

    /**
     * The same shape applied to a stored column, so every database agrees.
     *
     * LOWER() matters on Postgres, where LIKE is case sensitive: without it a
     * search for "mohamed" missed a name written "Mohamed".
     */
    public static function column(string $column): string
    {
        $expr = $column;

        foreach (self::LETTERS as $from => $to) {
            $expr = "REPLACE({$expr}, '{$from}', '{$to}')";
        }

        return "LOWER({$expr})";
    }

    /** The LIKE pattern for a normalised term. */
    public static function like(string $term): string
    {
        return '%'.mb_strtolower(self::normalize($term)).'%';
    }
}
