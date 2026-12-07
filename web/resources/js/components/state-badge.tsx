import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import type { DossierState } from '@/types/dossier';

const tones: Record<string, string> = {
    draft: 'bg-muted text-muted-foreground',
    pending_validation: 'bg-amber-100 text-amber-900 dark:bg-amber-900/40 dark:text-amber-200',
    validation_rejected: 'bg-red-100 text-red-900 dark:bg-red-900/40 dark:text-red-200',
    validated: 'bg-sky-100 text-sky-900 dark:bg-sky-900/40 dark:text-sky-200',
    pending_signature: 'bg-indigo-100 text-indigo-900 dark:bg-indigo-900/40 dark:text-indigo-200',
    completed: 'bg-emerald-100 text-emerald-900 dark:bg-emerald-900/40 dark:text-emerald-200',
    signature_refused: 'bg-red-100 text-red-900 dark:bg-red-900/40 dark:text-red-200',
    cancelled: 'bg-muted text-muted-foreground line-through',
};

export function StateBadge({ state }: { state: DossierState }) {
    return (
        <Badge variant="outline" className={cn('border-transparent font-medium', tones[state.name])}>
            {state.label}
        </Badge>
    );
}
