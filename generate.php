#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * CLI entry point.
 *
 * Usage:
 *   php generate.php
 *
 * Reads every .docx file in daily-docs/, converts it to a semantic HTML5
 * page, and writes the result into output-html/. See README.md for setup
 * and daily usage instructions.
 */

require __DIR__ . '/vendor/autoload.php';

use App\AiConverter;
use App\Config;
use App\DocumentProcessor;
use App\Logger;

$inputDir = Config::INPUT_DIR;
$outputDir = Config::OUTPUT_DIR;

if (!is_dir($inputDir)) {
    Logger::error("Input folder not found: {$inputDir}");
    exit(1);
}

if (!is_dir($outputDir) && !mkdir($outputDir, 0777, true) && !is_dir($outputDir)) {
    Logger::error("Could not create output folder: {$outputDir}");
    exit(1);
}

$pageTemplate = rtrim(Config::TEMPLATE_DIR, '/\\') . DIRECTORY_SEPARATOR . Config::PAGE_TEMPLATE_FILENAME;
if (!is_file($pageTemplate)) {
    Logger::error("Page template not found: {$pageTemplate} — every file will fail until it's restored.");
}

if (AiConverter::isConfigured()) {
    Logger::info('AI conversion enabled (OpenAI ' . Config::OPENAI_MODEL . ') — falls back to the heuristic engine per-file on any failure.');
} else {
    Logger::warn('AI conversion not active (no OPENAI_API_KEY found, or ENABLE_AI_CONVERSION is off) — running in heuristic-only mode. See README to enable AI mode.');
}

$files = glob(rtrim($inputDir, '/\\') . DIRECTORY_SEPARATOR . '*.docx') ?: [];

if (empty($files)) {
    Logger::warn("No .docx files found in {$inputDir}");
    exit(0);
}

$usedSlugs = [];
$processor = new DocumentProcessor();

$succeeded = 0;
$failed = 0;

foreach ($files as $filepath) {
    $filename = basename($filepath);
    Logger::section("Processing: {$filename}");

    try {
        $result = $processor->process($filepath, $usedSlugs);

        $outputPath = rtrim($outputDir, '/\\') . DIRECTORY_SEPARATOR . $result['outputFilename'];
        file_put_contents($outputPath, $result['html']);

        $c = $result['counts'];
        Logger::info(sprintf(
            'Saved -> %s | headings=%d, paragraphs=%d, list items=%d | mode=%s',
            $result['outputFilename'],
            $c['headings'],
            $c['paragraphs'],
            $c['listitems'],
            $result['mode']
        ));

        $succeeded++;
    } catch (\Throwable $e) {
        // Never let one bad/corrupt file crash the whole batch.
        Logger::error("Failed to process {$filename}: " . $e->getMessage());
        $failed++;
        continue;
    }
}

Logger::section('Done');
Logger::info("Processed successfully: {$succeeded}");
Logger::info("Failed / skipped: {$failed}");
