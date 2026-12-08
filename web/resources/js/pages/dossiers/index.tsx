import { FlashMessage } from '@/components/flash-message';
import { StateBadge } from '@/components/state-badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { BreadcrumbItem } from '@/types';
import type { DossierState } from '@/types/dossier';
import { Head, Link, usePoll } from '@inertiajs/react';
import { Archive, CheckCircle2, Columns3, Inbox, List, PenLine, Play, ShieldCheck, Signature } from 'lucide-react';
import { type ComponentType, useMemo, useState } from 'react';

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
type View = 'board' | 'list';

const FINAL = ['completed', 'signature_refused', 'cancelled'];
const STOPPED = ['signature_refused', 'cancelled'];
const FILLING = ['draft', 'validation_rejected'];
const SIGNING = ['validated', 'pending_signature'];

const filters: { key: Filter; label: string; match: (d: DossierRow) => boolean }[] = [
    { key: 'en-cours', label: 'En cours', match: (d) => !FINAL.includes(d.state.name) },
    { key: 'a-valider', label: 'À valider', match: (d) => d.reviewable },
    { key: 'remplissage', label: 'En remplissage', match: (d) => FILLING.includes(d.state.name) },
    { key: 'signature', label: 'En signature', match: (d) => SIGNING.includes(d.state.name) },
    { key: 'termines', label: 'Arrêtés', match: (d) => STOPPED.includes(d.state.name) },
];

/** Board columns follow the life of a process, left to right. */
const columns: { key: string; title: string; hint: string; icon: ComponentType<{ className?: string }>; match: (d: DossierRow) => boolean }[] = [
    { key: 'filling', title: 'À remplir', hint: 'Formulaire en cours de saisie', icon: PenLine, match: (d) => FILLING.includes(d.state.name) },
    { key: 'review', title: 'À valider', hint: 'Vérification par les RH', icon: ShieldCheck, match: (d) => d.state.name === 'pending_validation' },
    {
        key: 'signing',
        title: 'En signature',
        hint: 'Les signataires signent tour à tour',
        icon: Signature,
        match: (d) => SIGNING.includes(d.state.name),
    },
    { key: 'done', title: 'Signés', hint: 'Les plus récents', icon: CheckCircle2, match: (d) => d.state.name === 'completed' },
];

const DONE_SHOWN = 5;
const VIEW_KEY = 'stelogy-dossiers-view';

/** Where a row leads, and how the action is called. */
function action(d: DossierRow): { href: string; label: string; tone: 'brand' | 'default' | 'outline' } {
    if (d.reviewable) return { href: route('dossiers.show', d.id), label: 'Valider', tone: 'brand' };
    if (d.editable) return { href: route('dossiers.edit', d.id), label: 'Continuer', tone: 'default' };
    return { href: route('dossiers.show', d.id), label: 'Ouvrir', tone: 'outline' };
}

function Progress({ d }: { d: DossierRow }) {
    if (d.total_steps === 0) return null;
    return (
        <div className="flex items-center gap-2">
            <div className="bg-brand-mist h-1.5 flex-1 overflow-hidden rounded-full dark:bg-white/10">
                <div
                    className="bg-brand-ink dark:bg-brand-steel-light h-full rounded-full"
                    style={{ width: `${(d.signed / d.total_steps) * 100}%` }}
                />
            </div>
            <span className="text-muted-foreground text-xs tabular-nums">
                {d.signed}/{d.total_steps}
            </span>
        </div>
    );
}

export default function DossiersIndex({ dossiers, is_hr }: { dossiers: DossierRow[]; is_hr: boolean }) {
    // Keep the list current without reloading the page.
    usePoll(15000, { only: ['dossiers'] });
    const params = new URLSearchParams(window.location.search);
    const initial = params.get('filtre') as Filter | null;
    const [filter, setFilter] = useState<Filter>(filters.some((f) => f.key === initial) ? initial! : 'en-cours');
    // A link to a given filter opens the list; otherwise the last view used (board by default).
    const [view, setView] = useState<View>(() => (initial ? 'list' : ((window.localStorage.getItem(VIEW_KEY) as View | null) ?? 'board')));
    const title = is_hr ? 'Processus en cours' : 'Mes dossiers';
    const breadcrumbs: BreadcrumbItem[] = [{ title, href: '/dossiers' }];

    const counts = useMemo(() => Object.fromEntries(filters.map((f) => [f.key, dossiers.filter(f.match).length])), [dossiers]);
    const rows = dossiers.filter(filters.find((f) => f.key === filter)!.match);

    const switchView = (next: View) => {
        setView(next);
        window.localStorage.setItem(VIEW_KEY, next);
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={title} />
            <div className={cn('mx-auto w-full min-w-0 space-y-5 p-4', view === 'board' ? 'max-w-7xl' : 'max-w-6xl')}>
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <h1 className="page-title">{title}</h1>
                    <div className="flex flex-wrap items-center gap-2">
                        <div className="flex rounded-lg border p-0.5" role="group" aria-label="Affichage">
                            {(
                                [
                                    ['board', Columns3, 'Tableau'],
                                    ['list', List, 'Liste'],
                                ] as const
                            ).map(([key, Icon, label]) => (
                                <button
                                    key={key}
                                    type="button"
                                    onClick={() => switchView(key)}
                                    aria-pressed={view === key}
                                    className={cn(
                                        'flex items-center gap-1.5 rounded-md px-2.5 py-1.5 text-sm font-medium transition-colors',
                                        view === key
                                            ? 'bg-brand-ink dark:text-brand-ink text-white dark:bg-white'
                                            : 'text-muted-foreground hover:text-foreground',
                                    )}
                                >
                                    <Icon className="size-4" /> {label}
                                </button>
                            ))}
                        </div>
                        {is_hr && (
                            <Button variant="brand" asChild>
                                <Link href={route('templates.index')}>
                                    <Play className="size-4" /> Lancer un processus
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>

                <FlashMessage />

                {view === 'board' ? (
                    <Board
                        dossiers={dossiers}
                        stopped={counts['termines']}
                        onShowStopped={() => {
                            setFilter('termines');
                            switchView('list');
                        }}
                    />
                ) : (
                    <>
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
                                                ? 'border-brand-ink bg-brand-ink dark:text-brand-ink text-white dark:border-white dark:bg-white'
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
                                {rows.map((d) => {
                                    const next = action(d);
                                    return (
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
                                                <div className="max-w-xs">
                                                    <Progress d={d} />
                                                </div>
                                            </div>
                                            <span className="text-muted-foreground hidden text-xs sm:block">{formatDateTime(d.updated_at)}</span>
                                            <Button variant={next.tone} size="sm" asChild>
                                                <Link href={next.href}>{next.label}</Link>
                                            </Button>
                                        </li>
                                    );
                                })}
                            </ul>
                        )}
                    </>
                )}
            </div>
        </AppLayout>
    );
}

/** Kanban of the processes: one column per stage, each card opens the dossier (or its next action). */
function Board({ dossiers, stopped, onShowStopped }: { dossiers: DossierRow[]; stopped: number; onShowStopped: () => void }) {
    return (
        <div className="min-w-0 space-y-3">
            <div className="-mx-4 flex snap-x gap-4 overflow-x-auto px-4 pb-2 lg:grid lg:grid-cols-4 lg:overflow-visible">
                {columns.map((column) => {
                    const all = dossiers.filter(column.match);
                    const cards = column.key === 'done' ? all.slice(0, DONE_SHOWN) : all;
                    const Icon = column.icon;
                    return (
                        <section
                            key={column.key}
                            aria-label={column.title}
                            className="bg-muted/40 flex w-72 shrink-0 snap-start flex-col rounded-xl border lg:w-auto dark:bg-white/[0.03]"
                        >
                            <header className="flex items-center gap-2 border-b px-3 py-2.5">
                                <Icon className="text-muted-foreground size-4" />
                                <h2 className="text-sm font-semibold">{column.title}</h2>
                                <span
                                    className={cn(
                                        'ml-auto rounded-full px-2 text-xs font-semibold tabular-nums',
                                        column.key === 'review' && all.length > 0
                                            ? 'bg-brand-yellow text-brand-ink'
                                            : 'bg-muted text-muted-foreground',
                                    )}
                                >
                                    {all.length}
                                </span>
                            </header>
                            <div className="flex min-h-40 flex-1 flex-col gap-2 p-2">
                                {cards.length === 0 && <p className="text-muted-foreground px-2 py-6 text-center text-xs">{column.hint}</p>}
                                {cards.map((d) => (
                                    <BoardCard key={d.id} d={d} />
                                ))}
                                {column.key === 'done' && all.length > DONE_SHOWN && (
                                    <Link
                                        href={route('dossiers.history')}
                                        className="text-muted-foreground hover:text-foreground px-2 py-1 text-xs underline"
                                    >
                                        Voir les {all.length} dans l'historique
                                    </Link>
                                )}
                            </div>
                        </section>
                    );
                })}
            </div>
            {stopped > 0 && (
                <button
                    type="button"
                    onClick={onShowStopped}
                    className="text-muted-foreground hover:text-foreground flex items-center gap-1.5 text-sm"
                >
                    <Archive className="size-4" /> {stopped} processus arrêté{stopped > 1 ? 's' : ''} (refus ou annulation)
                </button>
            )}
        </div>
    );
}

function BoardCard({ d }: { d: DossierRow }) {
    const next = action(d);
    return (
        <Link
            href={next.href}
            className={cn(
                'bg-background hover:border-brand-steel block space-y-2 rounded-lg border p-3 text-left shadow-xs transition-colors',
                d.reviewable && 'border-brand-yellow/70',
            )}
        >
            <div className="flex items-start justify-between gap-2">
                <p className="line-clamp-2 text-sm leading-snug font-medium">{d.template}</p>
            </div>
            <p className="text-muted-foreground text-xs">{d.employee ? `Concerne ${d.employee}` : `Rempli par ${d.requester}`}</p>
            {d.waiting_for && (
                <p className="text-xs">
                    <span className="text-muted-foreground">En attente de </span>
                    <span className="font-medium">{d.waiting_for}</span>
                </p>
            )}
            {d.state.name === 'validation_rejected' && <StateBadge state={d.state} />}
            <Progress d={d} />
            <div className="flex items-center justify-between gap-2 pt-1">
                <span className="text-muted-foreground text-[11px]">{formatDateTime(d.updated_at)}</span>
                {(d.reviewable || d.editable) && (
                    <span
                        className={cn(
                            'rounded px-1.5 py-0.5 text-[11px] font-semibold',
                            d.reviewable ? 'bg-brand-yellow text-brand-ink' : 'bg-muted',
                        )}
                    >
                        {next.label} →
                    </span>
                )}
            </div>
        </Link>
    );
}
