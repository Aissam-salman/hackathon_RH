<?php

namespace App\Forms;

use Illuminate\Validation\Rule;

/**
 * Builds Laravel validation rules for submitted form data from the DSL.
 * Server-side validation is the source of truth; the React renderer only mirrors it for UX.
 */
final class RulesBuilder
{
    /**
     * @param  array<string, mixed>  $schema
     * @param  array<string, mixed>  $data  answers known so far (requester data, plus signer answers when validating a step)
     * @param  string|null  $forStep  null for the requester, or the workflow step id of the signer
     * @return array<string, list<mixed>>
     */
    public static function rules(array $schema, array $data, ?string $forStep = null): array
    {
        $rules = [];
        $effective = [];

        foreach (FormSchema::fields($schema) as $field) {
            $id = $field['id'];

            // The requester answers their own fields; a signer only the fields of their step.
            if (($field['filled_by'] ?? null) !== $forStep) {
                $effective[$id] = $data[$id] ?? null;

                continue;
            }

            // Hidden fields are excluded and treated as empty for later conditions.
            if (! Condition::evaluate($field['visible_if'] ?? null, $effective)) {
                $rules[$id] = ['exclude'];

                continue;
            }

            $effective[$id] = $data[$id] ?? null;

            foreach (self::fieldRules($field) as $key => $fieldRules) {
                $rules[$key === '' ? $id : "{$id}.{$key}"] = $fieldRules;
            }
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return array<string, string>
     */
    public static function attributes(array $schema): array
    {
        $attributes = [];

        foreach (FormSchema::fields($schema) as $field) {
            $attributes[$field['id']] = $field['label'];

            foreach ($field['columns'] ?? [] as $column) {
                $attributes["{$field['id']}.*.{$column['id']}"] = "{$field['label']} — {$column['label']}";
            }
        }

        return $attributes;
    }

    /**
     * Upload constraints for a file field.
     *
     * @param  array<string, mixed>  $field
     * @return list<string>
     */
    public static function uploadRules(array $field): array
    {
        $rules = ['file', 'max:'.($field['file']['max_kb'] ?? 10240)];

        if (! empty($field['file']['accept'])) {
            $rules[] = 'mimetypes:'.implode(',', $field['file']['accept']);
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $field
     * @return array<string, list<mixed>> keyed by sub-path ('' for the field itself)
     */
    private static function fieldRules(array $field): array
    {
        $presence = ($field['required'] ?? null) === 'required' ? 'required' : 'nullable';

        return match ($field['type']) {
            'text' => ['' => [$presence, 'string', 'max:255']],
            'textarea' => ['' => [$presence, 'string', 'max:10000']],
            'email' => ['' => [$presence, 'email']],
            'date' => ['' => [$presence, 'date']],
            'number' => ['' => [$presence, 'numeric']],
            'money' => ['' => [$presence, 'numeric', 'min:0']],
            'boolean' => ['' => $presence === 'required' ? ['required', 'boolean'] : ['nullable', 'boolean']],
            'choice' => self::choiceRules($field, $presence),
            'table' => self::tableRules($field, $presence),
            // Values are attachment ids; files themselves are checked at upload time (uploadRules).
            'file' => ['' => [$presence, 'array', ...($presence === 'required' ? ['min:1'] : [])], '*' => ['integer']],
        };
    }

    /**
     * @param  array<string, mixed>  $field
     * @return array<string, list<mixed>>
     */
    private static function choiceRules(array $field, string $presence): array
    {
        $values = array_column($field['options'], 'value');

        if ($field['multiple'] ?? false) {
            return [
                '' => [$presence, 'array', ...($presence === 'required' ? ['min:1'] : [])],
                '*' => ['string', Rule::in($values)],
            ];
        }

        return ['' => [$presence, 'string', Rule::in($values)]];
    }

    /**
     * @param  array<string, mixed>  $field
     * @return array<string, list<mixed>>
     */
    private static function tableRules(array $field, string $presence): array
    {
        $rules = ['' => [$presence, 'array']];

        if (! empty($field['rows'])) {
            $rules[''][] = 'size:'.count($field['rows']);
        } elseif ($presence === 'required') {
            $rules[''][] = 'min:1';
        }

        foreach ($field['columns'] as $column) {
            $column += ['required' => 'optional'];

            foreach (self::fieldRules($column) as $key => $columnRules) {
                $rules[$key === '' ? "*.{$column['id']}" : "*.{$column['id']}.{$key}"] = $columnRules;
            }
        }

        return $rules;
    }
}
