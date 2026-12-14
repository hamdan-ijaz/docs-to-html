<?php

declare(strict_types=1);

namespace App;

/**
 * Sends a docx's plain-text content to OpenAI and asks it to structure
 * that content into semantic HTML (h1/h2/h3/p/ul/li) directly — this is
 * the "understands any messy real-world document" path, for when the
 * source docs come from people whose formatting habits are unpredictable
 * and the fixed heuristic rules (HeuristicClassifier) can't be tuned for
 * every case in advance.
 *
 * Every public entry point here is designed to fail soft: on a missing
 * key, no internet, an API error, or a malformed response, convert()
 * returns null and DocumentProcessor falls back to the heuristic engine
 * for that file — a docx never fails to produce output just because AI
 * conversion didn't work.
 */
final class AiConverter
{
    /** True if AI conversion is enabled and an API key is available. */
    public static function isConfigured(): bool
    {
        return Config::ENABLE_AI_CONVERSION
            && function_exists('curl_init')
            && self::apiKey() !== null;
    }

    /**
     * Converts $plainText (the docx's content, one line per paragraph,
     * **word** marking bold runs) into an HTML fragment, or null on any
     * failure. Never throws.
     */
    public static function convert(string $plainText): ?string
    {
        $apiKey = self::apiKey();
        if ($apiKey === null || trim($plainText) === '') {
            return null;
        }

        $payload = json_encode([
            'model' => Config::OPENAI_MODEL,
            'temperature' => 0,
            'max_tokens' => Config::OPENAI_MAX_TOKENS,
            'messages' => [
                ['role' => 'system', 'content' => self::systemPrompt()],
                ['role' => 'user', 'content' => $plainText],
            ],
        ], JSON_UNESCAPED_UNICODE);

        if ($payload === false) {
            return null;
        }

        $response = self::callApi($apiKey, $payload);
        if ($response === null) {
            return null;
        }

        $data = json_decode($response, true);
        $html = $data['choices'][0]['message']['content'] ?? null;
        if (!is_string($html) || trim($html) === '') {
            return null;
        }

        $html = self::stripCodeFences($html);
        $html = Utils::sanitizeAiHtml($html);

        return $html !== '' ? $html : null;
    }

    private static function callApi(string $apiKey, string $payload): ?string
    {
        $ch = curl_init(Config::OPENAI_API_URL);
        if ($ch === false) {
            return null;
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $apiKey,
            ],
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_TIMEOUT => Config::AI_TIMEOUT_SECONDS,
        ]);

        $response = curl_exec($ch);
        $errorNo = curl_errno($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($errorNo !== 0 || $response === false || $httpCode !== 200 || !is_string($response)) {
            return null;
        }

        return $response;
    }

    /**
     * Prefers the OPENAI_API_KEY environment variable; falls back to a
     * ".env" file in the project root (OPENAI_API_KEY=...) since asking a
     * non-technical client to set a persistent system environment
     * variable is a common support headache — see README.
     */
    private static function apiKey(): ?string
    {
        $key = getenv(Config::OPENAI_API_KEY_ENV_VAR);
        if (is_string($key) && trim($key) !== '') {
            return trim($key);
        }

        $envFile = rtrim(Config::PROJECT_ROOT, '/\\') . DIRECTORY_SEPARATOR . '.env';
        if (!is_file($envFile)) {
            return null;
        }

        $lines = @file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            if (preg_match('/^' . preg_quote(Config::OPENAI_API_KEY_ENV_VAR, '/') . '\s*=\s*(.+)$/', $line, $m)) {
                $value = trim($m[1], " \t\"'");
                if ($value !== '') {
                    return $value;
                }
            }
        }

        return null;
    }

    /** Removes ```html ... ``` code-fence wrapping some models add despite instructions not to. */
    private static function stripCodeFences(string $html): string
    {
        $html = trim($html);
        $html = preg_replace('/^```(?:html)?\s*/i', '', $html) ?? $html;
        $html = preg_replace('/```\s*$/', '', $html) ?? $html;
        return trim($html);
    }

    private static function systemPrompt(): string
    {
        return <<<PROMPT
You convert raw text extracted from a Word document into a clean semantic HTML fragment.

Rules:
- Use ONLY these tags: h1, h2, h3, p, ul, li, strong, em.
- NEVER use <ol> — represent every list, including numbered ones, as <ul><li>...</li></ul>.
- Use exactly one <h1> for the page's main title.
- Use <h2> for major sections and <h3> for sub-sections (e.g. each FAQ question is its own <h3>, its answer is a <p>).
- The input may mark bold text as **word** — convert that to <strong>word</strong>. Do not invent new bold text.
- Group related list-like lines into a single <ul>, even if the source has no "-"/"1."/bullet marker at all (e.g. a run of short "Name - description" lines after an intro ending in ":").
- Preserve the original wording exactly. Do not summarize, rewrite, translate, or add content that isn't in the input.
- Output ONLY the HTML fragment — no <html>/<head>/<body>/<!DOCTYPE>, no markdown code fences, no commentary before or after it.
PROMPT;
    }
}
