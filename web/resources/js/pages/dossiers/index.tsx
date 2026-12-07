import { FlashMessage } from '@/components/flash-message';
import { StateBadge } from '@/components/state-badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { BreadcrumbItem } from '@/types';
import type { DossierState } from '@/types/dossier';
import { Head, Link, usePoll } from '@inertiajs/react';
import { Inbox, Play } from 'lucide-react';
import { useMemo, useState } from 'react';

interface DossierRow {
    id: string;
    reference: string;
    template: string;
    requester: string;
    employee: string | null;
    state: DossierState;
    waiting_for: string | null;
    signed: number;
    total_steps: number;
    editable: boolean;
    reviewable: boolean;
    updated_at: string;
}

type Filter = 'en-cours' | 'a-valider' | 'remplissage' | 'signature' | 'termines';

const FINAL = ['completed', 'signature_refused', 'cancelled'];
const STOPPED = ['signature_refused', 'cancelled'];

const filters: { key: Filter; label: string; match: (d: DossierRow) => boolean }[] = [
    { key: 'en-cours', label: 'En cours', match: (d) => !FINAL.includes(d.state.name) },
    { key: 'a-valider', label: 'À valider', match: (d) => d.reviewable },
    { key: 'remplissage', label: 'En remplissage', match: (d) => ['draft', 'validation_rejected'].includes(d.state.name) },
    { key: 'signature', label: 'En signature', match: (d) => d.state.name === 'pending_signature' },
    { key: 'termines', label: 'Arrêtés', match: (d) => STOPPED.includes(d.state.name) },
];

export default function DossiersIndex({ dossiers, is_hr }: { dossiers: DossierRow[]; is_hr: boolean }) {
    // Keep the list current without reloading the page.
    usePoll(8000, { only: ['dossiers'] });
    const initial = (new URLSearchParams(window.location.search).get('filtre') as Filter | null) ?? 'en-cours';
    const [filter, setFilter] = useState<Filter>(filters.some((f) => f.key === initial) ? initial : 'en-cours');
    const title = is_hr ? 'Processus en cours' : 'Mes dossiers';
    const breadcrumbs: BreadcrumbItem[] = [{ title, href: '/dossiers' }];

    const counts = useMemo(() => Object.fromEntries(filters.map((f) => [f.key, dossiers.filter(f.match).length])), [dossiers]);
    const rows = dossiers.filter(filters.find((f) => f.key === filter)!.match);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={title} />
            <div className="mx-auto w-full max-w-6xl space-y-5 p-4">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <h1 className="text-2xl font-semibold tracking-tight">{title}</h1>
                    {is_hr && (
                        <Button variant="brand" asChild>
                            <Link href={route('templates.index')}>
                                <Play className="size-4" /> Lancer un processus
                            </Link>
                        </Button>
                    )}
                </div>

                <FlashMessage />

                <div className="flex flex-wrap gap-2" role="tablist">
                    {filters
                        .filter((f) => is_hr || f.key !== 'a-valider' || counts['a-valider'] > 0)
                        .map((f) => (
                            <button
                                key={f.key}
                                type="button"
                                role="tab"
                                aria-selected={filter === f.key}
                                onClick={() => setFilter(f.key)}
                                className={cn(
                                    'rounded-full border px-3 py-1.5 text-sm font-medium transition-colors',
                                    filter === f.key
                                        ? 'border-brand-ink bg-brand-ink dark:border-brand-yellow dark:bg-brand-yellow dark:text-brand-ink text-white'
                                        : 'hover:bg-accent',
                                )}
                            >
                                {f.label}
                                <span
                                    className={cn(
                                        'ml-1.5 tabular-nums',
                                        f.key === 'a-valider' &&
                                            counts[f.key] > 0 &&
                                            filter !== f.key &&
                                            'text-brand-ink bg-brand-yellow rounded-full px-1.5',
                                    )}
                                >
                                    {counts[f.key]}
                                </span>
                            </button>
                        ))}
                </div>

                {rows.length === 0 ? (
                    <div className="text-muted-foreground flex flex-col items-center gap-2 rounded-lg border border-dashed py-14 text-center">
                        <Inbox className="size-7" />
                        <p>Rien ici pour le moment.</p>
                        {is_hr && filter === 'en-cours' && <p className="text-sm">Lancez un processus depuis la page « Modèles ».</p>}
                    </div>
                ) : (
                    <ul className="divide-y rounded-lg border">
                        {rows.map((d) => (
                            <li key={d.id} className="flex flex-wrap items-center gap-4 p-4">
                                <div className="min-w-0 flex-1 space-y-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <p className="font-medium">{d.template}</p>
                                        <StateBadge state={d.state} />
                                    </div>
                                    <p className="text-muted-foreground text-sm">
                                        {d.employee ? `Concerne ${d.employee}` : `Rempli par ${d.requester}`}
                                        {d.waiting_for && ` · en attente de ${d.waiting_for}`}
                                    </p>
                                    {d.total_steps > 0 && (
                                        <div className="flex max-w-xs items-center gap-2">
                                            <div className="bg-brand-mist h-1.5 flex-1 overflow-hidden rounded-full dark:bg-white/10">
                                                <div
                                                    className="bg-brand-ink dark:bg-brand-yellow h-full rounded-full"
                                                    style={{ width: `${(d.signed / d.total_steps) * 100}%` }}
                                                />
                                            </div>
                                            <span className="text-muted-foreground text-xs tabular-nums">
                                                {d.signed}/{d.total_steps} signatures
                                            </span>
                                        </div>
                                    )}
                                </div>
                                <span className="text-muted-foreground hidden text-xs sm:block">{formatDateTime(d.updated_at)}</span>
                                {d.reviewable ? (
                                    <Button variant="brand" size="sm" asChild>
                                        <Link href={route('dossiers.show', d.id)}>Valider</Link>
                                    </Button>
                                ) : d.editable ? (
                                    <Button size="sm" asChild>
                                        <Link href={route('dossiers.edit', d.id)}>Continuer</Link>
                                    </Button>
                                ) : (
                                    <Button variant="outline" size="sm" asChild>
                                        <Link href={route('dossiers.show', d.id)}>Ouvrir</Link>
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </AppLayout>
    );
}
