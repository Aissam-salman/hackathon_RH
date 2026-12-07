import { CircuitProgress } from '@/components/circuit-progress';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { DossierHistory } from '@/components/dossier-history';
import { DossierStepper } from '@/components/dossier-stepper';
import { FlashMessage } from '@/components/flash-message';
import { FormRenderer } from '@/components/form-renderer/form-renderer';
import { ReviewPanel } from '@/components/review-panel';
import { StateBadge } from '@/components/state-badge';
import { TimedAlert } from '@/components/timed-alert';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { WorkflowSteps } from '@/components/workflow-steps';
import AppLayout from '@/layouts/app-layout';
import { formatLongDateTime } from '@/lib/format';
import type { BreadcrumbItem } from '@/types';
import type { CircuitStep, Contact, DossierPageProps, HistoryEvent, Review } from '@/types/dossier';
import { Head, Link, router, usePage, usePoll } from '@inertiajs/react';
import { Ban, FileDown, Pencil, RotateCcw, ShieldAlert, ShieldCheck } from 'lucide-react';
import { useEffect, useState } from 'react';

interface ShowProps extends DossierPageProps {
    steps: CircuitStep[];
    reviews: Review[];
    snapshot: { sha256: string; intact: boolean; created_at: string } | null;
    history: HistoryEvent[];
    contacts: Contact[];
    suggested_designations: Record<string, number>;
    can: { edit: boolean; review: boolean; reopen: boolean; manage: boolean };
}

export default function DossierShow({
    dossier,
    schema,
    workflow,
    attachments,
    steps,
    reviews,
    snapshot,
    history,
    contacts,
    suggested_designations,
    can,
}: ShowProps) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;

    // Live updates while the dossier is moving: signatures, validation and history appear without reloading.
    const live = !['completed', 'signature_refused', 'cancelled'].includes(dossier.state.name);
    const { start, stop } = usePoll(6000, { only: ['dossier', 'steps', 'reviews', 'snapshot', 'history', 'can'] }, { autoStart: false });
    useEffect(() => {
        if (live) start();
        else stop();
        return stop;
    }, [live, start, stop]);
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Dossiers', href: '/dossiers' },
        { title: dossier.reference, href: route('dossiers.show', dossier.id) },
    ];
    const lastReview = reviews[0];

    const [confirmCancel, setConfirmCancel] = useState(false);
    const cancel = (reason: string) =>
        router.post(route('dossiers.cancel', dossier.id), { reason }, { preserveScroll: true, onFinish: () => setConfirmCancel(false) });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${dossier.template} — ${dossier.reference}`} />
            <div className="mx-auto grid w-full max-w-6xl gap-6 p-4 lg:grid-cols-[1fr_20rem]">
                <div className="min-w-0 space-y-6">
                    <div className="flex flex-wrap items-start justify-between gap-4">
                        <div className="space-y-1">
                            <div className="flex flex-wrap items-center gap-3">
                                <h1 className="text-2xl font-semibold tracking-tight">{schema.title}</h1>
                                <StateBadge state={dossier.state} />
                            </div>
                            <p className="text-muted-foreground text-sm">
                                {dossier.reference} · rempli par {dossier.requester}
                                {dossier.employee && ` · concerne ${dossier.employee.name}`}
                                {dossier.submitted_at && ` · soumis le ${formatLongDateTime(dossier.submitted_at)}`}
                            </p>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            {dossier.state.name === 'completed' && (
                                <Button variant="brand" asChild>
                                    <a href={route('dossiers.pdf', dossier.id)}>
                                        <FileDown className="size-4" /> Télécharger le PDF
                                    </a>
                                </Button>
                            )}
                            {can.edit && (
                                <Button asChild>
                                    <Link href={route('dossiers.edit', dossier.id)}>
                                        <Pencil className="size-4" /> Modifier
                                    </Link>
                                </Button>
                            )}
                            {can.reopen && (
                                <Button onClick={() => router.post(route('dossiers.reopen', dossier.id))}>
                                    <RotateCcw className="size-4" /> Corriger et resoumettre
                                </Button>
                            )}
                            {can.manage && (
                                <Button variant="outline" onClick={() => setConfirmCancel(true)}>
                                    <Ban className="size-4" /> Annuler le dossier
                                </Button>
                            )}
                        </div>
                    </div>

                    <FlashMessage />
                    {errors.pdf && (
                        <TimedAlert tone="error" resetKey={errors.pdf}>
                            {errors.pdf}
                        </TimedAlert>
                    )}

                    <DossierStepper state={dossier.state.name} />

                    <ConfirmDialog
                        open={confirmCancel}
                        onOpenChange={setConfirmCancel}
                        title="Annuler ce dossier ?"
                        description={
                            <>
                                <p>Les liens de signature encore actifs ne fonctionneront plus et aucune nouvelle signature ne sera possible.</p>
                                <p>Le dossier et son historique restent consultables.</p>
                            </>
                        }
                        reasonLabel="Motif de l'annulation (facultatif)"
                        confirmLabel="Annuler le dossier"
                        tone="danger"
                        onConfirm={cancel}
                    />

                    {lastReview?.decision === 'rejected' && (
                        <Alert variant="destructive">
                            <AlertTitle>Validation refusée par {lastReview.reviewer}</AlertTitle>
                            {lastReview.comment && <AlertDescription>« {lastReview.comment} »</AlertDescription>}
                        </Alert>
                    )}

                    {can.review && <ReviewPanel dossierId={dossier.id} workflow={workflow} contacts={contacts} suggested={suggested_designations} />}

                    <FormRenderer
                        schema={schema}
                        values={{ ...dossier.data, ...Object.assign({}, ...steps.map((s) => s.decision_data ?? {})) }}
                        signerRoles={Object.fromEntries(workflow.steps.map((s) => [s.id, s.role_label]))}
                        attachments={attachments}
                        readOnly
                    />
                </div>

                <aside className="space-y-4 lg:sticky lg:top-4 lg:self-start">
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center justify-between gap-2 text-base">
                                Circuit de signature
                                {live && (
                                    <span
                                        className="text-muted-foreground flex items-center gap-1.5 text-xs font-normal"
                                        title="La page se met à jour toute seule"
                                    >
                                        <span className="relative flex size-2">
                                            <span className="bg-brand-yellow absolute inline-flex size-full animate-ping rounded-full opacity-75" />
                                            <span className="bg-brand-yellow relative inline-flex size-2 rounded-full" />
                                        </span>
                                        en direct
                                    </span>
                                )}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4" data-tour="circuit">
                            {steps.length > 0 ? <CircuitProgress steps={steps} canManage={can.manage} /> : <WorkflowSteps workflow={workflow} />}
                            {snapshot && (
                                <div
                                    className="bg-muted/50 flex items-start gap-2 rounded-md p-2 text-xs"
                                    title={`Code de vérification : ${snapshot.sha256}`}
                                >
                                    {snapshot.intact ? (
                                        <ShieldCheck className="size-4 shrink-0 text-emerald-600" />
                                    ) : (
                                        <ShieldAlert className="size-4 shrink-0 text-red-600" />
                                    )}
                                    <div className="min-w-0">
                                        <p className="font-medium">{snapshot.intact ? 'Document protégé' : 'Attention : document modifié !'}</p>
                                        <p className="text-muted-foreground">
                                            {snapshot.intact
                                                ? 'Les signataires voient exactement la version validée ; toute modification serait détectée.'
                                                : 'Le contenu ne correspond plus à la version validée. Contactez le service RH.'}
                                        </p>
                                    </div>
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    {history.length > 0 && (
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">Historique</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <DossierHistory events={history} />
                            </CardContent>
                        </Card>
                    )}
                </aside>
            </div>
        </AppLayout>
    );
}
