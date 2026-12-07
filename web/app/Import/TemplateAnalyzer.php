<?php

namespace App\Import;

use App\Audit\AuditLog;
use App\Enums\TemplateVersionStatus;
use App\Models\FormTemplate;
use App\Models\SourceDocument;
use App\Models\TemplateVersion;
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
    public function __construct(private OpenRouterClient $llm, private DocxExtractor $extractor) {}

    public function analyze(SourceDocument $document): void
    {
        $document->forceFill(['status' => 'analyzing', 'error' => null])->save();

        try {
            $text = $document->extracted_html ?? $this->extractor->extract(Storage::disk($document->disk)->path($document->path));
            $document->forceFill(['extracted_html' => $text])->save();

            $proposal = $this->llm->json(
                ProposalSchema::systemPrompt(),
                "Document « {$document->original_name} » :\n\n".$text,
                'hr_form_proposal',
                ProposalSchema::schema(),
            );

            $forms = array_values(array_filter($proposal['forms'] ?? [], 'is_array'));
            if ($forms === []) {
                throw new \RuntimeException('Le LLM n\'a identifié aucun formulaire dans ce document.');
            }

            DB::transaction(function () use ($document, $forms, $text) {
                foreach ($forms as $form) {
                    $normalized = (new ProposalNormalizer)->normalize($form, $text);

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
                            'model' => $this->llm->model(),
                            'notes' => $normalized['notes'],
                            'raw' => $form,
                            'form_count' => count($forms),
                        ],
                        'source_document_id' => $document->id,
                        'created_by' => $document->uploaded_by,
                    ]);
                }

                $document->forceFill(['status' => 'done', 'model' => $this->llm->model(), 'analyzed_at' => now()])->save();
            });

            AuditLog::record('template.analyzed', null, ['type' => 'system'], ['source_document_id' => $document->id, 'forms' => count($forms)]);
        } catch (InvalidDocument $e) {
            $document->forceFill(['status' => 'failed', 'error' => $e->getMessage()])->save();
        } catch (Throwable $e) {
            report($e);
            $document->forceFill(['status' => 'failed', 'error' => $e->getMessage()])->save();
        }
    }
}
