<?php

declare(strict_types=1);

namespace App;

/** Turns a base slug into a unique one, avoiding output file overwrites. */
final class SlugGenerator
{
    /**
     * @param array<string,bool> $usedSlugs map of slugs already handed out
     *        in this run; passed by reference so it stays shared across files.
     */
    public static function makeUnique(string $baseSlug, array &$usedSlugs): string
    {
        $slug = $baseSlug;
        $counter = 2;

        while (isset($usedSlugs[$slug])) {
            $slug = $baseSlug . '-' . $counter;
            $counter++;
        }

        $usedSlugs[$slug] = true;
        return $slug;
    }
}
