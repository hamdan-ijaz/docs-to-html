<?php

declare(strict_types=1);

namespace App;

use PhpOffice\PhpWord\Element\ListItemRun;
use PhpOffice\PhpWord\Element\Text;
use PhpOffice\PhpWord\Element\TextRun;
use PhpOffice\PhpWord\Element\Title;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Style;
use PhpOffice\PhpWord\Style\Font;
use Throwable;

/**
 * Walks a loaded PhpWord document and turns it into a flat, framework-free
 * array of "paragraph nodes". Every other class in this tool works with
 * these plain arrays instead of touching PhpWord objects directly, which
 * keeps the heuristic/rendering logic easy to read and test.
 *
 * Each node looks like:
 * [
 *   'source'   => 'title' | 'listitem' | 'text',
 *   'depth'    => int|null   (heading depth for 'title', nesting for 'listitem')
 *   'listType' => 'ul'|'ol'|null (best-effort, only for 'listitem')
 *   'text'     => plain concatenated text (used for meta/heuristic checks)
 *   'runs'     => [['text' => string, 'bold' => bool, 'italic' => bool], ...]
 * ]
 *
 * Tables and images are intentionally skipped — this tool only targets
 * text content, matching the spec.
 */
final class ParagraphExtractor
{
    /** @return array<int,array<string,mixed>> */
    public static function extract(PhpWord $phpWord): array
    {
        $nodes = [];

        foreach ($phpWord->getSections() as $section) {
            foreach ($section->getElements() as $element) {
                $node = self::normalizeElement($element);
                if ($node !== null) {
                    $nodes[] = $node;
                }
            }
        }

        return $nodes;
    }

    private static function normalizeElement($element): ?array
    {
        if ($element instanceof Title) {
            $text = trim((string) $element->getText());
            if ($text === '') {
                return null;
            }
            return [
                'source' => 'title',
                'depth' => (int) $element->getDepth(),
                'listType' => null,
                'text' => $text,
                'runs' => [['text' => $text, 'bold' => false, 'italic' => false]],
            ];
        }

        if ($element instanceof ListItemRun) {
            $runs = self::extractRuns($element);
            $text = trim(implode('', array_column($runs, 'text')));
            if ($text === '') {
                return null;
            }
            return [
                'source' => 'listitem',
                'depth' => method_exists($element, 'getDepth') ? (int) $element->getDepth() : 0,
                'listType' => self::guessListType($element),
                'text' => $text,
                'runs' => $runs,
            ];
        }

        if ($element instanceof TextRun) {
            $runs = self::extractRuns($element);
            $text = trim(implode('', array_column($runs, 'text')));
            if ($text === '') {
                return null;
            }
            return [
                'source' => 'text',
                'depth' => null,
                'listType' => null,
                'text' => $text,
                'runs' => $runs,
            ];
        }

        if ($element instanceof Text) {
            $text = trim((string) $element->getText());
            if ($text === '') {
                return null;
            }
            return [
                'source' => 'text',
                'depth' => null,
                'listType' => null,
                'text' => $text,
                'runs' => [[
                    'text' => $text,
                    'bold' => self::isElementBold($element),
                    'italic' => self::isElementItalic($element),
                ]],
            ];
        }

        // Table / Image / other elements: out of scope for this tool.
        return null;
    }

    /** @return array<int,array{text:string,bold:bool,italic:bool}> */
    private static function extractRuns($container): array
    {
        $runs = [];

        foreach ($container->getElements() as $child) {
            if ($child instanceof Text) {
                $text = (string) $child->getText();
                if ($text === '') {
                    continue;
                }
                $runs[] = [
                    'text' => $text,
                    'bold' => self::isElementBold($child),
                    'italic' => self::isElementItalic($child),
                ];
            } elseif (method_exists($child, 'getText')) {
                // e.g. Link elements: keep the visible text, formatting unknown.
                $text = (string) $child->getText();
                if ($text !== '') {
                    $runs[] = ['text' => $text, 'bold' => false, 'italic' => false];
                }
            }
        }

        return $runs;
    }

    private static function isElementBold($element): bool
    {
        $font = self::resolveFontStyle($element);
        return $font instanceof Font ? (bool) $font->isBold() : false;
    }

    private static function isElementItalic($element): bool
    {
        $font = self::resolveFontStyle($element);
        return $font instanceof Font ? (bool) $font->isItalic() : false;
    }

    /** Resolves a run's font style, following named-style references when possible. */
    private static function resolveFontStyle($element)
    {
        if (!method_exists($element, 'getFontStyle')) {
            return null;
        }

        $font = $element->getFontStyle();

        if (is_string($font)) {
            try {
                $font = Style::getStyle($font);
            } catch (Throwable $e) {
                return null;
            }
        }

        return $font;
    }

    /**
     * Native Word lists are always rendered as <ul> — this tool never
     * outputs <ol> (see Config::ORDERED_LIST_REGEX for why). Kept as its
     * own method in case a future need for real <ol> detection comes up.
     */
    private static function guessListType($element): string
    {
        return 'ul';
    }
}
