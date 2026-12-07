import type { Field } from '@/types/form-dsl';

const money = new Intl.NumberFormat('fr-FR', { style: 'currency', currency: 'EUR' });
const number = new Intl.NumberFormat('fr-FR');
const date = new Intl.DateTimeFormat('fr-FR', { dateStyle: 'long' });

export const isBlank = (value: unknown): boolean =>
    value === null || value === undefined || value === '' || (Array.isArray(value) && value.length === 0);

/** Human-readable value of a scalar field (tables and files are rendered by their own components). */
export function formatValue(field: Pick<Field, 'type' | 'options'>, value: unknown): string {
    if (isBlank(value)) return '—';

    switch (field.type) {
        case 'boolean':
            return value ? 'Oui' : 'Non';
        case 'money':
            return money.format(Number(value));
        case 'number':
            return number.format(Number(value));
        case 'date': {
            const parsed = new Date(`${value}T00:00:00`);
            return Number.isNaN(parsed.getTime()) ? String(value) : date.format(parsed);
        }
        case 'choice': {
            const labels = (Array.isArray(value) ? value : [value]).map(
                (v) => field.options?.find((option) => option.value === v)?.label ?? String(v),
            );
            return labels.join(', ');
        }
        default:
            return String(value);
    }
}

export function formatSize(bytes: number): string {
    if (bytes < 1024) return `${bytes} o`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(0)} Ko`;
    return `${(bytes / 1024 / 1024).toFixed(1)} Mo`;
}
