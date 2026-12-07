<?php

namespace App\Forms;

/**
 * Read-only helpers around the form DSL (see docs/form-dsl.md).
 */
final class FormSchema
{
    public const FIELD_TYPES = ['text', 'textarea', 'email', 'date', 'number', 'money', 'boolean', 'choice', 'table', 'file'];

    public const REQUIRED_STATES = ['required', 'optional', 'unknown'];

    public const CERTAINTIES = ['explicit', 'inferred', 'uncertain'];

    public const STEP_KINDS = ['signature', 'approval'];

    /**
     * Flat list of fields in display order.
     *
     * @param  array<string, mixed>  $schema
     * @return list<array<string, mixed>>
     */
    public static function fields(array $schema): array
    {
        return array_values(array_merge(...array_map(
            fn (array $section) => $section['fields'] ?? [],
            $schema['sections'] ?? [[]],
        )));
    }

    /**
     * Fields filled by the person completing the form (not by a signer).
     *
     * @param  array<string, mixed>  $schema
     * @return list<array<string, mixed>>
     */
    public static function requesterFields(array $schema): array
    {
        return array_values(array_filter(self::fields($schema), fn (array $f) => empty($f['filled_by'])));
    }

    /**
     * Fields a signer completes with their decision (e.g. DAF "Prévu au budget").
     *
     * @param  array<string, mixed>  $schema
     * @return list<array<string, mixed>>
     */
    public static function stepFields(array $schema, ?string $stepId): array
    {
        if ($stepId === null) {
            return [];
        }

        return array_values(array_filter(self::fields($schema), fn (array $f) => ($f['filled_by'] ?? null) === $stepId));
    }

    /**
     * Structural errors: the schema cannot be rendered or validated if any are returned.
     *
     * @param  array<string, mixed>  $schema
     * @return list<string>
     */
    public static function structuralErrors(array $schema): array
    {
        $errors = [];
        $seen = [];

        if (($schema['sections'] ?? []) === []) {
            $errors[] = 'Le formulaire ne contient aucune section.';
        }

        foreach (self::fields($schema) as $field) {
            $id = $field['id'] ?? null;
            $label = $field['label'] ?? $id ?? '?';

            if (! is_string($id) || ! preg_match('/^[a-z][a-z0-9_]*$/', $id)) {
                $errors[] = "Identifiant de champ invalide : « {$label} ».";

                continue;
            }

            if (isset($seen[$id])) {
                $errors[] = "Identifiant de champ en double : {$id}.";
            }

            if (! in_array($field['type'] ?? null, self::FIELD_TYPES, true)) {
                $errors[] = "Type inconnu pour le champ {$id}.";
            }

            if (! in_array($field['required'] ?? null, self::REQUIRED_STATES, true)) {
                $errors[] = "État obligatoire invalide pour le champ {$id}.";
            }

            if (($field['type'] ?? null) === 'choice' && ($field['options'] ?? []) === []) {
                $errors[] = "Le choix {$id} n'a aucune option.";
            }

            if (($field['type'] ?? null) === 'table' && ($field['columns'] ?? []) === []) {
                $errors[] = "Le tableau {$id} n'a aucune colonne.";
            }

            // Conditions may only reference fields declared earlier: keeps evaluation single-pass and acyclic.
            foreach (Condition::referencedFields($field['visible_if'] ?? null) as $ref) {
                if (! isset($seen[$ref])) {
                    $errors[] = "La condition du champ {$id} référence « {$ref} », qui n'est pas déclaré avant lui.";
                }
            }

            $seen[$id] = true;
        }

        return $errors;
    }

    /**
     * Human decisions still required before publication (CDC 4.3): nothing uncertain is published silently.
     *
     * @param  array<string, mixed>  $schema
     * @param  array<string, mixed>  $workflow
     * @return list<string>
     */
    public static function publicationBlockers(array $schema, array $workflow): array
    {
        $blockers = self::structuralErrors($schema);

        // Fields are decided by the analysis and not reviewed one by one (HR decision):
        // only the structure and the signing circuit (who signs, in which order, at which address) block publication.

        $steps = $workflow['steps'] ?? [];
        $stepIds = array_column($steps, 'id');
        $signerFieldIds = [];

        foreach (self::fields($schema) as $field) {
            if (! empty($field['filled_by'])) {
                $signerFieldIds[] = $field['id'];
                if (! in_array($field['filled_by'], $stepIds, true)) {
                    $blockers[] = "« {$field['label']} » doit être rempli par une étape qui n'existe plus dans le circuit.";
                }
            }
        }

        // The requester cannot see signer fields, so their answers cannot drive what the requester sees.
        foreach (self::requesterFields($schema) as $field) {
            if (array_intersect(Condition::referencedFields($field['visible_if'] ?? null), $signerFieldIds)) {
                $blockers[] = "« {$field['label']} » dépend d'une réponse donnée à la signature : retirez cette condition.";
            }
        }

        if ($steps === []) {
            $blockers[] = 'Le circuit ne contient aucune étape.';
        }

        foreach ($steps as $i => $step) {
            $label = $step['role_label'] ?? 'Étape '.($i + 1);

            if (! in_array($step['kind'] ?? null, self::STEP_KINDS, true)) {
                $blockers[] = "{$label} : préciser s'il s'agit d'une signature ou d'une validation.";
            }

            if (! ($step['confirmed'] ?? false)) {
                $blockers[] = "{$label} : étape, ordre et destinataire à confirmer.";
            }

            if (($step['signer_source'] ?? 'preset') === 'preset' && ! filter_var($step['signer']['email'] ?? null, FILTER_VALIDATE_EMAIL)) {
                $blockers[] = "{$label} : adresse e-mail du signataire manquante ou invalide.";
            }
        }

        return $blockers;
    }
}
