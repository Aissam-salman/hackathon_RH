// Form DSL v1 — mirrors app/Forms/*. Documented in docs/form-dsl.md.

export type FieldType = 'text' | 'textarea' | 'email' | 'date' | 'number' | 'money' | 'boolean' | 'choice' | 'table' | 'file';

/** Whether a field is mandatory. "unknown" blocks publication until an admin decides. */
export type RequiredState = 'required' | 'optional' | 'unknown';

/** Provenance of an LLM proposal: stated in the document, inferred, or uncertain. */
export type Certainty = 'explicit' | 'inferred' | 'uncertain';

export type ConditionOperator = 'eq' | 'neq' | 'in' | 'not_in' | 'contains' | 'filled' | 'empty';

export type Condition = { field: string; op: ConditionOperator; value?: unknown } | { all: Condition[] } | { any: Condition[] } | { not: Condition };

export interface ChoiceOption {
    value: string;
    label: string;
}

export interface TableColumn {
    id: string;
    label: string;
    type: Exclude<FieldType, 'table' | 'file'>;
    required?: RequiredState;
    options?: ChoiceOption[];
    multiple?: boolean | null;
}

export interface Field {
    id: string;
    label: string;
    type: FieldType;
    required: RequiredState;
    certainty?: Certainty;
    /** Admin confirmed an "uncertain" proposal. */
    confirmed?: boolean;
    /** Excerpt of the source document backing this field. */
    source?: string | null;
    help?: string | null;
    default?: unknown;
    /** choice */
    options?: ChoiceOption[];
    /** choice: single vs multiple. null = undetermined, blocks publication. */
    multiple?: boolean | null;
    /** table */
    columns?: TableColumn[];
    /** table: fixed row labels (e.g. evaluation grid); omit for free rows. */
    rows?: string[];
    /** file */
    file?: { accept?: string[]; max_kb?: number };
    visible_if?: Condition | null;
    /** Workflow step id of the signer who answers this field when signing (e.g. DAF "Prévu au budget"). */
    filled_by?: string | null;
}

export interface Section {
    id: string;
    title: string;
    fields: Field[];
}

export interface FormSchema {
    version: 1;
    title: string;
    sections: Section[];
}

export type StepKind = 'signature' | 'approval';

export interface WorkflowStep {
    id: string;
    kind: StepKind | null;
    role_label: string;
    /** preset: fixed person; requester: the person filling in; employee: the employee concerned; designate: chosen at validation. */
    signer_source: 'preset' | 'requester' | 'employee' | 'designate';
    signer: { name: string | null; email: string | null } | null;
    certainty?: Certainty;
    source?: string | null;
    confirmed: boolean;
}

export type FillerMode = 'at_launch' | 'employee' | 'person';

export interface Workflow {
    /** Who fills in the form: chosen at launch, the employee concerned, or always the same person. */
    filler?: { mode: FillerMode; user_id: number | null };
    steps: WorkflowStep[];
}

export type FormValues = Record<string, unknown>;
