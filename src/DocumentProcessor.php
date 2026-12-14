<?php

declare(strict_types=1);

namespace App;

use PhpOffice\PhpWord\IOFactory;

/**
 * Orchestrates the full pipeline for a single .docx file:
 * parse -> pull out meta lines -> classify paragraphs (styled or
 * heuristic) -> detect city / slug -> render final HTML page.
 *
 * All the "how" lives in the other classes; this one just wires them
 * together in order, so the flow is easy to follow top to bottom.
 */
final class DocumentProcessor
{
    /**
     * @param array<string,bool> $usedSlugs shared across the whole batch run,
     *        so two files that resolve to the same city never overwrite
     *        each other's output.
     * @return array{outputFilename:string,html:string,counts:array<string,int>,mode:string}
     */
    public function process(string $filepath, array &$usedSlugs): array
    {
        $filename = basename($filepath);

        // IOFactory::load() throws on a corrupt/unreadable file; the caller
        // (generate.php) wraps process() in try/catch so one bad file never
        // stops the whole batch.
        $phpWord = IOFactory::load($filepath);

        $rawNodes = ParagraphExtractor::extract($phpWord);

        [$metaTitle, $metaDescription, $contentNodes] = $this->splitMeta($rawNodes);

        // City detection works off the raw, unclassified content — the
        // first line or two of the document — so it behaves identically
        // whether the body ends up coming from AI or the heuristic engine.
        $firstLine = $contentNodes[0]['text'] ?? null;
        $secondLine = $contentNodes[1]['text'] ?? $firstLine;

        [$bodyHtml, $counts, $mode] = $this->buildBodyHtml($contentNodes);

        $cityResult = CityDetector::detect($metaTitle, $firstLine, $secondLine);

        $baseSlugSource = $cityResult['city'] ?? pathinfo($filename, PATHINFO_FILENAME);
        $baseSlug = Utils::slugify($baseSlugSource);
        if ($baseSlug === '') {
            $baseSlug = Utils::slugify(pathinfo($filename, PATHINFO_FILENAME));
        }
        if ($baseSlug === '') {
            $baseSlug = 'page'; // absolute last resort, guarantees we never crash/overwrite
        }

        $finalSlug = SlugGenerator::makeUnique($baseSlug, $usedSlugs);

        Logger::info(sprintf(
            'Detected city: %s -> Slug: %s.html',
            $cityResult['city'] ?? '(not detected, used filename instead)',
            $finalSlug
        ));
        if ($finalSlug !== $baseSlug) {
            Logger::warn("Duplicate slug '{$baseSlug}' — renamed to '{$finalSlug}.html' to avoid overwriting.");
        }

        $city = $cityResult['city'];
        $pageTitle = $metaTitle ?? $this->fallbackTitle($city, $firstLine, $filename);
        $pageDescription = $metaDescription ?? $this->fallbackDescription($city);

        $html = $this->buildPage($pageTitle, $pageDescription, $bodyHtml);

        return [
            'outputFilename' => $finalSlug . '.html',
            'html' => $html,
            'counts' => $counts,
            'mode' => $mode,
        ];
    }

    /**
     * Tries AI conversion first (see AiConverter — handles any document
     * formatting, since it's reading for meaning rather than following
     * fixed rules); falls back to the heuristic engine if AI is not
     * configured or the request fails for any reason, so a file's output
     * never depends on the AI call succeeding.
     *
     * @param array<int,array<string,mixed>> $contentNodes
     * @return array{0:string,1:array<string,int>,2:string} [bodyHtml, counts, mode]
     */
    private function buildBodyHtml(array $contentNodes): array
    {
        if (AiConverter::isConfigured()) {
            $plainText = $this->buildPlainTextForAi($contentNodes);
            $aiHtml = AiConverter::convert($plainText);

            if ($aiHtml !== null) {
                return [$aiHtml, $this->countAiTags($aiHtml), 'ai'];
            }

            Logger::warn('AI conversion failed for this file, falling back to the heuristic engine.');
        }

        [$items, $counts] = $this->classify($contentNodes);
        $bodyHtml = HtmlRenderer::render($items);
        $mode = $this->describeMode($counts);
        if (AiConverter::isConfigured()) {
            $mode .= '-fallback';
        }

        return [$bodyHtml, $counts, $mode];
    }

    /**
     * Flattens the raw content nodes into one line of plain text per
     * paragraph, marking bold runs as **word** — this is what gets sent
     * to the AI, since it needs to read the document the way a person
     * would (in order, with emphasis intact), not a pre-classified array.
     *
     * @param array<int,array<string,mixed>> $nodes
     */
    private function buildPlainTextForAi(array $nodes): string
    {
        $lines = [];

        foreach ($nodes as $node) {
            $line = '';
            foreach ($node['runs'] as $run) {
                $text = $run['text'];
                if (!empty($run['bold']) && trim($text) !== '') {
                    $text = '**' . $text . '**';
                }
                $line .= $text;
            }
            $line = trim($line);
            if ($line !== '') {
                $lines[] = $line;
            }
        }

        return implode("\n", $lines);
    }

    /** Rough tag counts for the console log line — informational only, doesn't affect output. */
    private function countAiTags(string $html): array
    {
        return [
            'headings' => substr_count($html, '<h1>') + substr_count($html, '<h2>') + substr_count($html, '<h3>'),
            'paragraphs' => substr_count($html, '<p>'),
            'listitems' => substr_count($html, '<li>'),
            'styled' => 0,
            'heuristic' => 0,
        ];
    }

    /**
     * @param array<int,array<string,mixed>> $nodes
     * @return array{0:?string,1:?string,2:array<int,array<string,mixed>>}
     */
    private function splitMeta(array $nodes): array
    {
        $metaTitle = null;
        $metaDescription = null;
        $content = [];

        foreach ($nodes as $node) {
            $meta = MetaExtractor::tryExtract($node['text']);

            if ($meta !== null) {
                if ($meta['type'] === 'title' && $metaTitle === null) {
                    $metaTitle = $meta['value'];
                } elseif ($meta['type'] === 'description' && $metaDescription === null) {
                    $metaDescription = $meta['value'];
                }
                continue; // excluded from body content
            }

            $content[] = $node;
        }

        return [$metaTitle, $metaDescription, $content];
    }

    /**
     * @param array<int,array<string,mixed>> $nodes
     * @return array{0:array<int,array<string,mixed>>,1:array<string,int>}
     */
    private function classify(array $nodes): array
    {
        $classifier = new HeuristicClassifier();
        $items = [];
        $counts = ['headings' => 0, 'paragraphs' => 0, 'listitems' => 0, 'styled' => 0, 'heuristic' => 0];

        foreach ($nodes as $node) {
            // 1) Proper Word style already tells us what this is.
            if ($node['source'] === 'title') {
                $depth = max(1, min(Config::MAX_HTML_HEADING_DEPTH, (int) $node['depth']));
                $items[] = ['kind' => 'heading', 'depth' => $depth, 'runs' => $node['runs']];
                $classifier->markHeadingEmitted();
                $classifier->endDashListRun($node['text']);
                $counts['headings']++;
                $counts['styled']++;
                continue;
            }

            if ($node['source'] === 'listitem') {
                $items[] = ['kind' => 'listitem', 'listType' => $node['listType'], 'runs' => $node['runs']];
                $classifier->endDashListRun($node['text']);
                $counts['listitems']++;
                $counts['styled']++;
                continue;
            }

            // 2) No style ("Normal"/plain paragraph) -> heuristic fallback.
            $bullet = Utils::stripBulletPrefix($node['text']);
            if ($bullet !== null) {
                $runs = Utils::stripMarkerFromRuns($node['runs'], $bullet['markerLength']);
                $items[] = ['kind' => 'listitem', 'listType' => $bullet['type'], 'runs' => $runs];
                $classifier->endDashListRun($node['text']);
                $counts['listitems']++;
                $counts['heuristic']++;
                continue;
            }

            // An un-marked "Name – description" line right after a
            // ":"-ending intro (or another such line) — see
            // HeuristicClassifier::looksLikeDashListItem().
            if ($classifier->looksLikeDashListItem($node['text'])) {
                $items[] = ['kind' => 'listitem', 'listType' => 'ul', 'runs' => $node['runs']];
                $classifier->markDashListItem();
                $counts['listitems']++;
                $counts['heuristic']++;
                continue;
            }

            if ($classifier->looksLikeHeading($node)) {
                $depth = $classifier->assignHeadingDepth();
                $items[] = ['kind' => 'heading', 'depth' => $depth, 'runs' => $node['runs']];
                $classifier->endDashListRun($node['text']);
                $counts['headings']++;
                $counts['heuristic']++;
                continue;
            }

            $items[] = ['kind' => 'paragraph', 'runs' => $node['runs']];
            $classifier->endDashListRun($node['text']);
            $counts['paragraphs']++;
            $counts['heuristic']++;
        }

        return [$items, $counts];
    }

    /** @param array<string,int> $counts */
    private function describeMode(array $counts): string
    {
        if ($counts['heuristic'] > 0 && $counts['styled'] > 0) {
            return 'mixed';
        }
        return $counts['heuristic'] > 0 ? 'heuristic' : 'styled';
    }

    /**
     * Loads templates/page.html (a plain, human-editable HTML file — see
     * Config::PAGE_TEMPLATE_FILENAME) and fills in its {{PLACEHOLDER}}
     * tokens. Editing the page's look, or adding a fixed profile block,
     * only ever requires editing that HTML file directly — no PHP
     * knowledge needed, and nothing here needs to change for that.
     */
    private function buildPage(string $title, string $description, string $bodyHtml): string
    {
        $templatePath = rtrim(Config::TEMPLATE_DIR, '/\\') . DIRECTORY_SEPARATOR . Config::PAGE_TEMPLATE_FILENAME;
        $template = @file_get_contents($templatePath);
        if ($template === false) {
            throw new \RuntimeException("Page template not found or unreadable: {$templatePath}");
        }

        // {{TITLE}}/{{DESCRIPTION}} are swapped first (strtr does
        // simultaneous, non-overlapping replacement); {{CONTENT}} is
        // substituted last, on its own, so any literal "{{...}}"-looking
        // text that happens to appear inside the docx content can never
        // be mistaken for a template placeholder.
        $html = strtr($template, [
            '{{TITLE}}' => Utils::escape($title),
            '{{DESCRIPTION}}' => Utils::escape($description),
        ]);

        return str_replace('{{CONTENT}}', $bodyHtml, $html);
    }

    /**
     * Used only when a docx has no "Meta Title:" line. With a detected
     * city, builds e.g. "Call Center Service in Karachi" from
     * Config::DEFAULT_TITLE_TEMPLATE / Config::SERVICE_NAME. Without a
     * city, falls back to the document's first line, then the filename.
     */
    private function fallbackTitle(?string $city, ?string $firstLine, string $filename): string
    {
        if ($city !== null) {
            return strtr(Config::DEFAULT_TITLE_TEMPLATE, [
                '{SERVICE_NAME}' => Config::SERVICE_NAME,
                '{CITY}' => $city,
            ]);
        }

        return $firstLine ?? pathinfo($filename, PATHINFO_FILENAME);
    }

    /** Used only when a docx has no "Meta Description:" line. See fallbackTitle(). */
    private function fallbackDescription(?string $city): string
    {
        if ($city !== null) {
            return strtr(Config::DEFAULT_DESCRIPTION_TEMPLATE, [
                '{SERVICE_NAME}' => Config::SERVICE_NAME,
                '{CITY}' => $city,
            ]);
        }

        return '';
    }
}
