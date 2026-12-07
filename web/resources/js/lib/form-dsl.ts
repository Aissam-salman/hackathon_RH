// Mirrors app/Forms/Condition.php and the visibility pass of app/Forms/RulesBuilder.php.
import type { Condition, Field, FormSchema, FormValues, Workflow } from '@/types/form-dsl';

const isEmpty = (value: unknown): boolean => value === null || value === undefined || value === '' || (Array.isArray(value) && value.length === 0);

export function evaluateCondition(condition: Condition | null | undefined, data: FormValues): boolean {
    if (!condition) return true;
    if ('all' in condition) return condition.all.every((c) => evaluateCondition(c, data));
    if ('any' in condition) return condition.any.some((c) => evaluateCondition(c, data));
    if ('not' in condition) return !evaluateCondition(condition.not, data);

    const actual = data[condition.field] ?? null;
    const expected = condition.value ?? null;

    switch (condition.op) {
        case 'eq':
            return actual === expected;
        case 'neq':
            return actual !== expected;
        case 'in':
            return (Array.isArray(expected) ? expected : [expected]).includes(actual);
        case 'not_in':
            return !(Array.isArray(expected) ? expected : [expected]).includes(actual);
        case 'contains':
            return Array.isArray(actual) && actual.includes(expected);
        case 'filled':
            return !isEmpty(actual);
        case 'empty':
            return isEmpty(actual);
    }
}

export function schemaFields(schema: FormSchema): Field[] {
    return schema.sections.flatMap((section) => section.fields);
}

/** Ids of visible fields, in order. Hidden fields count as empty for later conditions. */
export function visibleFieldIds(schema: FormSchema, data: FormValues): Set<string> {
    const effective: FormValues = {};
    const visible = new Set<string>();

    for (const field of schemaFields(schema)) {
        if (!evaluateCondition(field.visible_if, effective)) continue;
        effective[field.id] = data[field.id] ?? null;
        visible.add(field.id);
    }

    return visible;
}

/** Mirrors App\Forms\FormSchema::publicationBlockers() for live feedback while editing. */
export function publicationBlockers(schema: FormSchema, workflow: Workflow): string[] {
    const blockers: string[] = [];
    const seen = new Set<string>();

    if (schema.sections.length === 0) blockers.push('Le formulaire ne contient aucune section.');

    for (const field of schemaFields(schema)) {
        const label = field.label || field.id;
        if (!/^[a-z][a-z0-9_]*$/.test(field.id)) blockers.push(`Identifiant de champ invalide : « ${label} ».`);
        if (seen.has(field.id)) blockers.push(`Identifiant de champ en double : ${field.id}.`);
        if (field.type === 'choice' && (field.options ?? []).length === 0) blockers.push(`Le choix « ${label} » n'a aucune option.`);
        if (field.type === 'table' && (field.columns ?? []).length === 0) blockers.push(`Le tableau « ${label} » n'a aucune colonne.`);
        for (const ref of referencedFields(field.visible_if)) {
            if (!seen.has(ref)) blockers.push(`La condition de « ${label} » référence « ${ref} », qui n'est pas déclaré avant lui.`);
        }
        seen.add(field.id);
    }

    if (workflow.steps.length === 0) blockers.push('Le circuit ne contient aucune étape.');
    workflow.steps.forEach((step, i) => {
        const label = step.role_label || `Étape ${i + 1}`;
        if (step.kind !== 'signature' && step.kind !== 'approval')
            blockers.push(`${label} : préciser s'il s'agit d'une signature ou d'une validation.`);
        if (!step.confirmed) blockers.push(`${label} : étape, ordre et destinataire à confirmer.`);
        if (step.signer_source === 'preset' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(step.signer?.email ?? '')) {
            blockers.push(`${label} : adresse e-mail du signataire manquante ou invalide.`);
        }
    });

    return blockers;
}

export function referencedFields(condition: Condition | null | undefined): string[] {
    if (!condition) return [];
    if ('all' in condition) return condition.all.flatMap(referencedFields);
    if ('any' in condition) return condition.any.flatMap(referencedFields);
    if ('not' in condition) return referencedFields(condition.not);
    return [condition.field];
}

/** The form as the requester sees it: without the questions answered by signers. */
export function requesterSchema(schema: FormSchema): FormSchema {
    return { ...schema, sections: schema.sections.map((s) => ({ ...s, fields: s.fields.filter((f) => !f.filled_by) })) };
}

/** A single-section schema holding the questions a given signer answers. */
export function signerSchema(schema: FormSchema, fields: Field[], title = 'Vos réponses'): FormSchema {
    return { ...schema, sections: [{ id: 'signer', title, fields }] };
}
