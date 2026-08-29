<?php
/**
 * AI provider integration.
 *
 * Talks to any OpenAI-compatible Chat Completions API (configured via
 * AI_API_URL / AI_API_KEY / AI_MODEL in .env) and an OpenAI-compatible
 * Images API for image generation.
 *
 * The API key is only ever used server-side and is never sent to the browser.
 */

require_once __DIR__ . '/../config/config.php';

class AIService
{
    const MAX_CONTEXT_MESSAGES = 20;      // most recent messages sent verbatim
    const SUMMARIZE_AFTER = 30;           // when a conversation exceeds this many messages, summarize the rest

    public static function isConfigured(): bool
    {
        return AI_API_URL !== '' && AI_API_KEY !== '';
    }

    /**
     * Build the message array to send to the AI, given the full DB history.
     * Keeps the most recent messages verbatim and compresses older ones into
     * a single "conversation summary" system message so we never send
     * unbounded history.
     */
    public static function buildContext(array $dbMessages, ?string $existingSummary = null): array
    {
        $systemPrompt = [
            'role' => 'system',
            'content' => "You are a helpful, accurate AI assistant embedded in a chat application. " .
                "Format responses in Markdown. Use LaTeX ($...$ for inline, $$...$$ for block) for math. " .
                "Use fenced code blocks with language tags for code. Be concise but thorough.",
        ];

        $messages = [$systemPrompt];

        if ($existingSummary) {
            $messages[] = [
                'role' => 'system',
                'content' => "Summary of earlier conversation (for context): " . $existingSummary,
            ];
        }

        $recent = array_slice($dbMessages, -self::MAX_CONTEXT_MESSAGES);

        foreach ($recent as $msg) {
            $role = $msg['role'] === 'assistant' ? 'assistant' : 'user';

            if (!empty($msg['image_url']) && AI_VISION_ENABLED) {
                $messages[] = [
                    'role' => $role,
                    'content' => [
                        ['type' => 'text', 'text' => $msg['content']],
                        ['type' => 'image_url', 'image_url' => ['url' => $msg['image_url']]],
                    ],
                ];
            } else {
                $messages[] = ['role' => $role, 'content' => $msg['content']];
            }
        }

        return $messages;
    }

    /**
     * Summarize older messages so long conversations stay within context limits.
     * Returns a short text summary, or null on failure.
     */
    public static function summarizeMessages(array $messages): ?string
    {
        if (empty($messages) || !self::isConfigured()) {
            return null;
        }

        $transcript = '';
        foreach ($messages as $m) {
            $transcript .= strtoupper($m['role']) . ': ' . mb_substr($m['content'], 0, 500) . "\n";
        }

        $payload = [
            'model' => AI_MODEL,
            'messages' => [
                ['role' => 'system', 'content' => 'Summarize the following conversation in 3-5 sentences, preserving key facts, decisions, and context that would matter for continuing the conversation.'],
                ['role' => 'user', 'content' => $transcript],
            ],
            'max_tokens' => 300,
            'temperature' => 0.3,
        ];

        $response = self::callChatAPI($payload);
        return $response['choices'][0]['message']['content'] ?? null;
    }

    /**
     * Non-streaming chat call. Returns the assistant's text or throws.
     */
    public static function chat(array $messages): string
    {
        $payload = [
            'model' => AI_MODEL,
            'messages' => $messages,
            'max_tokens' => AI_MAX_TOKENS,
            'temperature' => AI_TEMPERATURE,
        ];
        $response = self::callChatAPI($payload);
        return $response['choices'][0]['message']['content'] ?? '';
    }

    private static function callChatAPI(array $payload): array
    {
        $ch = curl_init(AI_API_URL);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . AI_API_KEY,
            ],
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_TIMEOUT => 60,
        ]);
        $raw = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($raw === false || $httpCode >= 400) {
            error_log("AI API error (HTTP $httpCode): " . ($err ?: $raw));
            throw new RuntimeException('AI service is temporarily unavailable.');
        }

        $data = json_decode($raw, true);
        if (!is_array($data)) {
            throw new RuntimeException('AI service returned an unexpected response.');
        }
        return $data;
    }

    /**
     * Streaming chat call using Server-Sent Events. Echoes chunks directly
     * to the browser as they arrive. Caller must have already sent
     * "Content-Type: text/event-stream" headers.
     *
     * Returns the full assembled response text once streaming completes.
     */
    public static function chatStream(array $messages): string
    {
        $payload = [
            'model' => AI_MODEL,
            'messages' => $messages,
            'max_tokens' => AI_MAX_TOKENS,
            'temperature' => AI_TEMPERATURE,
            'stream' => true,
        ];

        $fullText = '';

        $ch = curl_init(AI_API_URL);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . AI_API_KEY,
            ],
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_TIMEOUT => 120,
            CURLOPT_WRITEFUNCTION => function ($curlHandle, $chunk) use (&$fullText) {
                // Provider streams are newline-delimited "data: {...}" SSE lines
                foreach (explode("\n", $chunk) as $line) {
                    $line = trim($line);
                    if ($line === '' || !str_starts_with($line, 'data:')) {
                        continue;
                    }
                    $data = trim(substr($line, 5));
                    if ($data === '[DONE]') {
                        continue;
                    }
                    $json = json_decode($data, true);
                    $delta = $json['choices'][0]['delta']['content'] ?? '';
                    if ($delta !== '') {
                        $fullText .= $delta;
                        echo "data: " . json_encode(['delta' => $delta]) . "\n\n";
                        if (ob_get_level() > 0) {
                            @ob_flush();
                        }
                        @flush();
                    }
                }
                if (connection_aborted()) {
                    return 0; // aborting the transfer stops generation server-side too
                }
                return strlen($chunk);
            },
        ]);

        $ok = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($fullText === '' && ($ok === false || $httpCode >= 400)) {
            echo "data: " . json_encode(['error' => 'AI service is temporarily unavailable.']) . "\n\n";
            if (ob_get_level() > 0) { @ob_flush(); }
            @flush();
        }

        echo "data: [DONE]\n\n";
        if (ob_get_level() > 0) { @ob_flush(); }
        @flush();

        return $fullText;
    }

    /**
     * Generate an image. Returns the image URL (remote or base64 data URI).
     */
    public static function generateImage(string $prompt): string
    {
        if (IMAGE_API_URL === '' || IMAGE_API_KEY === '') {
            throw new RuntimeException('Image generation is not configured yet.');
        }

        $payload = [
            'model' => IMAGE_MODEL,
            'prompt' => $prompt,
            'size' => IMAGE_SIZE,
            'n' => 1,
        ];

        $ch = curl_init(IMAGE_API_URL);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . IMAGE_API_KEY,
            ],
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_TIMEOUT => 90,
        ]);
        $raw = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false || $httpCode >= 400) {
            error_log("Image API error (HTTP $httpCode): " . $raw);
            throw new RuntimeException('Image generation service is temporarily unavailable.');
        }

        $data = json_decode($raw, true);
        if (!empty($data['data'][0]['url'])) {
            return $data['data'][0]['url'];
        }
        if (!empty($data['data'][0]['b64_json'])) {
            return 'data:image/png;base64,' . $data['data'][0]['b64_json'];
        }
        throw new RuntimeException('Image generation returned an unexpected response.');
    }

    /**
     * Extract readable text from an uploaded document so it can be included
     * in the AI's context. Fully supported for plain text and CSV files.
     * PDF/DOCX are not parsed here (that needs an extra library such as
     * smalot/pdfparser or phpoffice/phpword, which are not bundled by
     * default) — for those we tell the model the file name only and ask
     * the user to paste the relevant text if deep analysis is needed.
     */
    public static function extractTextFromFile(string $absolutePath, string $ext): string
    {
        $ext = strtolower($ext);
        if (!file_exists($absolutePath)) {
            return '';
        }

        if ($ext === 'txt') {
            return mb_substr(file_get_contents($absolutePath), 0, 12000);
        }

        if ($ext === 'csv') {
            $rows = [];
            if (($handle = fopen($absolutePath, 'r')) !== false) {
                $count = 0;
                while (($data = fgetcsv($handle)) !== false && $count < 200) {
                    $rows[] = implode(', ', $data);
                    $count++;
                }
                fclose($handle);
            }
            return mb_substr(implode("\n", $rows), 0, 12000);
        }

        // PDF / DOCX: not parsed in this build.
        return '';
    }

    /**
     * Very simple heuristic to detect an image-generation request typed in
     * normal chat (e.g. "draw a cat", "generate an image of..."). The
     * frontend also offers an explicit "Image" mode toggle which is the
     * more reliable path.
     */
    public static function looksLikeImageRequest(string $text): bool
    {
        $text = mb_strtolower($text);
        $triggers = ['generate an image', 'create an image', 'draw a', 'draw me', 'generate a picture', 'create a picture of', 'paint a picture of'];
        foreach ($triggers as $t) {
            if (str_contains($text, $t)) return true;
        }
        return false;
    }
}
