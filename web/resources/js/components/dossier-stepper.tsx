import { cn } from '@/lib/utils';
import { Check, X } from 'lucide-react';

type Phase = 'fill' | 'validate' | 'sign' | 'done';

const PHASES: { key: Phase; label: string; hint: string }[] = [
    { key: 'fill', label: 'Remplissage', hint: 'Le formulaire est complété puis envoyé.' },
    { key: 'validate', label: 'Vérification RH', hint: 'Les RH relisent le formulaire avant toute signature.' },
    { key: 'sign', label: 'Signatures', hint: 'Chaque signataire reçoit un e-mail, à tour de rôle.' },
    { key: 'done', label: 'Terminé', hint: 'Toutes les signatures sont recueillies.' },
];

const position: Record<string, { phase: Phase; failed?: boolean; complete?: boolean }> = {
    draft: { phase: 'fill' },
    validation_rejected: { phase: 'validate', failed: true },
    pending_validation: { phase: 'validate' },
    validated: { phase: 'sign' },
    pending_signature: { phase: 'sign' },
    signature_refused: { phase: 'sign', failed: true },
    completed: { phase: 'done', complete: true },
    cancelled: { phase: 'fill', failed: true },
};

/** "Where is my dossier?" at a glance, with what happens next (plain language for non-technical users). */
export function DossierStepper({ state }: { state: string }) {
    const current = position[state] ?? { phase: 'fill' };
    const currentIndex = PHASES.findIndex((p) => p.key === current.phase);

    return (
        <ol className="grid grid-cols-4 gap-2" aria-label="Avancement du dossier">
            {PHASES.map((phase, index) => {
                const done = index < currentIndex || current.complete;
                const active = index === currentIndex && !current.complete;
                const failed = active && current.failed;

                return (
                    <li key={phase.key} className="space-y-2" aria-current={active ? 'step' : undefined}>
                        <div
                            className={cn(
                                'h-1.5 rounded-full',
                                done ? 'bg-brand-ink' : failed ? 'bg-red-500' : active ? 'bg-brand-yellow' : 'bg-brand-mist dark:bg-white/10',
                            )}
                        />
                        <div className="flex items-start gap-1.5">
                            {done && <Check className="text-brand-ink mt-0.5 size-3.5 shrink-0 dark:text-white" />}
                            {failed && <X className="mt-0.5 size-3.5 shrink-0 text-red-600" />}
                            <div className="min-w-0">
                                <p className={cn('text-xs font-semibold', !done && !active && 'text-muted-foreground')}>{phase.label}</p>
                                {active && <p className="text-muted-foreground hidden text-xs sm:block">{phase.hint}</p>}
                            </div>
                        </div>
                    </li>
                );
            })}
        </ol>
    );
}
