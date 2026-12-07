<?php

namespace Tests\Feature\Domain;

use App\Import\OpenRouterClient;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OpenRouterStreamTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['services.openrouter.key' => 'k', 'services.openrouter.model' => 'm']);
    }

    private function sse(array $events): string
    {
        return ": OPENROUTER PROCESSING\n\n".implode('', array_map(fn ($e) => "data: {$e}\n\n", $events))."data: [DONE]\n\n";
    }

    public function test_rebuilds_accented_characters_split_across_events(): void
    {
        $e = "\xC3\xA9"; // "é" in UTF-8, split in two invalid halves below
        Http::fake(['openrouter.ai/*' => Http::response($this->sse([
            '{"choices":[{"delta":{"reasoning":"thinking"}}]}',
            '{"choices":[{"delta":{"content":"{\"label\":\"Signature du salari'.$e[0].'"}}]}',
            '{"choices":[{"delta":{"content":"'.$e[1].'\",\"n\":\"\\u00e9t\\u00e9\"}"}}]}',
        ]))]);

        $progress = [];
        $result = app(OpenRouterClient::class)->json('s', 'u', 'x', ['type' => 'object'], function (string $content, int $reasoning) use (&$progress) {
            $progress[] = [$content, $reasoning];
        });

        $this->assertSame(['label' => 'Signature du salarié', 'n' => 'été'], $result);
        $this->assertSame(8, end($progress)[1]);
    }

    public function test_accepts_a_non_streamed_answer(): void
    {
        Http::fake(['openrouter.ai/*' => Http::response(['choices' => [['message' => ['content' => '{"ok":true}']]]])]);

        $this->assertSame(['ok' => true], app(OpenRouterClient::class)->json('s', 'u', 'x', ['type' => 'object'], fn () => null));
    }

    public function test_surfaces_errors_sent_inside_the_stream(): void
    {
        Http::fake(['openrouter.ai/*' => Http::response($this->sse(['{"error":{"message":"Provider overloaded"}}']))]);

        $this->expectExceptionMessage('Provider overloaded');
        app(OpenRouterClient::class)->json('s', 'u', 'x', ['type' => 'object'], fn () => null);
    }
}
