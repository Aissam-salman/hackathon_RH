<?php

namespace App\Console\Commands;

use App\Import\DocumentRenderer;
use App\Import\DocxExtractor;
use App\Import\ProposalNormalizer;
use App\Import\ProposalSchema;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Runs the real Word-analysis prompt (text + page screenshots, strict JSON schema) against
 * several OpenRouter models and records latency, tokens, cost and the proposal itself.
 * With --reference, scores every model's proposals against that model's (field recall,
 * type agreement, signature steps). Paid calls: run it deliberately.
 */
class BenchmarkModels extends Command
{
    protected $signature = 'llm:benchmark
        {--models= : Comma-separated OpenRouter model ids}
        {--fixtures=tests/fixtures/docx : Directory of .docx files}
        {--only= : Comma-separated substrings of fixture names to keep}
        {--out=storage/app/benchmark : Output directory}
        {--reference= : Score saved runs against this model instead of calling the API}
        {--budget=3 : Stop when the spend of this run reaches this many USD}';

    protected $description = 'Benchmark OpenRouter models on the Word form analysis (paid calls)';

    public function handle(DocxExtractor $extractor, DocumentRenderer $renderer): int
    {
        $out = base_path($this->option('out'));
        @mkdir($out, 0775, true);

        if ($reference = $this->option('reference')) {
            return $this->score($out, $reference);
        }

        $models = array_filter(array_map('trim', explode(',', (string) $this->option('models'))));
        if ($models === []) {
            $this->error('--models is required');

            return self::FAILURE;
        }

        $files = glob(base_path($this->option('fixtures')).'/*.docx') ?: [];
        if ($only = $this->option('only')) {
            $keep = array_map('trim', explode(',', $only));
            $files = array_values(array_filter($files, fn ($f) => collect($keep)->contains(fn ($k) => str_contains(basename($f), $k))));
        }

        $spent = 0.0;
        $budget = (float) $this->option('budget');

        foreach ($files as $file) {
            $name = pathinfo($file, PATHINFO_FILENAME);
            $text = $extractor->extract($file);
            $pages = $this->pages($renderer, $file, "{$out}/pages/{$name}");
            $chunks = DocxExtractor::splitForms($text);
            $this->line(sprintf('%s: %d chars, %d form(s), %d page(s)', $name, mb_strlen($text), count($chunks), count($pages)));

            foreach ($models as $model) {
                if ($spent >= $budget) {
                    $this->warn("Budget reached ({$spent} USD): stopping.");
                    break 2;
                }
                $run = ['model' => $model, 'fixture' => $name, 'chars' => mb_strlen($text), 'chunks' => count($chunks), 'pages' => count($pages),
                    'seconds' => 0.0, 'prompt_tokens' => 0, 'completion_tokens' => 0, 'cost' => 0.0, 'ok' => true, 'error' => null, 'forms' => []];

                foreach ($chunks as $chunk) {
                    $context = count($chunks) > 1
                        ? 'Ce document contient '.count($chunks)." formulaires distincts. Le texte ci-dessous est UNIQUEMENT le formulaire « {$chunk['title']} » : renvoie exactement un formulaire.\n\n"
                        : '';
                    try {
                        [$proposal, $usage, $seconds] = $this->askModel($model, $context.'Document « '.basename($file)." » :\n\n".$chunk['text'], $pages);
                        $run['seconds'] += $seconds;
                        $run['prompt_tokens'] += (int) ($usage['prompt_tokens'] ?? 0);
                        $run['completion_tokens'] += (int) ($usage['completion_tokens'] ?? 0);
                        $run['cost'] += (float) ($usage['cost'] ?? 0);
                        foreach (array_filter($proposal['forms'] ?? [], 'is_array') as $form) {
                            // Same post-processing as production: a proposal it rejects is a failure.
                            (new ProposalNormalizer)->normalize($form, $text, $chunk['text']);
                            $run['forms'][] = $form;
                        }
                    } catch (Throwable $e) {
                        $run['ok'] = false;
                        $run['error'] = mb_substr($e->getMessage(), 0, 300);
                    }
                }

                $spent += $run['cost'];
                file_put_contents("{$out}/".self::slug($model)."__{$name}.json", json_encode($run, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
                $this->line(sprintf('  %-40s %6.1fs %6d→%-6d $%.4f %s', $model, $run['seconds'], $run['prompt_tokens'], $run['completion_tokens'], $run['cost'],
                    $run['ok'] ? count($run['forms']).' form(s), '.self::fieldCount($run['forms']).' fields' : 'FAILED: '.$run['error']));
            }
        }

        $this->info(sprintf('Spent this run: $%.4f', $spent));

        return self::SUCCESS;
    }

    /**
     * Mirrors OpenRouterClient::json (same prompt, schema, images, reasoning) without streaming,
     * so the response carries usage and cost.
     *
     * @param  list<string>  $pages
     * @return array{0: array<string, mixed>, 1: array<string, mixed>, 2: float}
     */
    private function askModel(string $model, string $user, array $pages): array
    {
        $content = $pages === [] ? $user : [
            ['type' => 'text', 'text' => $user],
            ...array_map(fn ($png) => ['type' => 'image_url', 'image_url' => ['url' => 'data:image/png;base64,'.base64_encode($png)]], $pages),
        ];
        $effort = config('services.openrouter.reasoning');

        $start = microtime(true);
        $response = Http::withToken(config('services.openrouter.key'))->acceptJson()->timeout(600)
            ->post(rtrim(config('services.openrouter.base_url'), '/').'/chat/completions', [
                'model' => $model,
                'max_tokens' => 32000,
                ...match ($effort) {
                    null, '' => [],
                    'none' => ['reasoning' => ['enabled' => false]],
                    default => ['reasoning' => ['effort' => $effort, 'exclude' => true]],
                },
                'usage' => ['include' => true],
                'messages' => [
                    ['role' => 'system', 'content' => ProposalSchema::systemPrompt()],
                    ['role' => 'user', 'content' => $content],
                ],
                'response_format' => ['type' => 'json_schema', 'json_schema' => ['name' => 'hr_form_proposal', 'strict' => true, 'schema' => ProposalSchema::schema()]],
            ]);
        $seconds = microtime(true) - $start;

        if ($response->failed()) {
            throw new \RuntimeException("HTTP {$response->status()}: ".($response->json('error.message') ?? mb_substr($response->body(), 0, 200)));
        }
        $text = (string) $response->json('choices.0.message.content');
        $decoded = json_decode((string) preg_replace('/^\s*```(?:json)?\s*|\s*```\s*$/', '', $text), true);
        if (! is_array($decoded)) {
            throw new \RuntimeException('Invalid JSON (finish: '.$response->json('choices.0.finish_reason').')');
        }

        return [$decoded, (array) $response->json('usage'), $seconds];
    }

    /**
     * Page screenshots, rendered once and cached so every model sees the same images
     * (parallel runs would otherwise start several LibreOffice instances at once).
     *
     * @return list<string>
     */
    private function pages(DocumentRenderer $renderer, string $file, string $cache): array
    {
        $cached = glob("{$cache}-*.png") ?: [];
        if ($cached !== []) {
            natsort($cached);

            return array_values(array_map('file_get_contents', $cached));
        }
        if (! $renderer->available()) {
            return [];
        }
        @mkdir(dirname($cache), 0775, true);
        $pages = array_map(fn ($png) => $renderer->forLlm($png), $renderer->render($file, basename($file)));
        foreach ($pages as $i => $png) {
            file_put_contents("{$cache}-".($i + 1).'.png', $png);
        }

        return $pages;
    }

    /** Scores each saved run against the reference model's run on the same fixture. */
    private function score(string $out, string $reference): int
    {
        $runs = collect(glob("{$out}/*.json") ?: [])->map(fn ($f) => json_decode((string) file_get_contents($f), true))->filter(fn ($r) => isset($r['model']));
        $rows = [];

        foreach ($runs->groupBy('fixture') as $fixture => $group) {
            $ref = $group->firstWhere('model', $reference);
            if (! $ref || ! $ref['ok']) {
                continue;
            }
            $refFields = self::fields($ref['forms']);
            $refSteps = self::steps($ref['forms']);

            foreach ($group as $run) {
                $fields = self::fields($run['forms']);
                $matched = 0;
                $typed = 0;
                foreach ($refFields as $rf) {
                    $best = null;
                    $bestScore = 0.0;
                    foreach ($fields as $i => $f) {
                        similar_text($rf['label'], $f['label'], $pct);
                        if ($pct > $bestScore) {
                            [$best, $bestScore] = [$i, $pct];
                        }
                    }
                    if ($best !== null && $bestScore >= 75) {
                        $matched++;
                        $typed += (int) ($fields[$best]['type'] === $rf['type']);
                        unset($fields[$best]);
                    }
                }
                $recall = $refFields ? $matched / count($refFields) : 0;
                $precision = $matched / max(1, count(self::fields($run['forms'])));
                $typeAgree = $matched ? $typed / $matched : 0;
                $steps = self::steps($run['forms']);
                $stepScore = $refSteps ? self::fuzzyMatches($refSteps, $steps) / max(count($refSteps), count($steps)) : (int) ($steps === []);
                $formsOk = count($run['forms']) === count($ref['forms']);
                $score = $run['ok'] ? round(100 * (0.4 * $recall + 0.15 * $precision + 0.2 * $typeAgree + 0.2 * $stepScore + 0.05 * (int) $formsOk)) : 0;

                $rows[] = [$fixture, $run['model'], sprintf('%.1f', $run['seconds']), sprintf('%.4f', $run['cost']), count(self::fields($run['forms'])).'/'.count($refFields),
                    sprintf('%d%%', 100 * $recall), sprintf('%d%%', 100 * $typeAgree), count($steps).'/'.count($refSteps).sprintf(' (%d%%)', 100 * $stepScore), $run['ok'] ? $score : 'FAIL'];
            }
        }

        $this->table(['fixture', 'model', 's', '$', 'fields', 'recall', 'types', 'steps', 'score'], $rows);
        file_put_contents("{$out}/scores.json", json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        return self::SUCCESS;
    }

    /** @return list<array{label: string, type: string}> */
    private static function fields(array $forms): array
    {
        $list = [];
        foreach ($forms as $form) {
            foreach ($form['sections'] ?? [] as $section) {
                foreach ($section['fields'] ?? [] as $field) {
                    $list[] = ['label' => self::norm((string) ($field['label'] ?? '')), 'type' => (string) ($field['type'] ?? '')];
                }
            }
        }

        return $list;
    }

    /** @return list<string> normalized signer roles */
    private static function steps(array $forms): array
    {
        return collect($forms)->flatMap(fn ($f) => $f['steps'] ?? [])->map(fn ($s) => self::norm((string) ($s['role_label'] ?? '')))->values()->all();
    }

    /** Number of reference labels that find a distinct close match (≥ 70 % similar) in the candidates. */
    private static function fuzzyMatches(array $reference, array $candidates): int
    {
        $count = 0;
        foreach ($reference as $label) {
            foreach ($candidates as $i => $candidate) {
                similar_text($label, $candidate, $pct);
                // "validation directeur" and "directeur" are the same signer.
                if ($pct >= 70 || ($label !== '' && $candidate !== '' && (str_contains($candidate, $label) || str_contains($label, $candidate)))) {
                    $count++;
                    unset($candidates[$i]);
                    break;
                }
            }
        }

        return $count;
    }

    private static function fieldCount(array $forms): int
    {
        return count(self::fields($forms));
    }

    private static function norm(string $s): string
    {
        $s = mb_strtolower(trim($s));
        $s = (string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);

        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $s));
    }

    private static function slug(string $model): string
    {
        return str_replace(['/', ':'], '_', $model);
    }
}
