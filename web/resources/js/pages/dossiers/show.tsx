import { FlashMessage } from '@/components/flash-message';
import { FormRenderer } from '@/components/form-renderer/form-renderer';
import { StateBadge } from '@/components/state-badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { WorkflowSteps } from '@/components/workflow-steps';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';
import type { DossierPageProps } from '@/types/dossier';
import { Head, Link } from '@inertiajs/react';
import { Pencil } from 'lucide-react';

const dateFormat = new Intl.DateTimeFormat('fr-FR', { dateStyle: 'long', timeStyle: 'short' });

export default function DossierShow({ dossier, schema, workflow, attachments, editable }: DossierPageProps & { editable: boolean }) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Dossiers', href: '/dossiers' },
        { title: dossier.reference, href: route('dossiers.show', dossier.id) },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${dossier.template} — ${dossier.reference}`} />
            <div className="mx-auto grid w-full max-w-6xl gap-6 p-4 lg:grid-cols-[1fr_18rem]">
                <div className="min-w-0 space-y-6">
                    <div className="flex flex-wrap items-start justify-between gap-4">
                        <div className="space-y-1">
                            <div className="flex flex-wrap items-center gap-3">
                                <h1 className="text-2xl font-semibold tracking-tight">{schema.title}</h1>
                                <StateBadge state={dossier.state} />
                            </div>
                            <p className="text-muted-foreground text-sm">
                                {dossier.reference} · {dossier.requester}
                                {dossier.submitted_at && ` · soumis le ${dateFormat.format(new Date(dossier.submitted_at))}`}
                            </p>
                        </div>
                        {editable && (
                            <Button asChild>
                                <Link href={route('dossiers.edit', dossier.id)}>
                                    <Pencil className="size-4" /> Modifier
                                </Link>
                            </Button>
                        )}
                    </div>

                    <FlashMessage />

                    <FormRenderer schema={schema} values={dossier.data} attachments={attachments} readOnly />
                </div>

                <aside className="space-y-4 lg:sticky lg:top-4 lg:self-start">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">Circuit de signature</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <WorkflowSteps workflow={workflow} />
                        </CardContent>
                    </Card>
                </aside>
            </div>
        </AppLayout>
    );
}
