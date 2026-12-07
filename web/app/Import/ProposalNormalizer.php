<?php

namespace App\Import;

use App\Forms\FormSchema;
use Illuminate\Support\Str;

/**
 * Converts an LLM proposal into the form DSL and enforces the CDC guardrails:
 * nothing is confirmed, unclear points stay undetermined, and no email address
 * survives unless it literally appears in the source document.
 */
final class ProposalNormalizer
{
    /** @var list<string> */
    private array $notes = [];

    /**
     * @param  array<string, mixed>  $form  one entry of the LLM "forms" array
     * @return array{schema: array<string, mixed>, workflow: array<string, mixed>, notes: list<string>}
     */
    public function normalize(array $form, string $sourceText, ?string $formText = null): array
    {
        $this->notes = array_values(array_filter($form['notes'] ?? [], 'is_string'));
        $usedIds = [];
        $declared = [];
        $sections = [];

        foreach ($form['sections'] ?? [] as $i => $section) {
            $fields = [];

            foreach ($section['fields'] ?? [] as $field) {
                $normalized = $this->field($field, $usedIds, $declared);
                $fields[] = $normalized;
                $declared[$normalized['id']] = $normalized;
            }

            if ($fields) {
                $sections[] = [
                    'id' => $this->uniqueId($section['id'] ?? $section['title'] ?? 'section', $usedIds, 'section_'.($i + 1)),
                    'title' => trim($section['title'] ?? '') ?: 'Section '.($i + 1),
                    'fields' => $fields,
                ];
            }
        }

        $this->checkCoverage(count($declared), $formText ?? $sourceText);

        $steps = [];
        $stepIds = [];
        $stepIdMap = [];
        foreach ($form['steps'] ?? [] as $step) {
            $normalized = $this->step($step, $stepIds, $sourceText);
            $stepIdMap[$step['id'] ?? $normalized['id']] = $normalized['id'];
            $steps[] = $normalized;
        }

        // Fields answered by a signer point to the (renamed) step id; unknown steps fall back to the requester.
        foreach ($sections as &$section) {
            foreach ($section['fields'] as &$field) {
                $raw = $field['filled_by'] ?? null;
                unset($field['filled_by']);
                if ($raw !== null && isset($stepIdMap[$raw])) {
                    $field['filled_by'] = $stepIdMap[$raw];
                } elseif ($raw !== null) {
                    $this->notes[] = "« {$field['label']} » : l'étape qui doit le remplir est introuvable, il sera rempli par le demandeur.";
                }
            }
            unset($field);
        }
        unset($section);

        return [
            'schema' => ['version' => 1, 'title' => trim($form['title'] ?? '') ?: 'Formulaire importé', 'sections' => $sections],
            'workflow' => ['steps' => $steps],
            'notes' => array_values(array_unique($this->notes)),
        ];
    }

    /**
     * @param  array<string, mixed>  $field
     * @param  array<string, true>  $usedIds
     * @param  array<string, array<string, mixed>>  $declared
     * @return array<string, mixed>
     */
    private function field(array $field, array &$usedIds, array $declared): array
    {
        $type = in_array($field['type'] ?? null, FormSchema::FIELD_TYPES, true) ? $field['type'] : 'text';
        $label = trim($field['label'] ?? '') ?: 'Champ sans libellé';

        // The model decides required/optional itself (fields are not reviewed one by one).
        $required = $field['required'] ?? false;
        $required = match (true) {
            is_bool($required) => $required ? 'required' : 'optional',
            in_array($required, ['required', 'optional'], true) => $required,
            default => 'optional',
        };

        $out = [
            'id' => $this->uniqueId($field['id'] ?? $label, $usedIds, 'field'),
            'label' => rtrim($label, " :\u{00A0}"),
            'type' => $type,
            'required' => $required,
        ];

        if (! empty($field['help'])) {
            $out['help'] = $field['help'];
        }

        if ($type === 'choice') {
            $options = $field['options'] ?? [];
            // Some models omit the options: recover them from the checkboxes of the source excerpt.
            if ($options === [] && ($recovered = self::optionsFromSource($field['source'] ?? ''))) {
                $options = $recovered;
                $this->notes[] = "Options de « {$label} » reprises des cases du document : ".implode(', ', array_column($recovered, 'label')).'.';
            }
            $out['options'] = $this->options($options);
            $out['multiple'] = ($field['multiple'] ?? false) === true;
        }

        if ($type === 'table') {
            $columnIds = [];
            $out['columns'] = array_map(function (array $column) use (&$columnIds) {
                $columnType = in_array($column['type'] ?? null, ['text', 'textarea', 'email', 'date', 'number', 'money', 'boolean', 'choice'], true) ? $column['type'] : 'text';
                $label = trim($column['label'] ?? '') ?: 'Colonne';
                $normalized = ['id' => $this->uniqueId($column['id'] ?? $label, $columnIds, 'col'), 'label' => $label, 'type' => $columnType];
                if ($columnType === 'choice') {
                    $normalized['options'] = $this->options($column['options'] ?? []);
                    $normalized['multiple'] = $column['multiple'] ?? false;
                }

                return $normalized;
            }, $field['columns'] ?? []);

            if (! empty($field['rows'])) {
                $out['rows'] = array_values(array_map('strval', $field['rows']));
            }
        }

        if ($type === 'file') {
            $out['file'] = ['accept' => ['application/pdf', 'image/png', 'image/jpeg'], 'max_kb' => 10240];
        }

        if ($condition = $this->condition($field['visible_if'] ?? null, $declared, $label)) {
            $out['visible_if'] = $condition;
        }

        if (is_string($field['filled_by'] ?? null) && $field['filled_by'] !== '') {
            $out['filled_by'] = $field['filled_by']; // raw step id, remapped once steps are normalized
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>|null  $condition
     * @param  array<string, array<string, mixed>>  $declared
     * @return array<string, mixed>|null
     */
    private function condition(?array $condition, array $declared, string $label): ?array
    {
        if (! $condition || empty($condition['field'])) {
            return null;
        }

        $target = $declared[$condition['field']] ?? null;
        if (! $target) {
            $this->notes[] = "Condition d'affichage de « {$label} » ignorée : elle référence un champ inconnu ({$condition['field']}).";

            return null;
        }

        $op = $condition['op'] ?? 'eq';
        $value = $op === 'in' ? array_values($condition['values'] ?? []) : ($condition['value'] ?? null);

        // Boolean fields compare to true/false even if the model answered "oui"/"yes".
        if ($target['type'] === 'boolean' && is_string($value)) {
            $value = in_array(mb_strtolower($value), ['true', 'oui', 'yes', '1'], true);
        }

        // Choice conditions must use option values; models often answer with the label ("CDD – Durée :").
        if ($target['type'] === 'choice') {
            $mapped = array_map(fn ($v) => is_string($v) ? $this->optionValue($target['options'] ?? [], $v) : null, (array) $value);
            if (in_array(null, $mapped, true)) {
                $this->notes[] = "Condition d'affichage de « {$label} » ignorée : la valeur ne correspond à aucune option de « {$target['label']} ».";

                return null;
            }
            $value = $op === 'in' ? $mapped : $mapped[0];
        }

        return $op === 'filled' ? ['field' => $target['id'], 'op' => 'filled'] : ['field' => $target['id'], 'op' => $op, 'value' => $value];
    }

    /**
     * @param  array<string, mixed>  $step
     * @param  array<string, true>  $usedIds
     * @return array<string, mixed>
     */
    private function step(array $step, array &$usedIds, string $sourceText): array
    {
        $role = trim($step['role_label'] ?? '') ?: 'Signataire';
        $source = in_array($step['signer_source'] ?? null, ['preset', 'requester', 'employee', 'designate'], true) ? $step['signer_source'] : 'designate';
        $name = trim((string) ($step['signer_name'] ?? '')) ?: null;
        $email = trim((string) ($step['signer_email'] ?? '')) ?: null;

        // CDC 4.3: no address may be invented. Keep it only if the document literally contains it.
        if ($email && (! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_stripos($sourceText, $email) === false)) {
            $this->notes[] = "Adresse « {$email} » proposée pour {$role} écartée : elle ne figure pas dans le document.";
            $email = null;
        }

        if ($source === 'preset' && ! $name) {
            $source = 'designate';
        }

        return [
            'id' => $this->uniqueId($step['id'] ?? $role, $usedIds, 'step'),
            'kind' => in_array($step['kind'] ?? null, ['signature', 'approval'], true) ? $step['kind'] : null,
            'role_label' => $role,
            'signer_source' => $source,
            'signer' => $source === 'preset' ? ['name' => $name, 'email' => $email] : null,
            'certainty' => in_array($step['certainty'] ?? null, FormSchema::CERTAINTIES, true) ? $step['certainty'] : 'uncertain',
            'source' => $step['source'] ?? null,
            'confirmed' => false,
        ];
    }

    /**
     * Options written as checkboxes in a source excerpt: "☐ CDI ☐ CDD – Durée : ☐ Stage" → CDI, CDD, Stage.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function optionsFromSource(string $source): array
    {
        if (! str_contains($source, '☐')) {
            return [];
        }

        $parts = array_slice(preg_split('/☐/u', $source), 1);

        return array_values(array_filter(array_map(function (string $part) {
            $label = trim(preg_replace('/\s*[–-]\s*[^:]*:.*$|\s*:.*$|\s*\/\s*$/u', '', trim($part)));

            return $label === '' ? null : ['value' => $label, 'label' => $label];
        }, $parts)));
    }

    /**
     * @param  list<array{value: string, label: string}>  $options
     */
    private function optionValue(array $options, string $candidate): ?string
    {
        $key = $this->slug($candidate);

        foreach ($options as $option) {
            if ($option['value'] === $candidate || $option['value'] === $key || $this->slug($option['label']) === $key) {
                return $option['value'];
            }
        }

        // "cdd_duree" → "cdd": a label followed by its sub-field prompt.
        foreach ($options as $option) {
            if (str_starts_with($key, $option['value'].'_') || str_starts_with($key, $this->slug($option['label']).'_')) {
                return $option['value'];
            }
        }

        return null;
    }

    /** Warns when the proposal covers clearly fewer fields than the form has places to fill in. */
    private function checkCoverage(int $fieldCount, string $text): void
    {
        // Empty cells map roughly one-to-one to fields; checkboxes come in groups (≈ 2–3 boxes per question).
        $expected = (int) round(preg_match_all('/\(vide\)|\[zone de saisie\]/u', $text) + mb_substr_count($text, '☐') / 2.5);

        if ($expected > 0 && $fieldCount < $expected * 0.8) {
            $this->notes[] = "Le document semble contenir environ {$expected} informations à saisir, mais seulement {$fieldCount} champs sont proposés : vérifiez qu'aucun champ ne manque (onglet « Document source »).";
        }
    }

    private function slug(string $text): string
    {
        return Str::of(Str::ascii($text))->lower()->replaceMatches('/[^a-z0-9]+/', '_')->trim('_')->toString();
    }

    /**
     * @param  list<array<string, mixed>>  $options
     * @return list<array{value: string, label: string}>
     */
    private function options(array $options): array
    {
        $values = [];

        return array_values(array_map(function (array $option) use (&$values) {
            // "CDD – Durée :" → "CDD": the follow-up question becomes its own conditional field.
            $label = trim(preg_replace('/\s*[–-]\s*[^:]*:\s*$|\s*:\s*$/u', '', trim($option['label'] ?? $option['value'] ?? ''))) ?: 'Option';

            return ['value' => $this->uniqueId($option['value'] ?? $label, $values, 'option'), 'label' => $label];
        }, $options));
    }

    /**
     * @param  array<string, true>  $used
     */
    private function uniqueId(string $candidate, array &$used, string $fallback): string
    {
        $id = Str::of(Str::ascii($candidate))->lower()->replaceMatches('/[^a-z0-9]+/', '_')->trim('_')->limit(40, '')->trim('_')->toString();

        if ($id === '' || ! preg_match('/^[a-z]/', $id)) {
            $id = $fallback.($id === '' ? '' : '_'.$id);
        }

        $unique = $id;
        for ($i = 2; isset($used[$unique]); $i++) {
            $unique = "{$id}_{$i}";
        }
        $used[$unique] = true;

        return $unique;
    }
}
