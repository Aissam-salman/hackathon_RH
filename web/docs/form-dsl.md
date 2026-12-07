# Form DSL v1

A template version stores two JSON documents: `schema` (the form) and `workflow` (the signature circuit).
The LLM produces them, an admin reviews and corrects them, and the same JSON then drives
the React renderer, the server-side validation and the PDF.

- PHP: `app/Forms/` (`FormSchema`, `Condition`, `RulesBuilder`)
- TypeScript: `resources/js/types/form-dsl.ts`, `resources/js/lib/form-dsl.ts`
- Full example: `database/seeders/templates/rh1.json`

## Schema

```json
{
  "version": 1,
  "title": "Rh1 - Demande de recrutement",
  "sections": [
    { "id": "poste", "title": "Poste", "fields": [ /* Field */ ] }
  ]
}
```

### Field

| Key | Type | Notes |
|---|---|---|
| `id` | `snake_case` string | Unique across the whole form; key in the submitted data |
| `label` | string | |
| `type` | `text` `textarea` `email` `date` `number` `money` `boolean` `choice` `table` `file` | |
| `required` | `required` `optional` `unknown` | `unknown` blocks publication |
| `certainty` | `explicit` `inferred` `uncertain` | Provenance of the LLM proposal |
| `confirmed` | bool | Admin confirmed an `uncertain` element; required to publish |
| `source` | string | Excerpt of the Word document backing the field |
| `help`, `default` | | Optional |
| `options` | `[{value, label}]` | `choice` only; must come from the document |
| `multiple` | bool \| null | `choice` only; `null` = undetermined, blocks publication |
| `columns` | `[{id, label, type, required?, options?, multiple?}]` | `table` only |
| `rows` | string[] | `table` with fixed rows (e.g. evaluation grid); exactly one entry per row |
| `file` | `{accept: [mime], max_kb}` | `file` only; data holds attachment ids |
| `visible_if` | Condition | Display condition; hidden fields are not validated and their values are dropped |

### Condition

```json
{ "field": "is_replacement", "op": "eq", "value": true }
{ "field": "contract_type", "op": "in", "value": ["cdd", "interim"] }
{ "all": [ ... ] }   { "any": [ ... ] }   { "not": { ... } }
```

Operators: `eq`, `neq`, `in`, `not_in`, `contains` (multi-choice), `filled`, `empty`.
A condition may only reference fields declared **before** it, so visibility is computed in a single ordered pass.
A field hidden by its own condition counts as empty for the conditions that follow.

## Workflow

```json
{
  "steps": [
    { "id": "requester", "kind": "signature", "role_label": "Demandeur", "signer_source": "requester", "signer": null, "confirmed": true },
    { "id": "director",  "kind": "signature", "role_label": "Directeur", "signer_source": "designate", "signer": null, "confirmed": true },
    { "id": "drh",       "kind": "signature", "role_label": "DRH", "signer_source": "preset",
      "signer": { "name": "Franck FANGUEIRO", "email": "drh@hackrh.local" }, "confirmed": true }
  ]
}
```

- Steps run in array order, one at a time.
- `kind`: `signature` or `approval`; `null` blocks publication (a validation is not automatically a signature).
- `signer_source`: `preset` (fixed person, email required), `requester` (whoever submits), `designate` (chosen before the step is sent).
- Emails never come from the LLM: they are typed by an admin or picked from the `contacts` directory.

## Publication rules

`FormSchema::publicationBlockers()` lists everything that still needs a human decision.
`TemplateVersion::publish()` refuses to publish while the list is not empty, archives the previous
published version, and freezes the new one. Editing a published template means `duplicateAsDraft()` then publishing again;
existing dossiers stay on their original version.
