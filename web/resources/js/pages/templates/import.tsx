import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { AlertCircle, LoaderCircle, RotateCw, Sparkles } from 'lucide-react';
import { useEffect } from 'react';

interface Props {
    document: { id: number; name: string; status: 'pending' | 'analyzing' | 'done' | 'failed'; error: string | null; model: string | null };
    proposals: { version_id: number; name: string; field_count: number; step_count: number; blockers: number; notes: string[]; status: string }[];
}

export default function ImportShow({ document, proposals }: Props) {
    const running = document.status === 'pending' || document.status === 'analyzing';
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Modèles', href: '/templates' },
        { title: document.name, href: route('imports.show', document.id) },
    ];

    // When analysis runs on a queue worker, poll until it finishes.
    useEffect(() => {
        if (!running) return;
        const timer = window.setInterval(() => router.reload({ only: ['document', 'proposals'] }), 3000);
        return () => window.clearInterval(timer);
    }, [running]);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Import — ${document.name}`} />
            <div className="mx-auto w-full max-w-4xl space-y-6 p-4">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">{document.name}</h1>
                    {document.model && (
                        <p className="text-muted-foreground flex items-center gap-1 text-sm">
                            <Sparkles className="size-3" /> analysé par {document.model}
                        </p>
                    )}
                </div>

                {running && (
                    <Alert>
                        <LoaderCircle className="size-4 animate-spin" />
                        <AlertDescription>Analyse en cours…</AlertDescription>
                    </Alert>
                )}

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

                {document.status === 'done' && (
                    <>
                        {proposals.length > 1 && (
                            <Alert>
                                <AlertDescription>
                                    Ce document contient {proposals.length} formulaires : ils sont proposés séparément, à vérifier un par un.
                                </AlertDescription>
                            </Alert>
                        )}
                        <div className="grid gap-4">
                            {proposals.map((proposal) => (
                                <Card key={proposal.version_id}>
                                    <CardHeader>
                                        <CardTitle className="text-base">{proposal.name}</CardTitle>
                                        <CardDescription>
                                            {proposal.field_count} champs · {proposal.step_count} étapes ·{' '}
                                            {proposal.blockers > 0 ? `${proposal.blockers} point(s) à décider` : 'prêt à publier'}
                                        </CardDescription>
                                    </CardHeader>
                                    <CardContent className="space-y-3">
                                        {proposal.notes.length > 0 && (
                                            <ul className="text-muted-foreground list-disc space-y-1 pl-4 text-sm">
                                                {proposal.notes.map((note, i) => (
                                                    <li key={i}>{note}</li>
                                                ))}
                                            </ul>
                                        )}
                                        <Button asChild>
                                            <Link href={route('versions.edit', proposal.version_id)}>Vérifier et corriger</Link>
                                        </Button>
                                    </CardContent>
                                </Card>
                            ))}
                        </div>
                    </>
                )}
            </div>
        </AppLayout>
    );
}
