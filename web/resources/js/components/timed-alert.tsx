import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { cn } from '@/lib/utils';
import { AlertCircle, CheckCircle2, X } from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';

interface TimedAlertProps {
    tone: 'success' | 'error';
    title?: string;
    children: ReactNode;
    /** Milliseconds before the banner fades away. */
    duration?: number;
    /** Changes when a new message arrives, so the banner shows again. */
    resetKey?: unknown;
}

/** Banner that disappears on its own (and can be closed): messages should not pile up on screen. */
export function TimedAlert({ tone, title, children, duration = tone === 'success' ? 6000 : 10000, resetKey }: TimedAlertProps) {
    const [state, setState] = useState<'shown' | 'fading' | 'hidden'>('shown');

    useEffect(() => {
        setState('shown');
        const fade = window.setTimeout(() => setState('fading'), duration);
        const hide = window.setTimeout(() => setState('hidden'), duration + 400);
        return () => {
            window.clearTimeout(fade);
            window.clearTimeout(hide);
        };
    }, [duration, resetKey]);

    if (state === 'hidden') return null;

    const Icon = tone === 'success' ? CheckCircle2 : AlertCircle;

    return (
        <Alert
            variant={tone === 'error' ? 'destructive' : 'default'}
            className={cn(
                'relative pr-10 transition-opacity duration-400',
                tone === 'success' &&
                    'border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-100',
                state === 'fading' && 'opacity-0',
            )}
        >
            <Icon className="size-4" />
            {title && <AlertTitle>{title}</AlertTitle>}
            <AlertDescription>{children}</AlertDescription>
            <button
                type="button"
                aria-label="Fermer"
                onClick={() => setState('hidden')}
                className="absolute top-3 right-3 rounded p-0.5 opacity-60 hover:opacity-100"
            >
                <X className="size-4" />
            </button>
        </Alert>
    );
}
