import { FlashMessage } from '@/components/flash-message';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import type { BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { FileUp, LoaderCircle } from 'lucide-react';
import { useRef } from 'react';

interface VersionRow {
    id: number;
    number: number;
    status: 'draft' | 'published' | 'archived';
    published_at: string | null;
    blockers: number;
}

interface TemplateRow {
    id: number;
    name: string;
    description: string | null;
    versions: VersionRow[];
}

interface ImportRow {
    id: number;
    name: string;
    status: 'pending' | 'analyzing' | 'done' | 'failed';
    error: string | null;
    created_at: string;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Modèles', href: '/templates' }];
const importStatus: Record<ImportRow['status'], string> = { pending: 'En attente', analyzing: 'Analyse…', done: 'Analysé', failed: 'Échec' };

export default function TemplatesIndex({ templates, imports }: { templates: TemplateRow[]; imports: ImportRow[] }) {
    const input = useRef<HTMLInputElement>(null);
    const form = useForm<{ document: File | null }>({ document: null });

    const upload = (file: File) => {
        form.setData('document', file);
        form.transform(() => ({ document: file }));
        form.post(route('templates.import'), { forceFormData: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Modèles" />
            <div className="mx-auto w-full max-w-6xl space-y-6 p-4">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Modèles de formulaires</h1>
                        <p className="text-muted-foreground">
                            Importez un Word : le LLM propose le formulaire et son circuit, vous vérifiez puis publiez.
                        </p>
                    </div>
                    <div>
                        <input
                            ref={input}
                            type="file"
                            accept=".docx,application/vnd.openxmlformats-officedocument.wordprocessingml.document"
                            className="hidden"
                            onChange={(e) => {
                                const file = e.target.files?.[0];
                                if (file) upload(file);
                                e.target.value = '';
                            }}
                        />
                        <Button onClick={() => input.current?.click()} disabled={form.processing}>
                            {form.processing ? <LoaderCircle className="size-4 animate-spin" /> : <FileUp className="size-4" />}
                            {form.processing ? 'Analyse en cours…' : 'Importer un Word'}
                        </Button>
                    </div>
                </div>

                {form.processing && (
                    <p className="text-muted-foreground text-sm">
                        Extraction du document et analyse par le LLM : cela peut prendre jusqu'à une minute.
                    </p>
                )}
                <InputError message={form.errors.document} />
                <FlashMessage />

                <div className="grid gap-4 md:grid-cols-2">
                    {templates.map((template) => (
                        <Card key={template.id}>
                            <CardHeader>
                                <CardTitle className="text-base">{template.name}</CardTitle>
                                {template.description && <CardDescription>{template.description}</CardDescription>}
                            </CardHeader>
                            <CardContent>
                                <ul className="divide-y text-sm">
                                    {template.versions.map((version) => (
                                        <li key={version.id} className="flex items-center justify-between gap-3 py-2">
                                            <div className="flex items-center gap-2">
                                                <span className="font-medium">v{version.number}</span>
                                                {version.status === 'published' && <Badge>Publiée</Badge>}
                                                {version.status === 'draft' && <Badge variant="secondary">Brouillon</Badge>}
                                                {version.status === 'archived' && <Badge variant="outline">Archivée</Badge>}
                                                {version.status === 'draft' && version.blockers > 0 && (
                                                    <span className="text-xs text-amber-700 dark:text-amber-400">
                                                        {version.blockers} point(s) à décider
                                                    </span>
                                                )}
                                                {version.published_at && (
                                                    <span className="text-muted-foreground text-xs">{formatDateTime(version.published_at)}</span>
                                                )}
                                            </div>
                                            <Button variant={version.status === 'draft' ? 'default' : 'outline'} size="sm" asChild>
                                                <Link href={route('versions.edit', version.id)}>
                                                    {version.status === 'draft' ? 'Vérifier' : 'Voir'}
                                                </Link>
                                            </Button>
                                        </li>
                                    ))}
                                </ul>
                            </CardContent>
                        </Card>
                    ))}
                </div>

                {imports.length > 0 && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">Derniers imports</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <ul className="divide-y text-sm">
                                {imports.map((item) => (
                                    <li key={item.id} className="flex items-center justify-between gap-3 py-2">
                                        <div className="min-w-0">
                                            <p className="truncate font-medium">{item.name}</p>
                                            {item.error && <p className="text-destructive truncate text-xs">{item.error}</p>}
                                        </div>
                                        <div className="flex shrink-0 items-center gap-3">
                                            <span className="text-muted-foreground text-xs">{formatDateTime(item.created_at)}</span>
                                            <Badge variant={item.status === 'failed' ? 'destructive' : 'secondary'}>
                                                {importStatus[item.status]}
                                            </Badge>
                                            <Button variant="ghost" size="sm" asChild>
                                                <Link href={route('imports.show', item.id)}>Détails</Link>
                                            </Button>
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        </CardContent>
                    </Card>
                )}
            </div>
        </AppLayout>
    );
}
