<?php

namespace App\Pdf;

use App\Enums\StepStatus;
use App\Forms\Condition;
use App\Models\Dossier;
use App\Models\Step;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Final PDF of a signed dossier (CDC 6.4): the validated answers exactly as frozen in the
 * snapshot, plus the signers, their decisions and dates, and the integrity fingerprint.
 * Rendered as HTML, converted by Gotenberg (Chromium).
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

    /** @return string PDF binary */
    public function render(Dossier $dossier): string
    {
        $url = config('services.gotenberg.url');
        if (! $url) {
            throw new RuntimeException('Le service de génération PDF n\'est pas configuré (GOTENBERG_URL).');
        }

        $response = Http::timeout(60)
            ->attach('files', $this->html($dossier), 'index.html')
            ->post(rtrim($url, '/').'/forms/chromium/convert/html', [
                'paperWidth' => '8.27',
                'paperHeight' => '11.7',
                'marginTop' => '0.5',
                'marginBottom' => '0.6',
                'marginLeft' => '0.5',
                'marginRight' => '0.5',
                'printBackground' => 'true',
            ]);

        if ($response->failed()) {
            throw new RuntimeException('La génération du PDF a échoué ('.$response->status().').');
        }

        return $response->body();
    }
}
