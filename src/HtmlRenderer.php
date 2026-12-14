<?php

declare(strict_types=1);

namespace App;

/**
 * Turns the classified item list (headings / list items / paragraphs,
 * each carrying formatted "runs") into the final HTML body markup.
 * Consecutive list items of the same type are grouped into one <ul>/<ol>.
 */
final class HtmlRenderer
{
    /** @param array<int,array<string,mixed>> $items */
    public static function render(array $items): string
    {
        $html = [];
        $i = 0;
        $n = count($items);

        while ($i < $n) {
            $item = $items[$i];

            if ($item['kind'] === 'heading') {
                $tag = 'h' . max(1, min(Config::MAX_HTML_HEADING_DEPTH, (int) $item['depth']));
                $text = self::renderRuns($item['runs']);
                if ($text !== '') {
                    $html[] = "    <{$tag}>{$text}</{$tag}>";
                }
                $i++;
                continue;
            }

            if ($item['kind'] === 'listitem') {
                $listType = ($item['listType'] === 'ol') ? 'ol' : 'ul';
                $html[] = "    <{$listType}>";

                while (
                    $i < $n
                    && $items[$i]['kind'] === 'listitem'
                    && (($items[$i]['listType'] === 'ol') ? 'ol' : 'ul') === $listType
                ) {
                    $text = self::renderRuns($items[$i]['runs']);
                    if ($text !== '') {
                        $html[] = "        <li>{$text}</li>";
                    }
                    $i++;
                }

                $html[] = "    </{$listType}>";
                continue;
            }

            // Default: paragraph
            $text = self::renderRuns($item['runs']);
            if ($text !== '') {
                $html[] = "    <p>{$text}</p>";
            }
            $i++;
        }

        return implode("\n", $html);
    }

    /**
     * Escapes each run's text, applies bold/italic wrapping (from actual
     * Word formatting), and — as an extra safety fallback — converts any
     * manually typed **markdown-style** bold markers too.
     *
     * @param array<int,array{text:string,bold:bool,italic:bool}> $runs
     */
    private static function renderRuns(array $runs): string
    {
        $out = '';

        foreach ($runs as $run) {
            $escaped = Utils::escape($run['text']);

            // Fallback: **bold** typed manually inside otherwise plain text.
            $escaped = preg_replace('/\*\*(.+?)\*\*/su', '<strong>$1</strong>', $escaped) ?? $escaped;

            if (!empty($run['bold'])) {
                $escaped = "<strong>{$escaped}</strong>";
            }
            if (!empty($run['italic'])) {
                $escaped = "<em>{$escaped}</em>";
            }

            $out .= $escaped;
        }

        return trim($out);
    }
}
