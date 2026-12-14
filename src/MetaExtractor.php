<?php

declare(strict_types=1);

namespace App;

/**
 * Detects "Meta Title:" / "Meta Description:" lines inside a docx so they
 * can be pulled out of the body content and used for <title> / <meta description>.
 */
final class MetaExtractor
{
    /**
     * @return array{type:string,value:string}|null type is 'title' or 'description'
     */
    public static function tryExtract(string $text): ?array
    {
        if (preg_match('/^\s*meta\s*title\s*:\s*(.+)$/iu', $text, $m)) {
            return ['type' => 'title', 'value' => trim($m[1])];
        }

        if (preg_match('/^\s*meta\s*description\s*:\s*(.+)$/iu', $text, $m)) {
            return ['type' => 'description', 'value' => trim($m[1])];
        }

        return null;
    }
}
