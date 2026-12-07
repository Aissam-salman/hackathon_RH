<?php

namespace App\Import;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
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

    /**
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    public function json(string $system, string $user, string $schemaName, array $schema): array
    {
        $key = config('services.openrouter.key');
        if (! $key) {
            throw new RuntimeException('Clé OpenRouter manquante (OPENROUTER_API_KEY).');
        }

        try {
            $response = Http::withToken($key)
                ->acceptJson()
                ->timeout(240)
                ->post(rtrim(config('services.openrouter.base_url'), '/').'/chat/completions', [
                    'model' => $this->model(),
                    'messages' => [
                        ['role' => 'system', 'content' => $system],
                        ['role' => 'user', 'content' => $user],
                    ],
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

        $content = $response->json('choices.0.message.content');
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
}
