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
            'multiple' => ['type' => 'boolean'],
        ]);

        $condition = self::object([
            'field' => ['type' => 'string'],
            'op' => ['type' => 'string', 'enum' => ['eq', 'neq', 'in', 'contains', 'filled']],
            'value' => ['type' => ['string', 'boolean', 'null']],
            'values' => ['type' => 'array', 'items' => ['type' => 'string']],
        ]);

        // Fields carry only what the form needs: type, label, required, options, conditions.
        $field = self::object([
            'id' => ['type' => 'string'],
            'label' => ['type' => 'string'],
            'type' => ['type' => 'string', 'enum' => ['text', 'textarea', 'email', 'date', 'number', 'money', 'boolean', 'choice', 'table', 'file']],
            'required' => ['type' => 'boolean'],
            'options' => ['type' => 'array', 'items' => $option],
            'multiple' => ['type' => 'boolean'],
            'columns' => ['type' => 'array', 'items' => $column],
            'rows' => ['type' => 'array', 'items' => ['type' => 'string']],
            'visible_if' => ['anyOf' => [$condition, ['type' => 'null']]],
            'filled_by' => ['type' => ['string', 'null']],
        ]);

        $step = self::object([
            'id' => ['type' => 'string'],
            // anyOf rather than a nullable enum: Anthropic rejects an enum under a ['string', 'null'] type.
            'kind' => ['anyOf' => [['type' => 'string', 'enum' => ['signature', 'approval']], ['type' => 'null']]],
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

Input: the text of a blank Word form extracted line by line, and screenshots of its pages. Tables appear in the text as "[Tableau n]" with rows "L1: cell | cell | …"; "(vide)" is an empty cell to fill in; "{sur n colonnes}" is a merged cell; "☐" is a checkbox; "[zone de saisie]" is a text field.

Use the screenshots for context: the size of each answer area, which checkboxes belong together, grids, signature boxes. Use the text for exact wording. Decide every field yourself; nobody will review fields one by one, so be precise.

Produce, in French for every label:
1. forms: one entry per distinct form. If the document contains several forms (e.g. a request and a separate evaluation), return them separately; never merge them.
2. For each form: sections grouping the fields in document order, then the validation/signature steps, then notes.

Coverage: propose a field for EVERY place the form asks for information (each empty answer area, each checkbox group, each "[zone de saisie]"), from the first line to the last. Do not stop early and do not summarise.

Fields:
- id: short snake_case English identifier, unique within the form.
- label: the question as written, without the trailing colon.
- type, chosen from what the screenshot shows:
  text (short single-line answer: name, job title, place), textarea (large answer area: missions, comments, motivations),
  date, number (hours, years, quantities), money (salaries, costs, amounts), email,
  boolean (a single "Oui / Non" pair), choice (a group of labelled checkboxes),
  table (a grid of answers, e.g. current/desired salary, or a rating grid with fixed rows), file (attachments such as "joindre le programme").
- required: true for information the form clearly needs (identity, dates, job, amounts, main choices); false for optional details, comments and sub-questions.
- choice: ALWAYS list every option ("☐ CDI ☐ CDD – Durée : …" gives the options CDI, CDD, …) with labels exactly as written and a short snake_case value. multiple: true only if several boxes can obviously be ticked together (e.g. independent requests), otherwise false.
- An option followed by "Durée :" or "Autre :" needs a separate conditional text field (visible_if on that option).
- table: give columns; give rows only when row labels are fixed by the document, otherwise an empty array.
- visible_if: only for conditions the document expresses (e.g. "Si oui, …"); reference a field declared earlier. op "in" uses "values"; other ops use "value" (true/false for boolean fields, an option value for choices).
- Do not create fields for signature boxes, validation boxes or names of approvers: those are steps.
- filled_by: null for what the person filling in the form answers. When a question sits INSIDE a signer's validation block (e.g. "Validation DAF … Prévu au budget : ☐", "AVIS DU MANAGER ☐ Oui ☐ Non" in the manager's box), only that signer can answer it: set filled_by to the id of that step. Still list it as a field, in the section where it appears.

Steps (validation/signature circuit):
- One step per PERSON or ROLE, in document reading order. A "Validation X" block and a "Signature X" line for the same role X are ONE step, not two. The visual order is only a proposal.
- kind: "signature" or "approval" only if clear; otherwise null.
- signer_source: "requester" for the person filling in the form ("Signature du demandeur"); "employee" for the employee concerned ("Signature du salarié"); "preset" when a specific person is named; "designate" when only a role is given ("Directeur – Nom :").
- signer_name: the name as written, or null. signer_email: ONLY an address literally present in the document for that person, otherwise null. A name is never an email address: never invent one.

notes: short French remarks for the administrator (ambiguities, separate forms detected, checkboxes that might be filled by an approver rather than the requester, etc.).
PROMPT;
    }
}
