import { CircuitProgress } from '@/components/circuit-progress';
import { DossierHistory } from '@/components/dossier-history';
import { FlashMessage } from '@/components/flash-message';
import { FormRenderer } from '@/components/form-renderer/form-renderer';
import { ReviewPanel } from '@/components/review-panel';
import { StateBadge } from '@/components/state-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { WorkflowSteps } from '@/components/workflow-steps';
import AppLayout from '@/layouts/app-layout';
import { formatLongDateTime } from '@/lib/format';
import type { BreadcrumbItem } from '@/types';
import type { CircuitStep, Contact, DossierPageProps, HistoryEvent, Review } from '@/types/dossier';
import { Head, Link, router } from '@inertiajs/react';
import { Ban, Pencil, RotateCcw, ShieldAlert, ShieldCheck } from 'lucide-react';

interface ShowProps extends DossierPageProps {
    steps: CircuitStep[];
    reviews: Review[];
    snapshot: { sha256: string; intact: boolean; created_at: string } | null;
    history: HistoryEvent[];
    contacts: Contact[];
    can: { edit: boolean; review: boolean; reopen: boolean; manage: boolean };
}

export default function DossierShow({ dossier, schema, workflow, attachments, steps, reviews, snapshot, history, contacts, can }: ShowProps) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Dossiers', href: '/dossiers' },
        { title: dossier.reference, href: route('dossiers.show', dossier.id) },
    ];
    const lastReview = reviews[0];

    const cancel = () => {
        const reason = window.prompt("Motif de l'annulation (facultatif) :");
        if (reason === null) return;
        router.post(route('dossiers.cancel', dossier.id), { reason }, { preserveScroll: true });
    };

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
                                <Button variant="outline" onClick={cancel}>
                                    <Ban className="size-4" /> Annuler le dossier
                                </Button>
                            )}
                        </div>
                    </div>

                    <FlashMessage />

                    {lastReview?.decision === 'rejected' && (
                        <Alert variant="destructive">
                            <AlertTitle>Validation refusée par {lastReview.reviewer}</AlertTitle>
                            {lastReview.comment && <AlertDescription>« {lastReview.comment} »</AlertDescription>}
                        </Alert>
                    )}

                    {can.review && <ReviewPanel dossierId={dossier.id} workflow={workflow} contacts={contacts} />}

                    <FormRenderer schema={schema} values={dossier.data} attachments={attachments} readOnly />
                </div>

                <aside className="space-y-4 lg:sticky lg:top-4 lg:self-start">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">Circuit de signature</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            {steps.length > 0 ? <CircuitProgress steps={steps} canManage={can.manage} /> : <WorkflowSteps workflow={workflow} />}
                            {snapshot && (
                                <div className="bg-muted/50 flex items-start gap-2 rounded-md p-2 text-xs">
                                    {snapshot.intact ? (
                                        <ShieldCheck className="size-4 shrink-0 text-emerald-600" />
                                    ) : (
                                        <ShieldAlert className="size-4 shrink-0 text-red-600" />
                                    )}
                                    <div className="min-w-0">
                                        <p className="font-medium">{snapshot.intact ? 'Version figée intacte' : 'Version figée altérée !'}</p>
                                        <p className="text-muted-foreground truncate font-mono" title={snapshot.sha256}>
                                            SHA-256 {snapshot.sha256}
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
