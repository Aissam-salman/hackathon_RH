<?php

namespace App\Import;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Psr\Http\Message\StreamInterface;
use RuntimeException;

/**
 * Minimal OpenRouter chat-completions client returning a JSON object constrained by a JSON schema.
 * Only blank templates are ever sent (CDC 8): never filled-in HR data.
 */
class OpenRouterClient
{
    public function model(): string
    {
        $model = config('services.openrouter.model');
        if (! $model) {
            throw new RuntimeException('Aucun modèle LLM configuré (OPENROUTER_MODEL).');
        }

        return $model;
    }

    /** Model for a form of this many characters: the large model above the configured threshold. */
    public function modelFor(int $chars): string
    {
        $large = config('services.openrouter.model_large');
        $threshold = (int) config('services.openrouter.large_from_chars');

        return $large && $threshold > 0 && $chars >= $threshold ? $large : $this->model();
    }

    /** Second-chance model, if one is configured and differs from the model that just failed. */
    public function fallbackFor(string $failed): ?string
    {
        $fallback = config('services.openrouter.fallback');

        return $fallback && $fallback !== $failed ? $fallback : null;
    }

    /**
     * @param  array<string, mixed>  $schema
     * @param  (callable(string $content, int $reasoningChars): void)|null  $onProgress  called while the answer streams in
     * @param  list<string>  $images  PNG or JPEG binaries sent along with the text (form screenshots)
     * @param  string|null  $model  overrides the configured model (size-based routing, fallback)
     * @return array<string, mixed>
     */
    public function json(string $system, string $user, string $schemaName, array $schema, ?callable $onProgress = null, array $images = [], ?string $model = null): array
    {
        $userContent = $images === [] ? $user : [
            ['type' => 'text', 'text' => $user],
            ...array_map(fn (string $png) => [
                'type' => 'image_url',
                'image_url' => ['url' => 'data:'.(str_starts_with($png, "\xFF\xD8") ? 'image/jpeg' : 'image/png').';base64,'.base64_encode($png)],
            ], $images),
        ];

        $key = config('services.openrouter.key');
        if (! $key) {
            throw new RuntimeException('Clé OpenRouter manquante (OPENROUTER_API_KEY).');
        }

        try {
            $response = Http::withToken($key)
                ->acceptJson()
                ->timeout(600)
                ->withOptions(['stream' => $onProgress !== null])
                ->post(rtrim(config('services.openrouter.base_url'), '/').'/chat/completions', [
                    'model' => $model ?? $this->model(),
                    // Large enough for a full form proposal; truncated answers drop fields.
                    'max_tokens' => 32000,
                    // Less hidden "thinking" = fewer tokens and faster answers (OPENROUTER_REASONING: low|medium|high|none).
                    ...$this->reasoning(),
                    'messages' => [
                        ['role' => 'system', 'content' => $system],
                        ['role' => 'user', 'content' => $userContent],
                    ],
                    'stream' => $onProgress !== null,
                    'response_format' => [
                        'type' => 'json_schema',
                        'json_schema' => ['name' => $schemaName, 'strict' => true, 'schema' => $schema],
                    ],
                ]);
        } catch (ConnectionException $e) {
            throw new RuntimeException('Le service LLM est injoignable : '.$e->getMessage(), previous: $e);
        }

        if ($response->failed()) {
            $message = $response->json('error.message') ?? $response->body();
            throw new RuntimeException("Erreur du service LLM ({$response->status()}) : ".mb_substr((string) $message, 0, 300));
        }

        $content = $onProgress !== null
            ? $this->readStream($response->toPsrResponse()->getBody(), $onProgress)
            : $response->json('choices.0.message.content');
        if (! is_string($content) || trim($content) === '') {
            throw new RuntimeException('Réponse vide du service LLM.');
        }

        // Some models wrap JSON in a Markdown fence despite the schema.
        $content = preg_replace('/^\s*```(?:json)?\s*|\s*```\s*$/', '', $content);
        $decoded = json_decode($content, true);

        if (! is_array($decoded)) {
            throw new RuntimeException('La réponse du service LLM n\'est pas un JSON valide.');
        }

        return $decoded;
    }

    /** @return array<string, mixed> */
    private function reasoning(): array
    {
        $effort = config('services.openrouter.reasoning');

        return match ($effort) {
            null, '' => [],
            'none' => ['reasoning' => ['enabled' => false]],
            default => ['reasoning' => ['effort' => $effort, 'exclude' => true]],
        };
    }

    /**
     * Reads an OpenAI-style SSE stream and returns the full message content. Falls back to a
     * plain JSON body (some providers, and test fakes, answer without streaming).
     *
     * @param  callable(string, int): void  $onProgress
     */
    private function readStream(StreamInterface $body, callable $onProgress): string
    {
        $buffer = '';
        $raw = '';
        $content = '';
        $reasoning = 0;
        $lastReport = 0.0;

        while (! $body->eof()) {
            $chunk = $body->read(8192);
            $raw .= $chunk;
            $buffer .= $chunk;

            while (($pos = strpos($buffer, "\n")) !== false) {
                $line = trim(substr($buffer, 0, $pos));
                $buffer = substr($buffer, $pos + 1);

                if (! str_starts_with($line, 'data:')) {
                    continue; // SSE comments (": OPENROUTER PROCESSING") and blank lines
                }

                $data = trim(substr($line, 5));
                if ($data === '[DONE]') {
                    break 2;
                }

                $event = json_decode($data, true);

                if ($event === null) {
                    // A multi-byte character (é, è…) split across two events makes each event
                    // invalid UTF-8: keep the raw bytes so the character is rebuilt once joined.
                    $content .= self::rawField($data, 'content');

                    continue;
                }

                if (isset($event['error'])) {
                    throw new RuntimeException('Erreur du service LLM : '.($event['error']['message'] ?? 'inconnue'));
                }

                $delta = $event['choices'][0]['delta'] ?? [];
                $content .= $delta['content'] ?? '';
                $reasoning += strlen($delta['reasoning'] ?? '');
            }

            if (microtime(true) - $lastReport > 1.0 && mb_check_encoding($content, 'UTF-8')) {
                $onProgress($content, $reasoning);
                $lastReport = microtime(true);
            }
        }

        if ($content === '' && str_starts_with(ltrim($raw), '{')) {
            $json = json_decode($raw, true);
            $content = (string) ($json['choices'][0]['message']['content'] ?? '');
        }

        $onProgress($content, $reasoning);

        // Last resort: never hand invalid UTF-8 to json_decode.
        return mb_check_encoding($content, 'UTF-8') ? $content : mb_convert_encoding($content, 'UTF-8', 'UTF-8');
    }

    /** Extracts a JSON string field byte-for-byte, decoding escapes, without validating UTF-8. */
    private static function rawField(string $json, string $field): string
    {
        if (! preg_match('/"'.$field.'"\s*:\s*"((?:[^"\\\\]|\\\\.)*)"/s', $json, $m)) {
            return '';
        }

        return preg_replace_callback('/\\\\(u[0-9a-fA-F]{4}|.)/s', function (array $e) {
            $c = $e[1];

            return match (true) {
                $c[0] === 'u' => mb_chr(hexdec(substr($c, 1)), 'UTF-8') ?: '',
                $c === 'n' => "\n",
                $c === 't' => "\t",
                $c === 'r' => "\r",
                $c === 'b' => "\x08",
                $c === 'f' => "\f",
                default => $c,
            };
        }, $m[1]);
    }
}
