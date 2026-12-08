<?php

namespace App\Import;

use App\Audit\AuditLog;
use App\Enums\TemplateVersionStatus;
use App\Models\FormTemplate;
use App\Models\SourceDocument;
use App\Models\TemplateVersion;
use App\Signing\RoleDirectory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Word document → LLM proposal → draft template versions (CDC 4).
 * Nothing is published here: every proposal lands as a draft for human review.
 */
class TemplateAnalyzer
{
    public function __construct(private OpenRouterClient $llm, private DocxExtractor $extractor, private DocumentRenderer $renderer) {}

    public function analyze(SourceDocument $document): void
    {
        $document->forceFill([
            'status' => 'analyzing', 'error' => null, 'progress' => 2, 'stage' => 'Lecture du document Word',
            'fields_detected' => 0, 'started_at' => now(), 'estimated_seconds' => null,
        ])->save();

        try {
            $text = $document->extracted_html ?? $this->extractor->extract(Storage::disk($document->disk)->path($document->path));
            // Nothing to read: say so instead of paying for an LLM call.
            if (mb_strlen(trim(preg_replace('/\s+/u', ' ', $text))) < 15) {
                throw new InvalidDocument('Le document est vide : aucun texte à analyser.');
            }

            // Page screenshots give the model the visual layout (answer areas, checkbox groups, grids).
            $document->forceFill(['stage' => 'Capture du document'])->save();
            $pages = $this->renderer->render(Storage::disk($document->disk)->path($document->path), $document->original_name);
            foreach ($pages as $i => $png) {
                Storage::disk($document->disk)->put($document->pagePath($i + 1), $png);
            }
            $document->forceFill(['page_count' => count($pages)])->save();
            $llmPages = array_map(fn (string $png) => $this->renderer->forLlm($png), $pages);

            // One LLM call per form detected in the document: shorter, complete answers, never merged.
            $chunks = DocxExtractor::splitForms($text);
            $forms = [];

            $document->forceFill([
                'extracted_html' => $text,
                'progress' => 5,
                'stage' => count($chunks) > 1 ? count($chunks).' formulaires détectés' : 'Document lu',
                'estimated_seconds' => $this->estimateSeconds(mb_strlen($text), count($chunks)),
            ])->save();

            $fieldsBefore = 0;
            $usedModels = [];

            foreach ($chunks as $index => $chunk) {
                // Each form gets an equal share of the 5% → 95% range.
                $from = 5 + 90 * $index / count($chunks);
                $span = 90 / count($chunks);
                $label = count($chunks) > 1 ? 'Formulaire '.($index + 1).'/'.count($chunks)." « {$chunk['title']} » : " : '';
                // A full proposal is roughly 4× the length of the form's text (calibrated on the reference documents).
                $expectedChars = max(3000, mb_strlen($chunk['text']) * 4);

                $onProgress = function (string $content, int $reasoning) use ($document, $from, $span, $label, $expectedChars, $fieldsBefore) {
                    $ratio = min(0.97, mb_strlen($content) / $expectedChars);
                    $document->forceFill([
                        'progress' => (int) round($from + $span * $ratio),
                        'stage' => $label.($content === '' ? ($reasoning > 0 ? "l'IA étudie le document" : "envoi à l'IA") : "l'IA rédige la proposition"),
                        // Only fields carry a "required" key in the proposal schema.
                        'fields_detected' => $fieldsBefore + substr_count($content, '"required"'),
                    ]);
                    // Heartbeat: keep updated_at fresh even while the model thinks silently (see failStale()).
                    $document->isDirty() ? $document->save() : $document->touch();
                };

                $context = count($chunks) > 1
                    ? 'Ce document contient '.count($chunks)." formulaires distincts. Le texte ci-dessous est UNIQUEMENT le formulaire « {$chunk['title']} » : renvoie exactement un formulaire.\n\n"
                    : '';

                $model = $this->llm->modelFor(mb_strlen($chunk['text']));
                $ask = fn (string $model) => $this->llm->json(
                    ProposalSchema::systemPrompt(),
                    $context."Document « {$document->original_name} » :\n\n".$chunk['text'],
                    'hr_form_proposal',
                    ProposalSchema::schema(),
                    $onProgress,
                    $llmPages,
                    $model,
                );

                try {
                    $proposal = $ask($model);
                } catch (\RuntimeException $e) {
                    // One retry on the fallback model, if configured (invalid JSON, provider down…).
                    $fallback = $this->llm->fallbackFor($model);
                    if ($fallback === null) {
                        throw $e;
                    }
                    report($e);
                    $model = $fallback;
                    $proposal = $ask($model);
                }
                $usedModels[] = $model;

                foreach (array_filter($proposal['forms'] ?? [], 'is_array') as $form) {
                    $forms[] = ['form' => $form, 'text' => $chunk['text'], 'model' => $model];
                }
                $fieldsBefore = $document->fresh()->fields_detected;
            }

            $document->forceFill(['progress' => 97, 'stage' => 'Vérifications et création des brouillons'])->save();

            if ($forms === []) {
                throw new \RuntimeException('Le LLM n\'a identifié aucun formulaire dans ce document.');
            }

            DB::transaction(function () use ($document, $forms, $text, $usedModels) {
                foreach ($forms as ['form' => $form, 'text' => $formText, 'model' => $model]) {
                    // Emails are checked against the whole document; coverage against the form's own text.
                    $normalized = (new ProposalNormalizer)->normalize($form, $text, $formText);
                    $normalized = $this->fillFromDirectory($normalized);

                    $template = FormTemplate::create([
                        'name' => $normalized['schema']['title'],
                        'slug' => Str::slug($normalized['schema']['title']).'-'.Str::lower(Str::random(5)),
                        'description' => count($forms) > 1 ? "Formulaire détecté dans « {$document->original_name} » (document à plusieurs formulaires)." : null,
                        'created_by' => $document->uploaded_by,
                    ]);

                    TemplateVersion::create([
                        'form_template_id' => $template->id,
                        'number' => 1,
                        'status' => TemplateVersionStatus::Draft,
                        'schema' => $normalized['schema'],
                        'workflow' => $normalized['workflow'],
                        'analysis' => [
                            'model' => $model,
                            'notes' => $normalized['notes'],
                            'raw' => $form,
                            'form_count' => count($forms),
                        ],
                        'source_document_id' => $document->id,
                        'created_by' => $document->uploaded_by,
                    ]);
                }

                $document->forceFill(['status' => 'done', 'progress' => 100, 'stage' => 'Terminé', 'model' => implode(' + ', array_unique($usedModels)), 'analyzed_at' => now()])->save();
            });

            AuditLog::record('template.analyzed', null, ['type' => 'system'], ['source_document_id' => $document->id, 'forms' => count($forms)]);
        } catch (InvalidDocument $e) {
            $document->forceFill(['status' => 'failed', 'error' => $e->getMessage(), 'stage' => 'Échec'])->save();
        } catch (Throwable $e) {
            report($e);
            $document->forceFill(['status' => 'failed', 'error' => $e->getMessage(), 'stage' => 'Échec'])->save();
        }
    }

    /**
     * Pre-fills steps from the role directory (DRH, DAF, Directeur…): roles rarely change,
     * so HR does not have to pick the same people for every template. Still to be confirmed.
     *
     * @param  array{schema: array<string, mixed>, workflow: array<string, mixed>, notes: list<string>}  $normalized
     * @return array{schema: array<string, mixed>, workflow: array<string, mixed>, notes: list<string>}
     */
    private function fillFromDirectory(array $normalized): array
    {
        $directory = new RoleDirectory;

        foreach ($normalized['workflow']['steps'] as &$step) {
            if (! in_array($step['signer_source'], ['preset', 'designate'], true)) {
                continue;
            }
            $named = $step['signer']['name'] ?? null;
            $contact = $directory->match($step['role_label'], $named);
            if (! $contact) {
                continue;
            }
            $step['signer_source'] = 'preset';
            $step['signer'] = ['name' => $contact->name, 'email' => $contact->email];
            if ($named && mb_strtolower($named) !== mb_strtolower($contact->name)) {
                $normalized['notes'][] = "{$step['role_label']} : le document nomme {$named}, l'annuaire indique {$contact->name}.";
            }
        }
        unset($step);

        return $normalized;
    }

    /**
     * Expected duration, learnt from previous imports with the same model (seconds per 1,000
     * characters of form text), with a conservative default for the first runs.
     */
    private function estimateSeconds(int $chars, int $chunks): int
    {
        $model = rescue(fn () => $this->llm->model(), null, false);

        $rates = SourceDocument::query()
            ->where('status', 'done')
            ->where('model', $model)
            ->whereNotNull('started_at')
            ->whereNotNull('analyzed_at')
            ->latest('analyzed_at')
            ->limit(10)
            ->get()
            ->map(fn (SourceDocument $d) => $d->started_at->diffInSeconds($d->analyzed_at) / max(1, mb_strlen((string) $d->extracted_html) / 1000))
            ->filter(fn ($rate) => $rate > 0);

        $perThousand = $rates->isNotEmpty() ? $rates->avg() : 15;

        return (int) max(20, round($perThousand * $chars / 1000 + 5 * $chunks));
    }
}
