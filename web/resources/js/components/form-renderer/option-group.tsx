import { Checkbox } from '@/components/ui/checkbox';
import { cn } from '@/lib/utils';
import type { ChoiceOption } from '@/types/form-dsl';

interface OptionGroupProps {
    id: string;
    options: ChoiceOption[];
    multiple: boolean;
    value: unknown;
    onChange: (value: unknown) => void;
    invalid?: boolean;
}

/** Radio pills for single choices, checkboxes for multiple choices. */
export function OptionGroup({ id, options, multiple, value, onChange, invalid }: OptionGroupProps) {
    if (multiple) {
        const selected = Array.isArray(value) ? (value as string[]) : [];
        const toggle = (option: string, checked: boolean) => onChange(checked ? [...selected, option] : selected.filter((v) => v !== option));

        return (
            <div className="flex flex-wrap gap-x-6 gap-y-2" role="group" aria-invalid={invalid}>
                {options.map((option) => (
                    <label key={option.value} className="flex cursor-pointer items-center gap-2 text-sm">
                        <Checkbox
                            id={`${id}-${option.value}`}
                            checked={selected.includes(option.value)}
                            onCheckedChange={(checked) => toggle(option.value, checked === true)}
                        />
                        {option.label}
                    </label>
                ))}
            </div>
        );
    }

    return (
        <div className="flex flex-wrap gap-2" role="radiogroup" aria-invalid={invalid}>
            {options.map((option) => (
                <label key={option.value} className="cursor-pointer">
                    <input
                        type="radio"
                        name={id}
                        value={option.value}
                        checked={value === option.value}
                        onChange={() => onChange(option.value)}
                        className="peer sr-only"
                    />
                    <span
                        className={cn(
                            'border-input inline-flex h-9 items-center rounded-md border px-3 text-sm transition-colors',
                            'peer-checked:border-primary peer-checked:bg-primary peer-checked:text-primary-foreground',
                            'peer-focus-visible:ring-ring peer-focus-visible:ring-2 peer-focus-visible:ring-offset-2',
                            'hover:bg-accent peer-checked:hover:bg-primary/90',
                            invalid && 'border-destructive',
                        )}
                    >
                        {option.label}
                    </span>
                </label>
            ))}
        </div>
    );
}
