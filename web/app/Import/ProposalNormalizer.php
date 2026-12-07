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
    public function normalize(array $form, string $sourceText): array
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

        $steps = [];
        $stepIds = [];
        foreach ($form['steps'] ?? [] as $step) {
            $steps[] = $this->step($step, $stepIds, $sourceText);
        }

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

        $out = [
            'id' => $this->uniqueId($field['id'] ?? $label, $usedIds, 'field'),
            'label' => $label,
            'type' => $type,
            'required' => in_array($field['required'] ?? null, FormSchema::REQUIRED_STATES, true) ? $field['required'] : 'unknown',
            'certainty' => in_array($field['certainty'] ?? null, FormSchema::CERTAINTIES, true) ? $field['certainty'] : 'uncertain',
            'confirmed' => false,
            'source' => $field['source'] ?? null,
        ];

        if (! empty($field['help'])) {
            $out['help'] = $field['help'];
        }

        if ($type === 'choice') {
            $out['options'] = $this->options($field['options'] ?? []);
            $out['multiple'] = is_bool($field['multiple'] ?? null) ? $field['multiple'] : null;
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
     * @param  list<array<string, mixed>>  $options
     * @return list<array{value: string, label: string}>
     */
    private function options(array $options): array
    {
        $values = [];

        return array_values(array_map(function (array $option) use (&$values) {
            $label = trim($option['label'] ?? $option['value'] ?? '') ?: 'Option';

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
