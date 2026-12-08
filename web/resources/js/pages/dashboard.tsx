import { historyDetail, historyLabels } from '@/components/dossier-history';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { BreadcrumbItem, SharedData } from '@/types';
import type { HistoryEvent } from '@/types/dossier';
import { Head, Link, router, usePage } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import {
    AlertTriangle,
    ArrowRight,
    CheckCircle2,
    ClipboardCheck,
    FilePen,
    LibraryBig,
    LoaderCircle,
    PenLine,
    Play,
    RotateCcw,
    Send,
} from 'lucide-react';
import { useEffect } from 'react';

interface TodoItem {
    kind: 'validate' | 'correct' | 'fill' | 'error' | 'template' | 'import';
    title: string;
    detail: string;
    href: string;
    at: string | null;
    progress?: number | null;
}

interface SigningRow {
    id: string;
    reference: string;
    template: string;
    signed: number;
    total: number;
    waiting_for: string | null;
    since: string | null;
    send_error: boolean;
}

interface Props {
    is_hr: boolean;
    live: boolean;
    kpis: { drafts: number; pending_validation: number; pending_signature: number; completed: number };
    todo: TodoItem[];
    in_signature: SigningRow[];
    activity: (HistoryEvent & { dossier: { id: string; reference: string | null } })[];
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Tableau de bord', href: '/dashboard' }];

const todoIcons: Record<TodoItem['kind'], { icon: LucideIcon; tone: string }> = {
    validate: { icon: ClipboardCheck, tone: 'bg-brand-yellow text-brand-ink' },
    correct: { icon: RotateCcw, tone: 'bg-red-100 text-red-700' },
    fill: { icon: FilePen, tone: 'bg-brand-mist text-brand-ink' },
    error: { icon: AlertTriangle, tone: 'bg-red-100 text-red-700' },
    template: { icon: LibraryBig, tone: 'bg-brand-mist text-brand-ink' },
    import: { icon: LoaderCircle, tone: 'bg-brand-mist text-brand-ink' },
};

export default function Dashboard({ is_hr, live, kpis, todo, in_signature, activity }: Props) {
    // Refresh while an analysis is running so progress and the to-do list stay current.
    useEffect(() => {
        if (!live) return;
        const timer = window.setInterval(() => router.reload({ only: ['live', 'kpis', 'todo', 'in_signature', 'activity', 'nav'] }), 5000);
        return () => window.clearInterval(timer);
    }, [live]);

    const { auth, nav } = usePage<SharedData & { nav: { catalog: boolean } | null }>().props;
    const firstName = auth.user.name.split(' ')[0];

    const tiles = [
        { label: 'Brouillons à terminer', value: kpis.drafts, href: '/dossiers', icon: FilePen },
        { label: 'En attente de validation', value: kpis.pending_validation, href: '/dossiers', icon: ClipboardCheck },
        { label: 'En cours de signature', value: kpis.pending_signature, href: '/dossiers', icon: Send },
        { label: 'Signés ces 30 derniers jours', value: kpis.completed, href: '/historique', icon: CheckCircle2 },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Tableau de bord" />
            <div className="mx-auto w-full max-w-6xl space-y-6 p-4">
                <section className="bg-brand-ink card-offset relative overflow-hidden rounded-xl text-white">
                    <div className="flex flex-wrap items-center justify-between gap-6 p-6">
                        <div>
                            <p className="text-brand-silver text-xs font-semibold tracking-[0.2em] uppercase">Formulaires RH</p>
                            <h1 className="mt-1 text-2xl font-semibold">Bonjour {firstName}</h1>
                            <p className="text-sm text-white/70">
                                {todo.length === 0 ? 'Rien ne vous attend pour le moment.' : `${todo.length} action(s) vous attendent.`}
                            </p>
                        </div>
                        {is_hr && (
                            <div className="flex flex-wrap gap-2">
                                <Button variant="brand" asChild>
                                    <Link href={route('templates.index')}>
                                        <Play className="size-4" /> Lancer un processus
                                    </Link>
                                </Button>
                            </div>
                        )}
                        {!is_hr && nav?.catalog && (
                            <Button variant="brand" asChild>
                                <Link href={route('forms.catalog')}>
                                    <PenLine className="size-4" /> Remplir un formulaire
                                </Link>
                            </Button>
                        )}
                    </div>
                </section>

                <div className="grid grid-cols-2 gap-4 lg:grid-cols-4 [&>*]:min-w-0">
                    {tiles.map((tile) => (
                        <Link
                            key={tile.label}
                            href={tile.href}
                            className="group card-offset-sm bg-card hover:border-brand-steel/60 rounded-xl border p-4 transition-colors"
                        >
                            <div className="flex items-center justify-between">
                                <tile.icon className="text-brand-gray size-5" />
                                <ArrowRight className="text-brand-gray size-4 opacity-0 transition-opacity group-hover:opacity-100" />
                            </div>
                            <p className="mt-3 text-3xl font-bold tabular-nums">{tile.value}</p>
                            <p className="text-muted-foreground text-sm">{tile.label}</p>
                        </Link>
                    ))}
                </div>

                {activity.length === 0 && kpis.drafts + kpis.pending_validation + kpis.pending_signature + kpis.completed === 0 && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">Comment ça marche ?</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <ol className="grid gap-4 sm:grid-cols-3">
                                {(is_hr
                                    ? [
                                          [
                                              'Importez un Word',
                                              'Dans « Modèles », importez votre formulaire : il est transformé en formulaire en ligne.',
                                          ],
                                          ['Lancez-le', 'Remplissez-le vous-même ou envoyez-le à une personne, qui le reçoit par e-mail.'],
                                          [
                                              'Suivez les signatures',
                                              'Chaque signataire reçoit un lien à tour de rôle. Tout se suit dans « Processus en cours ».',
                                          ],
                                      ]
                                    : [
                                          ['Choisissez un formulaire', "Dans « Formulaires », ou depuis l'e-mail que les RH vous envoient."],
                                          [
                                              'Remplissez et envoyez',
                                              'Les champs obligatoires sont signalés. Vous pouvez enregistrer et reprendre plus tard.',
                                          ],
                                          ['Suivez votre dossier', 'Après vérification RH, les signatures se font par e-mail, à tour de rôle.'],
                                      ]
                                ).map(([title, text], i) => (
                                    <li key={title} className="flex gap-3">
                                        <span className="bg-brand-steel/15 text-brand-steel dark:text-brand-steel-light flex size-8 shrink-0 items-center justify-center rounded-full text-sm font-bold">
                                            {i + 1}
                                        </span>
                                        <div>
                                            <p className="text-sm font-semibold">{title}</p>
                                            <p className="text-muted-foreground text-sm">{text}</p>
                                        </div>
                                    </li>
                                ))}
                            </ol>
                        </CardContent>
                    </Card>
                )}

                <div className="grid gap-6 lg:grid-cols-2 [&>*]:min-w-0">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">À faire</CardTitle>
                        </CardHeader>
                        <CardContent>
                            {todo.length === 0 ? (
                                <EmptyState icon={CheckCircle2} text="Vous êtes à jour." />
                            ) : (
                                <ul className="divide-y">
                                    {todo.map((item, i) => {
                                        const { icon: Icon, tone } = todoIcons[item.kind];
                                        return (
                                            <li key={i}>
                                                <Link href={item.href} className="group flex items-center gap-3 py-3">
                                                    <span className={cn('flex size-9 shrink-0 items-center justify-center rounded-md', tone)}>
                                                        <Icon className={cn('size-4', item.kind === 'import' && 'animate-spin')} />
                                                    </span>
                                                    <span className="min-w-0 flex-1">
                                                        <span className="block truncate text-sm font-medium">{item.title}</span>
                                                        <span className="text-muted-foreground block truncate text-xs">{item.detail}</span>
                                                        {typeof item.progress === 'number' && (
                                                            <span className="mt-1.5 flex items-center gap-2">
                                                                <span className="bg-brand-mist h-1.5 flex-1 overflow-hidden rounded-full">
                                                                    <span
                                                                        className="bg-brand-steel block h-full rounded-full transition-[width] duration-700"
                                                                        style={{ width: `${item.progress}%` }}
                                                                    />
                                                                </span>
                                                                <span className="text-xs font-semibold tabular-nums">{item.progress}%</span>
                                                            </span>
                                                        )}
                                                    </span>
                                                    <ArrowRight className="text-muted-foreground size-4 shrink-0 transition-transform group-hover:translate-x-0.5" />
                                                </Link>
                                            </li>
                                        );
                                    })}
                                </ul>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">En cours de signature</CardTitle>
                        </CardHeader>
                        <CardContent>
                            {in_signature.length === 0 ? (
                                <EmptyState icon={PenLine} text="Aucun circuit de signature en cours." />
                            ) : (
                                <ul className="divide-y">
                                    {in_signature.map((row) => (
                                        <li key={row.id}>
                                            <Link href={route('dossiers.show', row.id)} className="block space-y-2 py-3">
                                                <div className="flex items-center justify-between gap-3 text-sm">
                                                    <span className="truncate font-medium">{row.template}</span>
                                                    <span className="text-muted-foreground shrink-0 font-mono text-xs">{row.reference}</span>
                                                </div>
                                                <div className="flex items-center gap-2">
                                                    <div className="bg-brand-mist h-2 flex-1 overflow-hidden rounded-full">
                                                        <div
                                                            className="bg-brand-ink h-full rounded-full"
                                                            style={{ width: `${(row.signed / Math.max(1, row.total)) * 100}%` }}
                                                        />
                                                    </div>
                                                    <span className="text-muted-foreground text-xs tabular-nums">
                                                        {row.signed}/{row.total}
                                                    </span>
                                                </div>
                                                {row.waiting_for && (
                                                    <p className={cn('text-xs', row.send_error ? 'text-red-600' : 'text-muted-foreground')}>
                                                        {row.send_error ? "Échec d'envoi à " : 'En attente de '}
                                                        {row.waiting_for}
                                                        {row.since && ` depuis le ${formatDateTime(row.since)}`}
                                                    </p>
                                                )}
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </CardContent>
                    </Card>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Activité récente</CardTitle>
                    </CardHeader>
                    <CardContent>
                        {activity.length === 0 ? (
                            <EmptyState icon={FilePen} text="Pas encore d'activité." />
                        ) : (
                            <ul className="divide-y">
                                {activity.map((event) => (
                                    <li key={event.id}>
                                        <Link href={route('dossiers.show', event.dossier.id)} className="flex items-center gap-4 py-2.5 text-sm">
                                            <span className="bg-brand-steel-light size-2 shrink-0 rounded-full" />
                                            <span className="min-w-0 flex-1 truncate">
                                                <span className="font-medium">{historyLabels[event.event] ?? event.event}</span>
                                                {historyDetail(event) && <span className="text-muted-foreground"> · {historyDetail(event)}</span>}
                                            </span>
                                            <span className="text-muted-foreground hidden shrink-0 font-mono text-xs sm:inline">
                                                {event.dossier.reference}
                                            </span>
                                            <span className="text-muted-foreground shrink-0 text-xs">{formatDateTime(event.occurred_at)}</span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}

function EmptyState({ icon: Icon, text }: { icon: LucideIcon; text: string }) {
    return (
        <div className="text-muted-foreground flex flex-col items-center gap-2 py-8 text-sm">
            <Icon className="size-6" />
            {text}
        </div>
    );
}
