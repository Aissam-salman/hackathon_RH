import { ConfirmDialog } from '@/components/confirm-dialog';
import { ImportProgress, type ImportState } from '@/components/import-progress';
import InputError from '@/components/input-error';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { WordDropZone } from '@/components/word-drop-zone';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { AlertCircle, FileQuestion, FileUp, LoaderCircle, RotateCw, Sparkles, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

interface Props {
    document: ImportState & { id: number; name: string; error: string | null; model: string | null };
    proposals: { version_id: number; name: string; field_count: number; step_count: number; blockers: number; notes: string[]; status: string }[];
}

export default function ImportShow({ document, proposals }: Props) {
    const running = document.status === 'pending' || document.status === 'analyzing';
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Modèles', href: '/templates' },
        { title: document.name, href: route('imports.show', document.id) },
    ];
    const input = useRef<HTMLInputElement>(null);
    const replace = useForm<{ document: File | null; replaces: number }>({ document: null, replaces: document.id });
    const [confirmCancel, setConfirmCancel] = useState(false);
    const [cancelling, setCancelling] = useState(false);
    const { errors } = usePage<{ errors: Record<string, string> }>().props;

    // A document with no question at all is not a form (specification, letter…).
    const forms = proposals.filter((p) => p.field_count > 0);
    const notAForm = document.status === 'done' && forms.length === 0;
    const busy = document.status === 'analyzing' || replace.processing || cancelling;

    // When analysis runs on a queue worker, poll until it finishes.
    useEffect(() => {
        if (!running) return;
        const timer = window.setInterval(() => router.reload({ only: ['document', 'proposals'] }), 2000);
        return () => window.clearInterval(timer);
    }, [running]);

    const [dropError, setDropError] = useState<string | null>(null);
    const replaceWith = (file: File) => {
        setDropError(null);
        replace.transform(() => ({ document: file, replaces: document.id }));
        replace.post(route('templates.import'), { forceFormData: true });
    };

    const cancel = () =>
        router.delete(route('imports.cancel', document.id), { onStart: () => setCancelling(true), onFinish: () => setCancelling(false) });

    const actions = (size: 'sm' | 'default') => (
        <div className="flex flex-wrap gap-2">
            <Button variant={notAForm ? 'brand' : 'outline'} size={size} onClick={() => input.current?.click()} disabled={busy}>
                {replace.processing ? <LoaderCircle className="size-4 animate-spin" /> : <FileUp className="size-4" />}
                Changer de document
            </Button>
            <Button variant="ghost" size={size} onClick={() => setConfirmCancel(true)} disabled={busy}>
                <X className="size-4" /> Annuler l'import
            </Button>
        </div>
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Import — ${document.name}`} />
            <input
                ref={input}
                type="file"
                accept=".docx,application/vnd.openxmlformats-officedocument.wordprocessingml.document"
                className="hidden"
                onChange={(e) => {
                    const file = e.target.files?.[0];
                    e.target.value = '';
                    if (file) replaceWith(file);
                }}
            />
            <div className="mx-auto w-full max-w-4xl space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="min-w-0">
                        <h1 className="text-2xl font-semibold tracking-tight">{document.name}</h1>
                        {document.model && (
                            <p className="text-muted-foreground flex items-center gap-1 text-sm">
                                <Sparkles className="size-3" /> analysé par {document.model}
                            </p>
                        )}
                    </div>
                    {!notAForm && actions('sm')}
                </div>

                <InputError message={errors.import ?? Object.values(replace.errors as Record<string, string>)[0] ?? dropError ?? undefined} />

                {running && <ImportProgress state={document} />}

                {document.status === 'failed' && (
                    <Alert variant="destructive">
                        <AlertCircle className="size-4" />
                        <AlertTitle>L'analyse a échoué</AlertTitle>
                        <AlertDescription className="space-y-3">
                            <p>{document.error}</p>
                            <p>Le document est conservé : vous pouvez relancer l'analyse.</p>
                            <Button variant="outline" size="sm" onClick={() => router.post(route('imports.reanalyze', document.id))}>
                                <RotateCw className="size-4" /> Relancer l'analyse
                            </Button>
                        </AlertDescription>
                    </Alert>
                )}

                {notAForm && (
                    <div className="flex flex-col items-center gap-3 rounded-lg border border-dashed px-6 py-12 text-center">
                        <FileQuestion className="text-muted-foreground size-10" />
                        <h2 className="text-lg font-semibold">Ce document ne ressemble pas à un formulaire</h2>
                        <p className="text-muted-foreground max-w-md">
                            Aucune question à remplir n'y a été trouvée. Choisissez (ou glissez ici) le bon fichier Word, ou annulez cet import : rien
                            ne sera conservé.
                        </p>
                        <div className="mt-2">{actions('default')}</div>
                    </div>
                )}

                {document.status === 'done' && forms.length > 0 && (
                    <>
                        {forms.length > 1 && (
                            <Alert>
                                <AlertDescription>
                                    Ce document contient {forms.length} formulaires : ils sont proposés séparément, à vérifier un par un.
                                </AlertDescription>
                            </Alert>
                        )}
                        <div className="grid gap-4">
                            {forms.map((proposal) => (
                                <Card key={proposal.version_id}>
                                    <CardHeader>
                                        <CardTitle className="text-base">{proposal.name}</CardTitle>
                                        <CardDescription>
                                            {proposal.field_count} champs · {proposal.step_count} étapes ·{' '}
                                            {proposal.blockers > 0 ? `${proposal.blockers} point(s) à vérifier` : 'prêt à publier'}
                                        </CardDescription>
                                    </CardHeader>
                                    <CardContent className="space-y-3">
                                        <Button asChild>
                                            <Link href={route('versions.edit', proposal.version_id)} data-tour="review-link">
                                                Vérifier et corriger
                                            </Link>
                                        </Button>
                                    </CardContent>
                                </Card>
                            ))}
                        </div>
                    </>
                )}
            </div>

            <WordDropZone
                label="Déposez le bon document Word"
                multiple={false}
                onFiles={([file]) => replaceWith(file)}
                onRejected={setDropError}
                disabled={busy}
            />
            <ConfirmDialog
                open={confirmCancel}
                onOpenChange={setConfirmCancel}
                title={`Annuler l'import de « ${document.name} » ?`}
                description={<p>Le fichier et les brouillons proposés par l'IA seront supprimés. Vos modèles publiés ne sont pas touchés.</p>}
                confirmLabel="Annuler l'import"
                tone="danger"
                onConfirm={() => {
                    setConfirmCancel(false);
                    cancel();
                }}
            />
        </AppLayout>
    );
}
