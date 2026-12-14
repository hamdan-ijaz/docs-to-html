<?php

declare(strict_types=1);

namespace App;

/**
 * Decides whether an *unstyled* paragraph (no Heading/List Word style) is
 * a heading, and if so how deep. Keeps one bit of state per document: the
 * very first heading (styled or heuristic) becomes h1 (the page title),
 * every heading after that is h3 — kept deliberately simple/flat so
 * repeating blocks (e.g. a run of FAQ questions) all land at the same
 * level instead of drifting between h2/h3 depending on what came before.
 *
 * This is the single place that implements the heading-detection rules
 * from the spec; word-count / punctuation / case thresholds themselves
 * live in Config so they can be tuned without touching this logic.
 */
final class HeuristicClassifier
{
    private bool $hasEmittedHeading = false;
    private bool $inDashListRun = false;
    private bool $prevEndsWithColon = false;

    /**
     * True for a "Name – description" line (see Config::DASH_LIST_ITEM_REGEX)
     * that immediately follows either a ":"-ending paragraph or another
     * such dash-list line — this is how un-marked lists (no "-"/"1."/etc.
     * in the source docx) still get grouped into <ul><li>. Check this
     * BEFORE looksLikeHeading() for a given node.
     */
    public function looksLikeDashListItem(string $text): bool
    {
        if (!$this->inDashListRun && !$this->prevEndsWithColon) {
            return false;
        }
        return Utils::looksLikeDashListItem($text);
    }

    /** Call after looksLikeDashListItem() returned true. */
    public function markDashListItem(): void
    {
        $this->inDashListRun = true;
        $this->prevEndsWithColon = false;
    }

    /**
     * Call for every node that is NOT a dash-list item (heading, bullet
     * list item, or plain paragraph) — ends any dash-list run in progress,
     * and starts tracking a fresh ":"-ending intro line if this is one.
     */
    public function endDashListRun(string $text): void
    {
        $this->inDashListRun = false;
        $this->prevEndsWithColon = Utils::endsWithColon($text);
    }

    /**
     * @param array{text:string,runs:array<int,array{text:string,bold:bool,italic:bool}>} $node
     */
    public function looksLikeHeading(array $node): bool
    {
        $text = $node['text'];

        // An explicit "Q." question marker always wins — see Config::QUESTION_PREFIX_REGEX.
        if (preg_match(Config::QUESTION_PREFIX_REGEX, $text)) {
            return true;
        }

        $words = Utils::wordCount($text);

        if ($words === 0 || $words > Config::HEADING_MAX_WORDS) {
            return false;
        }
        if (Utils::endsWithSentencePunctuation($text)) {
            return false;
        }

        $allBold = self::isEveryRunBold($node['runs']);

        return $allBold || Utils::isAllCaps($text) || Utils::isTitleCase($text);
    }

    /** Call after looksLikeHeading() returned true; returns 1 for the first heading in the doc, 3 for every one after. */
    public function assignHeadingDepth(): int
    {
        if (!$this->hasEmittedHeading) {
            $this->hasEmittedHeading = true;
            return 1;
        }

        return 3;
    }

    /**
     * Call whenever a STYLED (Word Heading/Title) element is emitted, so a
     * later heuristic heading in the same document never duplicates h1 —
     * a page should only ever have one h1.
     */
    public function markHeadingEmitted(): void
    {
        $this->hasEmittedHeading = true;
    }

    /** @param array<int,array{text:string,bold:bool,italic:bool}> $runs */
    private static function isEveryRunBold(array $runs): bool
    {
        if (empty($runs)) {
            return false;
        }
        foreach ($runs as $run) {
            if (empty($run['bold'])) {
                return false;
            }
        }
        return true;
    }
}
