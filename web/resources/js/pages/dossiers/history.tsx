import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { formatLongDateTime } from '@/lib/format';
import type { BreadcrumbItem } from '@/types';
import { Head, Link, usePoll } from '@inertiajs/react';
import { Archive, FileDown, Search } from 'lucide-react';
import { useMemo, useState } from 'react';

interface SignedDossier {
    id: string;
    reference: string;
    template: string;
    requester: string;
    employee: string | null;
    completed_at: string | null;
    signers: string[];
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Historique', href: '/historique' }];

/** Every fully signed form, with its final PDF one click away. */
export default function History({ dossiers }: { dossiers: SignedDossier[] }) {
    // Keep the list current without reloading the page.
    usePoll(15000, { only: ['dossiers'] });
    const [search, setSearch] = useState('');
    const rows = useMemo(() => {
        const q = search.trim().toLowerCase();
        return q === ''
            ? dossiers
            : dossiers.filter((d) => [d.template, d.reference, d.requester, d.employee ?? '', ...d.signers].join(' ').toLowerCase().includes(q));
    }, [dossiers, search]);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Historique" />
            <div className="mx-auto w-full max-w-6xl space-y-5 p-4">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Historique</h1>
                        <p className="text-muted-foreground">Les formulaires entièrement signés, prêts à être téléchargés en PDF.</p>
                    </div>
                    {dossiers.length > 0 && (
                        <div className="relative w-full max-w-xs">
                            <Search className="text-muted-foreground pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                            <Input
                                className="pl-9"
                                placeholder="Rechercher (formulaire, personne…)"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                            />
                        </div>
                    )}
                </div>

                {rows.length === 0 ? (
                    <div className="text-muted-foreground flex flex-col items-center gap-2 rounded-lg border border-dashed py-14 text-center">
                        <Archive className="size-7" />
                        <p>{dossiers.length === 0 ? 'Aucun formulaire entièrement signé pour le moment.' : 'Aucun résultat pour cette recherche.'}</p>
                    </div>
                ) : (
                    <ul className="divide-y rounded-lg border">
                        {rows.map((d) => (
                            <li key={d.id} className="flex flex-wrap items-center gap-4 p-4">
                                <div className="min-w-0 flex-1 space-y-1">
                                    <p className="font-medium">{d.template}</p>
                                    <p className="text-muted-foreground text-sm">
                                        {d.employee ? `Concerne ${d.employee}` : `Rempli par ${d.requester}`} · signé le{' '}
                                        {formatLongDateTime(d.completed_at)}
                                    </p>
                                    <p className="text-muted-foreground truncate text-xs">Signataires : {d.signers.join(', ')}</p>
                                </div>
                                <Button variant="outline" size="sm" asChild>
                                    <Link href={route('dossiers.show', d.id)}>Ouvrir</Link>
                                </Button>
                                <Button variant="brand" size="sm" asChild>
                                    <a href={route('dossiers.pdf', d.id)}>
                                        <FileDown className="size-4" /> PDF
                                    </a>
                                </Button>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </AppLayout>
    );
}
