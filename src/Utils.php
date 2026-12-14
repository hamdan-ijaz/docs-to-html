<?php

declare(strict_types=1);

namespace App;

/**
 * Small stateless string/text helpers shared across the tool.
 */
final class Utils
{
    /** Escape text for safe HTML output (prevents broken markup). */
    public static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Locks down HTML returned by the AI (see AiConverter) before it's
     * ever written to an output file. The docx content that produced it
     * came from a third party we don't control, so this is a real
     * injection surface, not just formatting cleanup:
     *   - strip_tags() removes any tag outside our small allow-list
     *     (no <script>, <iframe>, <img onerror=...>, etc.)
     *   - the regex then strips all attributes from the tags we DO allow,
     *     since none of h1/h2/h3/p/ul/ol/li/strong/em/br need any
     *     (blocks onclick=, style=, javascript: hrefs, etc.)
     *   - <ol> is force-converted to <ul> as a last-resort backstop, in
     *     case the model ignored the "never use <ol>" instruction
     */
    public static function sanitizeAiHtml(string $html): string
    {
        $allowed = '<h1><h2><h3><p><ul><ol><li><strong><em><br>';
        $clean = strip_tags($html, $allowed);
        $clean = preg_replace('/<(\/?)(\w+)[^>]*>/', '<$1$2>', $clean) ?? $clean;
        $clean = str_ireplace(['<ol>', '</ol>'], ['<ul>', '</ul>'], $clean);
        return trim($clean);
    }

    public static function wordCount(string $text): int
    {
        $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY);
        return $words ? count($words) : 0;
    }

    /**
     * True if the line ends with "." or "!" — the punctuation that marks a
     * regular sentence, and therefore disqualifies a line from being a
     * heading. "?" is deliberately NOT included: a short bold/Title-Case
     * question (e.g. an FAQ question) is exactly the kind of line that
     * should be allowed to become a heading.
     */
    public static function endsWithSentencePunctuation(string $text): bool
    {
        return (bool) preg_match('/[.!]\s*$/u', trim($text));
    }

    /** True if the line is ALL CAPS (ignoring digits/punctuation), e.g. "SERVICES". */
    public static function isAllCaps(string $text): bool
    {
        $letters = preg_replace('/[^\p{L}]+/u', '', $text) ?? '';
        if (mb_strlen($letters, 'UTF-8') < 2) {
            return false;
        }
        return $letters === mb_strtoupper($letters, 'UTF-8')
            && $letters !== mb_strtolower($letters, 'UTF-8');
    }

    /** True if (almost) every significant word starts with a capital letter. */
    public static function isTitleCase(string $text): bool
    {
        $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY);
        if (!$words) {
            return false;
        }

        $significant = 0;
        $capitalized = 0;

        foreach ($words as $word) {
            $plain = preg_replace('/[^\p{L}]+/u', '', $word) ?? '';
            if ($plain === '') {
                continue;
            }
            if (in_array(mb_strtolower($plain, 'UTF-8'), Config::TITLE_CASE_CONNECTORS, true)) {
                continue;
            }
            $significant++;
            $first = mb_substr($plain, 0, 1, 'UTF-8');
            if ($first === mb_strtoupper($first, 'UTF-8') && $first !== mb_strtolower($first, 'UTF-8')) {
                $capitalized++;
            }
        }

        return $significant > 0 && $capitalized === $significant;
    }

    /** True if the line ends with ":" — commonly signals a list is about to follow. */
    public static function endsWithColon(string $text): bool
    {
        return (bool) preg_match('/:\s*$/u', trim($text));
    }

    /**
     * True for "Name – description" style lines (a short lead-in, then a
     * dash, then the rest) — used to catch list-like content that has no
     * explicit bullet/number marker at all, e.g.:
     *   "Lahore Fort – A historic fort and one of Lahore's landmarks."
     * Only meaningful right after a ":"-ending line or another such line
     * — see HeuristicClassifier::looksLikeDashListItem().
     */
    public static function looksLikeDashListItem(string $text): bool
    {
        return (bool) preg_match(Config::DASH_LIST_ITEM_REGEX, trim($text));
    }

    /** lowercase, spaces/symbols -> "-", collapsed and trimmed. */
    public static function slugify(string $text): string
    {
        $text = mb_strtolower(trim($text), 'UTF-8');
        $text = preg_replace('/[^a-z0-9]+/u', '-', $text) ?? '';
        $text = trim($text, '-');
        $text = preg_replace('/-+/', '-', $text) ?? '';
        return $text;
    }

    /**
     * Detects a leading bullet ("-", "*", "•" ...) or numbered marker
     * ("1.", "1)", "i.") at the start of $text. The returned type is
     * always 'ul' — this tool never outputs <ol>, numbered markers are
     * still detected (and stripped) so the line is grouped as a list
     * item, just rendered as <ul><li> like everything else.
     *
     * @return array{type:string,text:string,markerLength:int}|null
     *         markerLength is in *characters*, measured from the very start
     *         of the original (untrimmed) string, so callers can strip the
     *         same number of characters from the original formatted runs.
     */
    public static function stripBulletPrefix(string $text): ?array
    {
        $leadingWs = mb_strlen($text, 'UTF-8') - mb_strlen(ltrim($text), 'UTF-8');
        $core = ltrim($text);

        foreach (Config::BULLET_CHARS as $bullet) {
            $blen = mb_strlen($bullet, 'UTF-8');
            if (mb_substr($core, 0, $blen, 'UTF-8') === $bullet) {
                $after = ltrim(mb_substr($core, $blen, null, 'UTF-8'));
                $consumed = mb_strlen($core, 'UTF-8') - mb_strlen($after, 'UTF-8');
                return [
                    'type' => 'ul',
                    'text' => $after,
                    'markerLength' => $leadingWs + $consumed,
                ];
            }
        }

        if (preg_match(Config::ORDERED_LIST_REGEX, $core, $m)) {
            $matchLen = mb_strlen($m[0], 'UTF-8');
            $after = ltrim(mb_substr($core, $matchLen, null, 'UTF-8'));
            $consumed = mb_strlen($core, 'UTF-8') - mb_strlen($after, 'UTF-8');
            return [
                'type' => 'ul',
                'text' => $after,
                'markerLength' => $leadingWs + $consumed,
            ];
        }

        return null;
    }

    /**
     * Removes $markerLength characters from the front of a run list
     * (used to strip a heuristically-detected bullet marker while keeping
     * bold/italic formatting of whatever text follows it intact).
     *
     * @param array<int,array{text:string,bold:bool,italic:bool}> $runs
     * @return array<int,array{text:string,bold:bool,italic:bool}>
     */
    public static function stripMarkerFromRuns(array $runs, int $markerLength): array
    {
        $out = [];
        $remaining = $markerLength;

        foreach ($runs as $run) {
            $text = $run['text'];
            $len = mb_strlen($text, 'UTF-8');

            if ($remaining >= $len) {
                $remaining -= $len;
                continue; // this whole run was part of the marker
            }

            if ($remaining > 0) {
                $text = mb_substr($text, $remaining, null, 'UTF-8');
                $remaining = 0;
            }

            $out[] = ['text' => $text, 'bold' => $run['bold'], 'italic' => $run['italic']];
        }

        return $out;
    }
}
