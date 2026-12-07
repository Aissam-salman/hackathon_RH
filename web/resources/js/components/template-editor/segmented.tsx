import { cn } from '@/lib/utils';

interface SegmentedProps<T extends string> {
    value: T;
    options: { value: T; label: string; tone?: 'warning' }[];
    onChange: (value: T) => void;
    disabled?: boolean;
}

/** Compact radio group used for tri-state decisions (yes / no / to decide). */
export function Segmented<T extends string>({ value, options, onChange, disabled }: SegmentedProps<T>) {
    return (
        <div className="inline-flex rounded-md border p-0.5" role="radiogroup">
            {options.map((option) => (
                <button
                    key={option.value}
                    type="button"
                    role="radio"
                    aria-checked={value === option.value}
                    disabled={disabled}
                    onClick={() => onChange(option.value)}
                    className={cn(
                        'rounded px-2.5 py-1 text-xs font-medium transition-colors disabled:opacity-50',
                        value === option.value
                            ? option.tone === 'warning'
                                ? 'bg-amber-500 text-white'
                                : 'bg-primary text-primary-foreground'
                            : 'text-muted-foreground hover:bg-accent',
                    )}
                >
                    {option.label}
                </button>
            ))}
        </div>
    );
}
