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

        foreach (self::fields($schema) as $field) {
            $label = $field['label'] ?? $field['id'] ?? '?';

            if (($field['required'] ?? null) === 'unknown') {
                $blockers[] = "« {$label} » : préciser s'il est obligatoire ou facultatif.";
            }

            if (($field['type'] ?? null) === 'choice' && ! is_bool($field['multiple'] ?? null)) {
                $blockers[] = "« {$label} » : préciser si le choix est unique ou multiple.";
            }

            if (($field['certainty'] ?? null) === 'uncertain' && ! ($field['confirmed'] ?? false)) {
                $blockers[] = "« {$label} » : élément incertain à confirmer.";
            }
        }

        $steps = $workflow['steps'] ?? [];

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
