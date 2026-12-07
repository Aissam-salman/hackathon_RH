<?php

namespace App\Signing;

use App\Forms\FormSchema;
use App\Models\Dossier;
use App\Models\DossierAttachment;
use App\Models\User;

/** Builds the frozen, self-contained content that signers see and sign. */
final class SnapshotBuilder
{
    /**
     * @return array<string, mixed>
     */
    public static function content(Dossier $dossier, User $validator): array
    {
        $dossier->loadMissing('templateVersion.template', 'requester', 'attachments');
        $data = $dossier->data ?? [];

        $referencedIds = collect(FormSchema::fields($dossier->templateVersion->schema))
            ->where('type', 'file')
            ->flatMap(fn (array $field) => (array) ($data[$field['id']] ?? []))
            ->map(fn ($id) => (int) $id)
            ->all();

        return [
            'dossier' => [
                'id' => $dossier->id,
                'reference' => $dossier->reference,
                'template' => $dossier->templateVersion->template->name,
                'template_version' => $dossier->templateVersion->number,
                'requester' => ['name' => $dossier->requester->name, 'email' => $dossier->requester->email],
                'submitted_at' => $dossier->submitted_at?->toIso8601String(),
            ],
            'schema' => $dossier->templateVersion->schema,
            'data' => $data,
            'attachments' => $dossier->attachments
                ->filter(fn (DossierAttachment $a) => in_array($a->id, $referencedIds, true))
                ->map(fn (DossierAttachment $a) => [
                    'id' => $a->id,
                    'field_id' => $a->field_id,
                    'name' => $a->original_name,
                    'size' => $a->size,
                    'sha256' => $a->sha256,
                ])->values()->all(),
            'validation' => [
                'validator' => ['name' => $validator->name, 'email' => $validator->email],
                'validated_at' => now()->toIso8601String(),
            ],
        ];
    }
}
