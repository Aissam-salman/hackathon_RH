import { Button } from '@/components/ui/button';
import { Card, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import { useState } from 'react';

interface TemplateCard {
    id: number;
    name: string;
    description: string | null;
    version: number;
    field_count: number;
    step_count: number;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Nouveau dossier', href: '/forms' }];

export default function FormsIndex({ templates }: { templates: TemplateCard[] }) {
    const [starting, setStarting] = useState<number | null>(null);

    const start = (id: number) => {
        setStarting(id);
        router.post(route('dossiers.store', id), {}, { onFinish: () => setStarting(null) });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Nouveau dossier" />
            <div className="mx-auto w-full max-w-5xl space-y-6 p-4">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">Nouveau dossier</h1>
                    <p className="text-muted-foreground">Choisissez le formulaire à remplir.</p>
                </div>

                {templates.length === 0 ? (
                    <p className="text-muted-foreground">Aucun formulaire publié pour le moment.</p>
                ) : (
                    <div className="grid gap-4 md:grid-cols-2">
                        {templates.map((template) => (
                            <Card key={template.id} className="flex flex-col">
                                <CardHeader className="flex-1">
                                    <FileText className="text-muted-foreground mb-2 size-5" />
                                    <CardTitle className="text-base">{template.name}</CardTitle>
                                    <CardDescription>
                                        {template.description ?? `${template.field_count} champs · ${template.step_count} étapes de signature`}
                                    </CardDescription>
                                </CardHeader>
                                <CardFooter className="justify-between">
                                    <span className="text-muted-foreground text-xs">Version {template.version}</span>
                                    <Button onClick={() => start(template.id)} disabled={starting !== null}>
                                        {starting === template.id ? 'Création…' : 'Commencer'}
                                    </Button>
                                </CardFooter>
                            </Card>
                        ))}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
