<?php

declare(strict_types=1);

namespace App;

/**
 * Guesses the city name a docx is about, in the priority order the spec
 * asks for: Meta Title -> first heading -> first paragraph. Returns null
 * (never throws) when nothing plausible is found, so the caller can fall
 * back to the original filename.
 */
final class CityDetector
{
    /** @return array{city:?string,source:?string} */
    public static function detect(?string $metaTitle, ?string $firstHeading, ?string $firstParagraph): array
    {
        if ($metaTitle !== null && trim($metaTitle) !== '') {
            $city = self::extractFromMetaTitle($metaTitle);
            if ($city !== null) {
                return ['city' => $city, 'source' => 'meta_title'];
            }
        }

        if ($firstHeading !== null && trim($firstHeading) !== '') {
            $city = self::extractCapitalizedPhrase($firstHeading);
            if ($city !== null) {
                return ['city' => $city, 'source' => 'first_heading'];
            }
        }

        if ($firstParagraph !== null && trim($firstParagraph) !== '') {
            $city = self::extractCapitalizedPhrase($firstParagraph, true);
            if ($city !== null) {
                return ['city' => $city, 'source' => 'first_paragraph'];
            }
        }

        return ['city' => null, 'source' => null];
    }

    /** "Best Dentist in Karachi" -> "Karachi"; falls back to a generic phrase scan. */
    private static function extractFromMetaTitle(string $text): ?string
    {
        if (preg_match('/\bin\s+([\p{Lu}][\p{L}\']*(?:\s+[\p{Lu}][\p{L}\']*){0,3})\s*$/u', trim($text), $m)) {
            return trim($m[1]);
        }
        return self::extractCapitalizedPhrase($text);
    }

    /**
     * Finds the last run of consecutive Title-Case words in a string
     * (cities tend to sit at the end of a sentence, e.g. "... in Karachi").
     * When $skipFirstWord is true, the sentence's own leading capital is
     * ignored, since that's just normal sentence casing, not a name.
     */
    private static function extractCapitalizedPhrase(string $text, bool $skipFirstWord = false): ?string
    {
        $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY);
        if (!$words) {
            return null;
        }

        $candidates = [];
        $current = [];

        foreach ($words as $idx => $word) {
            $plain = preg_replace('/[^\p{L}]+/u', '', $word) ?? '';
            if ($plain === '') {
                if ($current) {
                    $candidates[] = $current;
                    $current = [];
                }
                continue;
            }

            $first = mb_substr($plain, 0, 1, 'UTF-8');
            $isCapitalized = $first === mb_strtoupper($first, 'UTF-8') && $first !== mb_strtolower($first, 'UTF-8');
            $isStopword = in_array($plain, Config::CITY_STOPWORDS, true);
            $isFirstWord = ($idx === 0);

            if ($isCapitalized && !$isStopword && !($skipFirstWord && $isFirstWord)) {
                $current[] = $plain;
            } else {
                if ($current) {
                    $candidates[] = $current;
                    $current = [];
                }
            }
        }
        if ($current) {
            $candidates[] = $current;
        }

        if (empty($candidates)) {
            return null;
        }

        // Prefer the last phrase found (see docblock above); change to
        // reset($candidates) here if your documents name the city first.
        return implode(' ', end($candidates));
    }
}
