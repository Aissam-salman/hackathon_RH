import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { cn } from '@/lib/utils';
import type { Field } from '@/types/form-dsl';
import { OptionGroup } from './option-group';

const BOOLEAN_OPTIONS = [
    { value: 'yes', label: 'Oui' },
    { value: 'no', label: 'Non' },
];

interface FieldControlProps {
    field: Pick<Field, 'id' | 'type' | 'options' | 'multiple'>;
    value: unknown;
    onChange: (value: unknown) => void;
    invalid?: boolean;
    compact?: boolean;
}

/** Editable input for scalar field types. Tables and files have dedicated components. */
export function FieldControl({ field, value, onChange, invalid, compact }: FieldControlProps) {
    const inputClass = cn(invalid && 'border-destructive focus-visible:ring-destructive', compact && 'h-9');

    switch (field.type) {
        case 'textarea':
            return (
                <Textarea
                    id={field.id}
                    value={(value as string) ?? ''}
                    onChange={(e) => onChange(e.target.value)}
                    aria-invalid={invalid}
                    className={inputClass}
                />
            );
        case 'date':
            return (
                <Input
                    id={field.id}
                    type="date"
                    value={(value as string) ?? ''}
                    onChange={(e) => onChange(e.target.value || null)}
                    aria-invalid={invalid}
                    className={cn('w-auto', inputClass)}
                />
            );
        case 'number':
        case 'money':
            return (
                <div className="relative w-full max-w-56">
                    <Input
                        id={field.id}
                        type="number"
                        inputMode="decimal"
                        step={field.type === 'money' ? '0.01' : 'any'}
                        min={field.type === 'money' ? 0 : undefined}
                        value={value === null || value === undefined ? '' : String(value)}
                        onChange={(e) => onChange(e.target.value === '' ? null : Number(e.target.value))}
                        aria-invalid={invalid}
                        className={cn(field.type === 'money' && 'pr-8', inputClass)}
                    />
                    {field.type === 'money' && (
                        <span className="text-muted-foreground pointer-events-none absolute inset-y-0 right-3 flex items-center text-sm">€</span>
                    )}
                </div>
            );
        case 'boolean':
            return (
                <OptionGroup
                    id={field.id}
                    options={BOOLEAN_OPTIONS}
                    multiple={false}
                    value={value === true ? 'yes' : value === false ? 'no' : null}
                    onChange={(v) => onChange(v === 'yes')}
                    invalid={invalid}
                />
            );
        case 'choice':
            return (
                <OptionGroup
                    id={field.id}
                    options={field.options ?? []}
                    multiple={field.multiple === true}
                    value={value}
                    onChange={onChange}
                    invalid={invalid}
                />
            );
        default:
            return (
                <Input
                    id={field.id}
                    type={field.type === 'email' ? 'email' : 'text'}
                    value={(value as string) ?? ''}
                    onChange={(e) => onChange(e.target.value)}
                    aria-invalid={invalid}
                    className={inputClass}
                />
            );
    }
}
