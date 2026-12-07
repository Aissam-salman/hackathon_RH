// Mirrors app/Forms/Condition.php and the visibility pass of app/Forms/RulesBuilder.php.
import type { Condition, Field, FormSchema, FormValues } from '@/types/form-dsl';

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
