<?php

declare(strict_types=1);

namespace App;

/**
 * All tunable thresholds and lookup tables live here.
 * If you need to change how "aggressive" the heuristic detector is
 * (e.g. allow longer heading lines), edit the constants below only —
 * no other file should need to change.
 */
final class Config
{
    // ---- Folders -----------------------------------------------------
    public const INPUT_DIR    = __DIR__ . '/../daily-docs';
    public const OUTPUT_DIR   = __DIR__ . '/../output-html';
    public const TEMPLATE_DIR = __DIR__ . '/../templates';
    public const PROJECT_ROOT = __DIR__ . '/..';

    // ---- AI conversion (see AiConverter) ---------------------------------
    // When an API key is available (see AiConverter::apiKey — env var or a
    // .env file in the project root), every docx's content is sent to
    // OpenAI to be structured into h1/h2/h3/p/ul/li directly — this is the
    // "understands any messy document like ChatGPT does" path, since no
    // fixed rule set can cover every way a real person might format a doc.
    // On ANY failure (no key, no internet, API error, bad response) the
    // tool automatically falls back to the free heuristic engine below —
    // set to false to always skip AI and go straight to the heuristic engine.
    public const ENABLE_AI_CONVERSION = true;
    public const OPENAI_API_KEY_ENV_VAR = 'OPENAI_API_KEY';
    public const OPENAI_API_URL = 'https://api.openai.com/v1/chat/completions';
    public const OPENAI_MODEL = 'gpt-4o-mini';
    public const OPENAI_MAX_TOKENS = 4096;
    public const AI_TIMEOUT_SECONDS = 60;

    // The editable page skeleton. Open and edit templates/page.html
    // directly — no PHP knowledge needed. Must contain the
    // {{TITLE}}/{{DESCRIPTION}}/{{CONTENT}} placeholders for
    // DocumentProcessor to fill in.
    public const PAGE_TEMPLATE_FILENAME = 'page.html';

    // ---- Meta Title / Description fallback (see DocumentProcessor) ------
    // Used ONLY when a docx has no "Meta Title:" / "Meta Description:"
    // line. {SERVICE_NAME} and {CITY} are substituted; if no city could be
    // detected either, the title falls back further to the first heading
    // or the filename, and the description is simply left empty.
    public const SERVICE_NAME = 'Call Center Service';
    public const DEFAULT_TITLE_TEMPLATE = '{SERVICE_NAME} in {CITY}';
    public const DEFAULT_DESCRIPTION_TEMPLATE = 'Looking for a reliable {SERVICE_NAME} in {CITY}? Contact us today for professional service.';

    // ---- Heading heuristic --------------------------------------------
    // A line longer than this (in words) is never treated as a heading.
    public const HEADING_MAX_WORDS = 15;

    // A line starting with "Q." / "Q:" / "Q1." / "Q)" etc. (case-insensitive)
    // is ALWAYS treated as a heading, regardless of the word-count/case
    // checks below. Real FAQ questions are plain English sentences ("What
    // is Lahore famous for?") — words like "is"/"are" stay lowercase, so
    // they never pass the Title-Case check on their own. The "Q." prefix
    // is a deliberate, unambiguous marker and is the more reliable signal.
    public const QUESTION_PREFIX_REGEX = '/^Q\s*\d*\s*[.:)]\s*/iu';

    // Highest HTML heading level a native Word "Title" element may produce.
    public const MAX_HTML_HEADING_DEPTH = 6;

    // ---- List heuristic -------------------------------------------------
    // Characters that mark the start of an unordered list line.
    public const BULLET_CHARS = ['-', '*', '•', '●', '‣', '◦'];

    // Matches numbered markers such as "1.", "1)", "i.", "ii)" at the start
    // of a line, so they can be stripped and grouped as a list item (always
    // rendered as <ul><li> — see HeuristicClassifier / ParagraphExtractor,
    // this tool never outputs <ol>).
    //
    // Deliberately does NOT match a single letter + "." (e.g. "a)"). Real
    // documents very often prefix Q&A pairs with "Q." / "A." — matching
    // those here would wrongly turn FAQ questions/answers into list items
    // instead of headings/paragraphs. If you truly need "a) b) c)" style
    // outline lists detected, add `|[a-z]` back into the group below.
    public const ORDERED_LIST_REGEX = '/^(\d+|[ivxlcdm]+)[\.\)]\s*/u';

    // Matches an un-marked "Name – description" list item — a short lead-in
    // (up to 60 chars), then a dash (en/em/hyphen) surrounded by spaces.
    // Only used right after a ":"-ending line — see
    // HeuristicClassifier::looksLikeDashListItem() — to catch content like:
    //   Some of the most popular places include:
    //   Lahore Fort – A historic fort and one of Lahore's landmarks.
    //   Badshahi Mosque – One of the most impressive Mughal-era mosques.
    // which has no bullet/number marker at all in the source docx.
    public const DASH_LIST_ITEM_REGEX = '/^.{1,60}?\s[–—-]\s/u';

    // Small connector words ignored when deciding if a line is "Title Case".
    public const TITLE_CASE_CONNECTORS = [
        'a', 'an', 'the', 'of', 'in', 'on', 'at', 'and', 'or', 'for', 'to', 'with', 'by',
    ];

    // ---- City detection (see CityDetector) ------------------------------
    // Capitalised words that should never be mistaken for a city name.
    public const CITY_STOPWORDS = [
        'The', 'This', 'That', 'These', 'Those', 'A', 'An', 'In', 'On', 'At', 'It',
        'We', 'Our', 'They', 'You', 'I', 'Is', 'Are', 'Best', 'Top', 'Meta',
        'Title', 'Description', 'How', 'Why', 'What', 'When', 'Where',
    ];
}
