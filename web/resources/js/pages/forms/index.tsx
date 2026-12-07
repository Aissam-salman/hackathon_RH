import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';
import { FileText, LoaderCircle, PenLine } from 'lucide-react';
import { useState } from 'react';

interface CatalogForm {
    id: number;
    name: string;
    description: string | null;
    field_count: number;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Formulaires', href: '/formulaires' }];

/** Forms an employee can fill in on their own; HR validates them, then the template's signatures follow. */
export default function FormsCatalog({ templates }: { templates: CatalogForm[] }) {
    const [starting, setStarting] = useState<number | null>(null);

    const fill = (id: number) => router.post(route('dossiers.store', id), {}, { onStart: () => setStarting(id), onFinish: () => setStarting(null) });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Formulaires" />
            <div className="mx-auto w-full max-w-4xl space-y-6 p-4">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">Formulaires</h1>
                    <p className="text-muted-foreground">
                        Remplissez un formulaire et envoyez-le aux RH. Après leur vérification, les signatures se font par e-mail.
                    </p>
                </div>

                {templates.length === 0 ? (
                    <div className="text-muted-foreground flex flex-col items-center gap-2 rounded-lg border border-dashed py-14 text-center">
                        <FileText className="size-7" />
                        <p>Aucun formulaire n'est disponible pour le moment.</p>
                    </div>
                ) : (
                    <ul className="divide-y rounded-lg border">
                        {templates.map((template) => (
                            <li key={template.id} className="flex flex-wrap items-center gap-4 p-4">
                                <FileText className="text-muted-foreground size-5 shrink-0" />
                                <div className="min-w-0 flex-1">
                                    <p className="font-medium">{template.name}</p>
                                    <p className="text-muted-foreground text-sm">{template.description ?? `${template.field_count} questions`}</p>
                                </div>
                                <Button variant="brand" onClick={() => fill(template.id)} disabled={starting !== null}>
                                    {starting === template.id ? <LoaderCircle className="size-4 animate-spin" /> : <PenLine className="size-4" />}
                                    Remplir
                                </Button>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </AppLayout>
    );
}
