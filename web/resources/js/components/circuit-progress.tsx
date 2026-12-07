import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { CircuitStep } from '@/types/dossier';
import { router } from '@inertiajs/react';
import { AlertTriangle, Check, Circle, Mail, RotateCw, X } from 'lucide-react';

const statusText: Record<CircuitStep['status'], string> = {
    waiting: 'En attente',
    invited: 'Invité(e) — décision attendue',
    signed: 'Signé',
    refused: 'Refusé',
    cancelled: 'Annulé',
};

function StatusIcon({ status }: { status: CircuitStep['status'] }) {
    const base = 'flex size-6 shrink-0 items-center justify-center rounded-full';

    switch (status) {
        case 'signed':
            return (
                <span className={cn(base, 'bg-emerald-600 text-white')}>
                    <Check className="size-3.5" />
                </span>
            );
        case 'refused':
            return (
                <span className={cn(base, 'bg-red-600 text-white')}>
                    <X className="size-3.5" />
                </span>
            );
        case 'invited':
            return (
                <span className={cn(base, 'bg-indigo-600 text-white')}>
                    <Mail className="size-3.5" />
                </span>
            );
        default:
            return (
                <span className={cn(base, 'text-muted-foreground border')}>
                    <Circle className="size-2" />
                </span>
            );
    }
}

/** Actual signing circuit of a dossier, with the active step and its delivery status. */
export function CircuitProgress({ steps, canManage }: { steps: CircuitStep[]; canManage: boolean }) {
    return (
        <ol className="space-y-4">
            {steps.map((step) => (
                <li key={step.id} className={cn('flex gap-3', step.status === 'cancelled' && 'opacity-60')}>
                    <StatusIcon status={step.status} />
                    <div className="min-w-0 flex-1 space-y-1 text-sm">
                        <p className="font-medium">
                            {step.role_label}
                            <span className="text-muted-foreground font-normal"> · {step.kind === 'approval' ? 'validation' : 'signature'}</span>
                        </p>
                        <p className="text-muted-foreground truncate" title={step.signer_email ?? undefined}>
                            {step.signer_name} {step.signer_email && <span className="text-xs">({step.signer_email})</span>}
                        </p>
                        <p className={cn('text-xs', step.status === 'refused' ? 'text-red-600' : 'text-muted-foreground')}>
                            {statusText[step.status]}
                            {step.decided_at && ` le ${formatDateTime(step.decided_at)}`}
                        </p>
                        {step.decision_comment && <p className="text-xs italic">« {step.decision_comment} »</p>}
                        {step.status === 'invited' && step.last_send_error && (
                            <p className="flex items-start gap-1 text-xs text-red-600">
                                <AlertTriangle className="mt-0.5 size-3 shrink-0" /> Échec d'envoi du lien : {step.last_send_error}
                            </p>
                        )}
                        {step.status === 'invited' && step.last_sent_at && (
                            <p className="text-muted-foreground text-xs">Lien envoyé le {formatDateTime(step.last_sent_at)}</p>
                        )}
                        {step.status === 'invited' && canManage && (
                            <Button
                                variant="outline"
                                size="sm"
                                className="mt-1 h-7"
                                onClick={() => router.post(route('steps.resend', step.id), {}, { preserveScroll: true })}
                            >
                                <RotateCw className="size-3" /> Renvoyer le lien
                            </Button>
                        )}
                    </div>
                </li>
            ))}
        </ol>
    );
}
