import { formatDateTime } from '@/lib/format';
import type { HistoryEvent } from '@/types/dossier';

export const historyLabels: Record<string, string> = {
    'dossier.created': 'Dossier créé',
    'dossier.submitted': 'Formulaire soumis',
    'dossier.validated': 'Formulaire validé et figé',
    'dossier.validation_rejected': 'Validation refusée',
    'dossier.reopened': 'Dossier rouvert pour correction',
    'step.invited': 'Signataire invité',
    'step.resent': 'Lien renvoyé',
    'step.signed': 'Signé',
    'step.refused': 'Signature refusée',
    'dossier.completed': 'Circuit terminé',
    'dossier.cancelled': 'Dossier annulé',
    'dossier.distributed': 'Formulaire envoyé à remplir',
    'dossier.pdf_exported': 'PDF téléchargé',
};

export function historyDetail(event: HistoryEvent): string | null {
    const p = event.payload ?? {};
    if (event.event === 'step.invited') return `${p.role} — ${p.email}`;
    if (event.event === 'step.signed' && p.via === 'submission') return `${p.role} — ${p.signer_name}, en soumettant le formulaire`;
    if (event.event === 'step.signed' || event.event === 'step.refused') return `${p.role} — ${p.signer_name}`;
    if (typeof p.comment === 'string' && p.comment) return `« ${p.comment} »`;
    if (typeof p.reason === 'string' && p.reason) return `« ${p.reason} »`;
    return null;
}

/** Timestamped, hash-chained audit trail of the dossier (CDC 6.3). */
export function DossierHistory({ events }: { events: HistoryEvent[] }) {
    return (
        <ol className="relative space-y-4 border-l pl-4">
            {events.map((event) => (
                <li key={event.id} className="text-sm">
                    <span className="bg-background absolute -left-[5px] mt-1.5 size-2.5 rounded-full border" />
                    <p className="font-medium">{historyLabels[event.event] ?? event.event}</p>
                    {historyDetail(event) && <p className="text-muted-foreground">{historyDetail(event)}</p>}
                    <p className="text-muted-foreground text-xs">
                        {formatDateTime(event.occurred_at)}
                        {event.actor && ` · ${event.actor}`}
                    </p>
                </li>
            ))}
        </ol>
    );
}
