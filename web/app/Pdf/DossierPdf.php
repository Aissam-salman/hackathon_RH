<?php

namespace App\Pdf;

use App\Enums\StepStatus;
use App\Forms\Condition;
use App\Models\Dossier;
use App\Models\Step;
use Barryvdh\DomPDF\Facade\Pdf;
use RuntimeException;
use Throwable;

/**
 * Final PDF of a signed dossier (CDC 6.4): the validated answers exactly as frozen in the
 * snapshot, plus the signers, their decisions and dates, and the integrity fingerprint.
 * Rendered as HTML, converted to PDF by dompdf.
 */
class DossierPdf
{
    public function html(Dossier $dossier): string
    {
        $snapshot = $dossier->latestSnapshot;
        if (! $snapshot) {
            throw new RuntimeException('Ce dossier n\'a pas de version validée.');
        }

        $content = $snapshot->content;
        $steps = $dossier->steps()->get();
        $attachments = collect($content['attachments'] ?? [])->keyBy('id')->all();

        // Signer answers (e.g. DAF "Prévu au budget") complete the requester's answers.
        $values = [...($content['data'] ?? []), ...$steps->reduce(fn (array $carry, Step $s) => [...$carry, ...($s->decision_data ?? [])], [])];
        $signerRoles = $steps->filter(fn (Step $s) => $s->template_step_id)->mapWithKeys(fn (Step $s) => [$s->template_step_id => $s->role_label])->all();

        $sections = [];
        $visible = [];
        foreach ($content['schema']['sections'] ?? [] as $section) {
            $rows = [];
            foreach ($section['fields'] as $field) {
                if (! Condition::evaluate($field['visible_if'] ?? null, $visible)) {
                    continue;
                }
                $value = $values[$field['id']] ?? null;
                $visible[$field['id']] = $value;
                $rows[] = [
                    'field' => $field,
                    'value' => $value,
                    'text' => ValueFormatter::format($field, $value, $attachments),
                    'signer' => isset($field['filled_by']) ? ($signerRoles[$field['filled_by']] ?? 'un signataire') : null,
                ];
            }
            if ($rows) {
                $sections[] = ['title' => $section['title'], 'rows' => $rows];
            }
        }

        return view('pdf.dossier', [
            'dossier' => $dossier,
            'content' => $content,
            'sections' => $sections,
            'steps' => $steps,
            'snapshot' => $snapshot,
            'intact' => $snapshot->isIntact(),
            'signed' => StepStatus::Signed,
            'logo' => 'data:image/svg+xml;base64,'.base64_encode((string) @file_get_contents(public_path('brand/stelogy-logo-white.svg'))),
        ])->render();
    }

    /** @return string PDF binary, rendered in PHP by dompdf (no browser, no external service). */
    public function render(Dossier $dossier): string
    {
        try {
            return Pdf::loadHTML($this->html($dossier))
                ->setPaper('a4')
                ->setOption(['isRemoteEnabled' => false, 'defaultFont' => 'DejaVu Sans'])
                ->output();
        } catch (Throwable $e) {
            throw new RuntimeException('La génération du PDF a échoué : '.$e->getMessage(), previous: $e);
        }
    }
}
