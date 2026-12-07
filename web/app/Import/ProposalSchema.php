<?php

namespace App\Import;

/**
 * JSON schema the LLM must follow (strict mode: every key required, nullable where optional).
 * Deliberately flatter than the form DSL; ProposalNormalizer converts it.
 */
final class ProposalSchema
{
    private const CERTAINTY = ['type' => 'string', 'enum' => ['explicit', 'inferred', 'uncertain']];

    /** @return array<string, mixed> */
    public static function schema(): array
    {
        $option = self::object([
            'value' => ['type' => 'string'],
            'label' => ['type' => 'string'],
        ]);

        $column = self::object([
            'id' => ['type' => 'string'],
            'label' => ['type' => 'string'],
            'type' => ['type' => 'string', 'enum' => ['text', 'textarea', 'email', 'date', 'number', 'money', 'boolean', 'choice']],
            'options' => ['type' => 'array', 'items' => $option],
            'multiple' => ['type' => ['boolean', 'null']],
        ]);

        $condition = self::object([
            'field' => ['type' => 'string'],
            'op' => ['type' => 'string', 'enum' => ['eq', 'neq', 'in', 'contains', 'filled']],
            'value' => ['type' => ['string', 'boolean', 'null']],
            'values' => ['type' => 'array', 'items' => ['type' => 'string']],
        ]);

        $field = self::object([
            'id' => ['type' => 'string'],
            'label' => ['type' => 'string'],
            'type' => ['type' => 'string', 'enum' => ['text', 'textarea', 'email', 'date', 'number', 'money', 'boolean', 'choice', 'table', 'file']],
            'required' => ['type' => 'string', 'enum' => ['required', 'optional', 'unknown']],
            'certainty' => self::CERTAINTY,
            'source' => ['type' => 'string'],
            'help' => ['type' => ['string', 'null']],
            'options' => ['type' => 'array', 'items' => $option],
            'multiple' => ['type' => ['boolean', 'null']],
            'columns' => ['type' => 'array', 'items' => $column],
            'rows' => ['type' => 'array', 'items' => ['type' => 'string']],
            'visible_if' => ['anyOf' => [$condition, ['type' => 'null']]],
        ]);

        $step = self::object([
            'id' => ['type' => 'string'],
            'kind' => ['type' => ['string', 'null'], 'enum' => ['signature', 'approval', null]],
            'role_label' => ['type' => 'string'],
            'signer_source' => ['type' => 'string', 'enum' => ['preset', 'requester', 'employee', 'designate']],
            'signer_name' => ['type' => ['string', 'null']],
            'signer_email' => ['type' => ['string', 'null']],
            'certainty' => self::CERTAINTY,
            'source' => ['type' => 'string'],
        ]);

        $form = self::object([
            'title' => ['type' => 'string'],
            'sections' => ['type' => 'array', 'items' => self::object([
                'id' => ['type' => 'string'],
                'title' => ['type' => 'string'],
                'fields' => ['type' => 'array', 'items' => $field],
            ])],
            'steps' => ['type' => 'array', 'items' => $step],
            'notes' => ['type' => 'array', 'items' => ['type' => 'string']],
        ]);

        return self::object(['forms' => ['type' => 'array', 'items' => $form]]);
    }

    /**
     * @param  array<string, mixed>  $properties
     * @return array<string, mixed>
     */
    private static function object(array $properties): array
    {
        return [
            'type' => 'object',
            'properties' => $properties,
            'required' => array_keys($properties),
            'additionalProperties' => false,
        ];
    }

    public static function systemPrompt(): string
    {
        return <<<'PROMPT'
You turn French HR Word forms into structured web-form proposals that an HR administrator will review before publication.

Input: the text of a blank Word form, extracted line by line. Tables appear as "[Tableau n]" with rows "L1: cell | cell | …"; "(vide)" is an empty cell to fill in; "{sur n colonnes}" is a merged cell; "☐" is a checkbox; "[zone de saisie]" is a text field.

Produce, in French for every label:
1. forms: one entry per distinct form. If the document contains several forms (e.g. a request and a separate evaluation), return them separately; never merge them.
2. For each form: sections grouping the fields in document order, then the validation/signature steps, then notes.

Coverage: propose a field for EVERY place the form asks for information (each "(vide)" cell next to a label, each checkbox group, each "[zone de saisie]"), from the first line to the last. Do not stop early and do not summarise.

Fields:
- id: short snake_case English identifier, unique within the form.
- type: text, textarea (long free text), email, date, number, money (amounts, salaries, costs), boolean (a single Oui/Non pair), choice (a group of checkboxes with labels), table (a grid of answers, e.g. current/desired salary, or an evaluation grid with fixed rows), file (attachments such as "joindre le programme").
- choice: ALWAYS list every option ("☐ CDI ☐ CDD – Durée : …" gives the options CDI, CDD, …), with labels exactly as written and a short snake_case value. Set "multiple" to true or false ONLY when the document makes it explicit; otherwise null. Never assume a group is exclusive.
- An option followed by "Durée :" or "Autre :" needs a separate conditional text field (visible_if on that option).
- table: give columns; give rows only when row labels are fixed by the document, otherwise an empty array.
- required: "required" or "optional" only if the document states it; otherwise "unknown". You may infer, but an inference is not a fact of the document: mark certainty accordingly.
- certainty: "explicit" (stated by the document), "inferred" (your deduction), "uncertain" (unclear, the administrator must decide).
- source: the exact excerpt of the document that justifies the field.
- visible_if: only for conditions the document expresses (e.g. "Si oui, …"); reference a field declared earlier. op "in" uses "values"; other ops use "value" (true/false for boolean fields, an option value for choices).
- Do not create fields for signature boxes, validation boxes or names of approvers: those are steps.

Steps (validation/signature circuit):
- One step per PERSON or ROLE, in document reading order. A "Validation X" block and a "Signature X" line for the same role X are ONE step, not two. The visual order is only a proposal.
- kind: "signature" or "approval" only if clear; otherwise null.
- signer_source: "requester" for the person filling in the form ("Signature du demandeur"); "employee" for the employee concerned ("Signature du salarié"); "preset" when a specific person is named; "designate" when only a role is given ("Directeur – Nom :").
- signer_name: the name as written, or null. signer_email: ONLY an address literally present in the document for that person, otherwise null. A name is never an email address: never invent one.

notes: short French remarks for the administrator (ambiguities, separate forms detected, checkboxes that might be filled by an approver rather than the requester, etc.).
PROMPT;
    }
}
