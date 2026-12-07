import { cn } from '@/lib/utils';
import type { Certainty } from '@/types/form-dsl';

// Plain-language provenance for non-technical HR users.
const labels: Record<Certainty, string> = { explicit: 'lu dans le document', inferred: "suggéré par l'IA", uncertain: 'à vérifier' };
const tones: Record<Certainty, string> = {
    explicit: 'bg-emerald-100 text-emerald-900 dark:bg-emerald-900/40 dark:text-emerald-200',
    inferred: 'bg-sky-100 text-sky-900 dark:bg-sky-900/40 dark:text-sky-200',
    uncertain: 'bg-amber-100 text-amber-900 dark:bg-amber-900/40 dark:text-amber-200',
};

/** Provenance of an LLM proposal (CDC 4.2). */
export function CertaintyBadge({ certainty }: { certainty?: Certainty }) {
    if (!certainty) return null;
    return <span className={cn('rounded-full px-2 py-0.5 text-[11px] font-medium', tones[certainty])}>{labels[certainty]}</span>;
}

export function SourceQuote({ source }: { source?: string | null }) {
    if (!source) return null;
    return (
        <blockquote className="text-muted-foreground border-l-2 pl-3 text-xs italic" title="Passage du document Word">
            {source}
        </blockquote>
    );
}
