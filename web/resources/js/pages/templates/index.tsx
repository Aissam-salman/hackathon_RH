import { ConfirmDialog } from '@/components/confirm-dialog';
import { FlashMessage } from '@/components/flash-message';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { WordDropZone } from '@/components/word-drop-zone';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import type { BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    AlertCircle,
    Archive,
    ArchiveRestore,
    ChevronDown,
    FileUp,
    LoaderCircle,
    MoreHorizontal,
    Pencil,
    Play,
    Send,
    User,
    Users,
} from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';

interface TemplateRow {
    id: number;
    name: string;
    dossier_count: number;
    listed: boolean;
    restorable: boolean;
    published_version_id: number | null;
    draft_version_id: number | null;
    has_employee_step: boolean;
    filler: { mode: 'at_launch' | 'employee' | 'person'; user: { id: number; name: string } | null };
    self_service: boolean;
    shelved: boolean;
}

interface ImportRow {
    id: number;
    name: string;
    status: 'pending' | 'analyzing' | 'failed';
    error: string | null;
    progress: number;
    stage: string | null;
}

interface Person {
    id: number;
    name: string;
    email: string;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Modèles', href: '/templates' }];

export default function TemplatesIndex({ templates, imports, people }: { templates: TemplateRow[]; imports: ImportRow[]; people: Person[] }) {
    const input = useRef<HTMLInputElement>(null);
    const upload = useForm<{ documents: File[] }>({ documents: [] });
    const [launching, setLaunching] = useState<TemplateRow | null>(null);
    const [showShelved, setShowShelved] = useState(false);
    const active = templates.filter((t) => !t.shelved);
    const shelved = templates.filter((t) => t.shelved);
    const running = imports.some((i) => i.status !== 'failed');

    // Keep running analyses up to date on this page.
    useEffect(() => {
        if (!running) return;
        const timer = window.setInterval(() => router.reload({ only: ['imports', 'templates'] }), 4000);
        return () => window.clearInterval(timer);
    }, [running]);

    const [dropError, setDropError] = useState<string | null>(null);
    const pickFiles = (files: File[]) => {
        setDropError(null);
        upload.transform(() => ({ documents: files }));
        upload.post(route('templates.import'), { forceFormData: true });
    };
    // Errors can be about the batch or about one file (documents.0, documents.1…).
    const uploadError = Object.values(upload.errors as Record<string, string>)[0];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Modèles" />
            <div className="mx-auto w-full max-w-5xl space-y-6 p-4">
                <div>
                    <h1 className="page-title">Modèles</h1>
                    <p className="text-muted-foreground">Importez vos formulaires Word, puis lancez-les pour les faire remplir et signer.</p>
                </div>

                <input
                    ref={input}
                    type="file"
                    accept=".docx,application/vnd.openxmlformats-officedocument.wordprocessingml.document"
                    multiple
                    className="hidden"
                    onChange={(e) => {
                        const files = Array.from(e.target.files ?? []);
                        if (files.length > 0) pickFiles(files);
                        e.target.value = '';
                    }}
                />
                {/* Drop zone: drag Word files here (or anywhere on the page), or click to browse. */}
                <button
                    type="button"
                    data-tour="import"
                    onClick={() => input.current?.click()}
                    disabled={upload.processing}
                    className="group hover:border-brand-steel focus-visible:border-brand-steel hover:bg-brand-mist/40 flex w-full flex-col items-center gap-2 rounded-xl border-2 border-dashed px-6 py-8 text-center transition-colors outline-none disabled:cursor-wait disabled:opacity-70 dark:hover:bg-white/5"
                >
                    <span className="bg-brand-steel/15 text-brand-steel dark:text-brand-steel-light flex size-12 items-center justify-center rounded-full transition-transform group-hover:scale-105">
                        {upload.processing ? <LoaderCircle className="size-6 animate-spin" /> : <FileUp className="size-6" />}
                    </span>
                    <span className="text-base font-semibold">
                        {upload.processing ? 'Envoi en cours…' : 'Glissez-déposez vos formulaires Word ici'}
                    </span>
                    <span className="text-muted-foreground text-sm">
                        ou <span className="text-foreground font-medium underline underline-offset-4">parcourez vos fichiers</span> · .docx, jusqu'à
                        10 à la fois
                    </span>
                </button>

                <InputError message={uploadError ?? dropError ?? undefined} />
                <FlashMessage />

                {imports.map((item) => (
                    <Link
                        key={item.id}
                        href={route('imports.show', item.id)}
                        className={cn(
                            'hover:bg-accent/50 block rounded-lg border p-4 transition-colors',
                            item.status === 'failed' && 'border-red-300 dark:border-red-900',
                        )}
                    >
                        <div className="flex items-center gap-3">
                            {item.status === 'failed' ? (
                                <AlertCircle className="size-5 shrink-0 text-red-600" />
                            ) : (
                                <LoaderCircle className="size-5 shrink-0 animate-spin" />
                            )}
                            <div className="min-w-0 flex-1">
                                <p className="truncate font-medium">{item.name}</p>
                                <p className={cn('truncate text-sm', item.status === 'failed' ? 'text-red-600' : 'text-muted-foreground')}>
                                    {item.status === 'failed' ? "L'analyse a échoué : ouvrez pour la relancer." : (item.stage ?? 'Analyse en cours…')}
                                </p>
                            </div>
                            {item.status !== 'failed' && <span className="font-semibold tabular-nums">{item.progress}%</span>}
                        </div>
                        {item.status !== 'failed' && (
                            <div className="bg-brand-mist mt-3 h-1.5 overflow-hidden rounded-full dark:bg-white/10">
                                <div
                                    className="bg-brand-steel h-full rounded-full transition-[width] duration-700"
                                    style={{ width: `${item.progress}%` }}
                                />
                            </div>
                        )}
                    </Link>
                ))}

                {active.length > 0 && (
                    <ul className="divide-y rounded-lg border">
                        {active.map((template) => (
                            <TemplateItem key={template.id} template={template} onLaunch={() => setLaunching(template)} />
                        ))}
                    </ul>
                )}

                {shelved.length > 0 && (
                    <div className="space-y-3">
                        <button
                            type="button"
                            onClick={() => setShowShelved(!showShelved)}
                            className="text-muted-foreground hover:text-foreground flex items-center gap-2 text-sm font-medium"
                            aria-expanded={showShelved}
                        >
                            <Archive className="size-4" />
                            Archivés ({shelved.length})
                            <ChevronDown className={cn('size-4 transition-transform', showShelved && 'rotate-180')} />
                        </button>
                        {showShelved && (
                            <ul className="divide-y rounded-lg border opacity-80">
                                {shelved.map((template) => (
                                    <TemplateItem key={template.id} template={template} onLaunch={() => setLaunching(template)} />
                                ))}
                            </ul>
                        )}
                    </div>
                )}
            </div>

            <WordDropZone label="Déposez vos formulaires Word" onFiles={pickFiles} onRejected={setDropError} disabled={upload.processing} />
            {launching && <LaunchDialog template={launching} people={people} onClose={() => setLaunching(null)} />}
        </AppLayout>
    );
}

function TemplateItem({ template, onLaunch }: { template: TemplateRow; onLaunch: () => void }) {
    const [confirm, setConfirm] = useState<'delete' | 'archive' | null>(null);
    const ready = template.published_version_id !== null;
    const status = ready ? 'Prêt' : template.restorable ? 'Retiré' : 'À finaliser';
    const editVersion = template.draft_version_id ?? template.published_version_id;
    const close = { preserveScroll: true, onFinish: () => setConfirm(null) };

    return (
        <li className="flex flex-wrap items-center gap-4 p-4">
            <div className="min-w-0 flex-1">
                <div className="flex items-center gap-2">
                    <p className="truncate font-medium">{template.name}</p>
                    <span
                        className={cn(
                            'shrink-0 rounded-full px-2 py-0.5 text-xs font-medium',
                            ready && 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-200',
                            status === 'À finaliser' && 'bg-brand-yellow text-brand-ink',
                            status === 'Retiré' && 'bg-muted text-muted-foreground',
                        )}
                    >
                        {status}
                    </span>
                </div>
                <p className="text-muted-foreground text-sm">
                    {template.dossier_count === 0 ? 'Jamais lancé' : `Lancé ${template.dossier_count} fois`}

                    {ready && template.draft_version_id && ' · modification en cours'}
                </p>
            </div>

            <div className="flex items-center gap-2">
                {ready && (
                    <label
                        className="text-muted-foreground mr-2 flex cursor-pointer items-center gap-2 text-sm"
                        title="Les salariés le trouvent dans « Formulaires », le remplissent et vous l'envoient pour validation."
                    >
                        <Checkbox
                            checked={template.self_service}
                            onCheckedChange={(c) =>
                                router.post(route('templates.self-service', template.id), { open: c === true }, { preserveScroll: true })
                            }
                        />
                        Ouvert aux salariés
                    </label>
                )}
                {ready && (
                    <Button variant="brand" onClick={onLaunch} data-tour="launch">
                        <Play className="size-4" /> Lancer
                    </Button>
                )}
                {!ready && template.draft_version_id && (
                    <Button variant="brand" asChild>
                        <Link href={route('versions.edit', template.draft_version_id)}>
                            <Pencil className="size-4" /> Finaliser
                        </Link>
                    </Button>
                )}
                {template.restorable && (
                    <Button variant="outline" onClick={() => router.post(route('templates.restore', template.id), {}, { preserveScroll: true })}>
                        <ArchiveRestore className="size-4" /> Remettre en service
                    </Button>
                )}

                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <Button variant="ghost" size="icon" aria-label="Plus d'actions">
                            <MoreHorizontal className="size-4" />
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end">
                        {ready && editVersion && (
                            <DropdownMenuItem asChild>
                                <Link href={route('versions.edit', editVersion)}>Voir / modifier</Link>
                            </DropdownMenuItem>
                        )}
                        {template.restorable && (
                            <DropdownMenuItem
                                onSelect={() => router.post(route('templates.shelve', template.id), { shelved: !template.shelved }, close)}
                            >
                                {template.shelved ? 'Sortir des archives' : 'Archiver'}
                            </DropdownMenuItem>
                        )}
                        {template.dossier_count > 0 ? (
                            template.listed && <DropdownMenuItem onSelect={() => setConfirm('archive')}>Retirer</DropdownMenuItem>
                        ) : (
                            <DropdownMenuItem className="text-destructive" onSelect={() => setConfirm('delete')}>
                                Supprimer
                            </DropdownMenuItem>
                        )}
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>

            <ConfirmDialog
                open={confirm === 'delete'}
                onOpenChange={(open) => !open && setConfirm(null)}
                title={`Supprimer « ${template.name} » ?`}
                description={<p>Le modèle sera définitivement supprimé. Il n'a jamais été lancé : rien d'autre n'est affecté.</p>}
                confirmLabel="Supprimer définitivement"
                tone="danger"
                onConfirm={() => router.delete(route('templates.destroy', template.id), close)}
            />
            <ConfirmDialog
                open={confirm === 'archive'}
                onOpenChange={(open) => !open && setConfirm(null)}
                title={`Retirer « ${template.name} » ?`}
                description={<p>Il ne pourra plus être lancé. Les processus déjà lancés et leurs signatures restent intacts.</p>}
                confirmLabel="Retirer"
                onConfirm={() => router.post(route('templates.archive', template.id), {}, close)}
            />
        </li>
    );
}

const NO_EMPLOYEE = 'none';

/** One question: who fills in the form? Me, or one or more people who receive it by e-mail. */
function LaunchDialog({ template, people, onClose }: { template: TemplateRow; people: Person[]; onClose: () => void }) {
    const mode = template.filler.mode;
    // A template filled by the employee concerned goes straight to choosing the employees.
    const [who, setWho] = useState<'me' | 'others'>(mode === 'employee' ? 'others' : 'me');
    const [selected, setSelected] = useState<number[]>([]);
    const [employee, setEmployee] = useState(NO_EMPLOYEE);
    const [search, setSearch] = useState('');
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const filtered = useMemo(
        () => people.filter((p) => `${p.name} ${p.email}`.toLowerCase().includes(search.trim().toLowerCase())),
        [people, search],
    );

    const submit = () => {
        const options = { onStart: () => setProcessing(true), onFinish: () => setProcessing(false), onSuccess: onClose };

        if (who === 'me') {
            // The circuit includes the employee's signature: we need to know who they are.
            if (template.has_employee_step && employee === NO_EMPLOYEE) {
                setError('Choisissez le salarié concerné.');
                return;
            }
            router.post(route('dossiers.store', template.id), { employee_id: employee === NO_EMPLOYEE ? null : Number(employee) }, options);
            return;
        }
        if (selected.length === 0) {
            setError('Choisissez au moins une personne.');
            return;
        }
        const as = mode === 'employee' || template.has_employee_step ? 'employee' : 'filler';
        router.post(route('forms.distribute', template.id), { user_ids: selected, as }, options);
    };

    if (mode === 'person' && template.filler.user) {
        const filler = template.filler.user;
        return (
            <Dialog open onOpenChange={(open) => !open && onClose()}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Lancer « {template.name} »</DialogTitle>
                        <DialogDescription>
                            Ce formulaire est rempli par <strong>{filler.name}</strong>, qui le reçoit par e-mail. Les signatures suivront
                            automatiquement.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter className="gap-2">
                        <Button variant="outline" onClick={onClose} disabled={processing}>
                            Annuler
                        </Button>
                        <Button
                            variant="brand"
                            disabled={processing}
                            onClick={() =>
                                router.post(
                                    route('forms.distribute', template.id),
                                    { user_ids: [filler.id], as: 'filler' },
                                    { onStart: () => setProcessing(true), onFinish: () => setProcessing(false), onSuccess: onClose },
                                )
                            }
                        >
                            <Send className="size-4" /> Envoyer à {filler.name}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        );
    }

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Lancer « {template.name} »</DialogTitle>
                    <DialogDescription>
                        {mode === 'employee'
                            ? 'Choisissez les salariés : chacun reçoit son formulaire par e-mail. Les signatures suivront automatiquement.'
                            : "Qui remplit le formulaire ? Les signatures suivront automatiquement, dans l'ordre prévu."}
                    </DialogDescription>
                </DialogHeader>

                <div className={cn('grid grid-cols-2 gap-3', mode === 'employee' && 'hidden')}>
                    {(
                        [
                            ['me', User, 'Moi', 'Je le remplis maintenant'],
                            ['others', Users, 'Une autre personne', 'Elle le reçoit par e-mail'],
                        ] as const
                    ).map(([value, Icon, title, hint]) => (
                        <button
                            key={value}
                            type="button"
                            onClick={() => setWho(value)}
                            className={cn(
                                'flex flex-col items-start gap-1 rounded-lg border-2 p-3 text-left transition-colors',
                                who === value ? 'border-brand-ink bg-brand-mist dark:border-brand-steel-light dark:bg-white/5' : 'hover:bg-accent',
                            )}
                        >
                            <Icon className="size-5" />
                            <span className="font-medium">{title}</span>
                            <span className="text-muted-foreground text-xs">{hint}</span>
                        </button>
                    ))}
                </div>

                {who === 'me' && template.has_employee_step && (
                    <div className="grid gap-2">
                        <Label>Pour quel salarié ?</Label>
                        <Select
                            value={employee === NO_EMPLOYEE ? undefined : employee}
                            onValueChange={(v) => {
                                setError(null);
                                setEmployee(v);
                            }}
                        >
                            <SelectTrigger>
                                <SelectValue placeholder="Choisir le salarié" />
                            </SelectTrigger>
                            <SelectContent>
                                {people.map((p) => (
                                    <SelectItem key={p.id} value={String(p.id)}>
                                        {p.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <p className="text-muted-foreground text-xs">Ce salarié recevra le lien pour signer.</p>
                        <InputError message={error ?? undefined} />
                    </div>
                )}

                {who === 'others' && (
                    <div className="grid gap-2">
                        <Input placeholder="Rechercher une personne…" value={search} onChange={(e) => setSearch(e.target.value)} />
                        <div className="max-h-56 space-y-1 overflow-y-auto rounded-md border p-2">
                            {filtered.map((p) => (
                                <label key={p.id} className="hover:bg-accent flex cursor-pointer items-center gap-2 rounded p-1.5 text-sm">
                                    <Checkbox
                                        checked={selected.includes(p.id)}
                                        onCheckedChange={(c) => {
                                            setError(null);
                                            setSelected((s) => (c === true ? [...s, p.id] : s.filter((id) => id !== p.id)));
                                        }}
                                    />
                                    <span className="font-medium">{p.name}</span>
                                    <span className="text-muted-foreground truncate">{p.email}</span>
                                </label>
                            ))}
                            {filtered.length === 0 && <p className="text-muted-foreground p-2 text-sm">Personne ne correspond.</p>}
                        </div>
                        <InputError message={error ?? undefined} />
                    </div>
                )}

                <DialogFooter className="gap-2">
                    <Button variant="outline" onClick={onClose} disabled={processing}>
                        Annuler
                    </Button>
                    <Button variant="brand" onClick={submit} disabled={processing} data-tour="launch-confirm">
                        {who === 'me' ? (
                            <>
                                <Pencil className="size-4" /> Remplir maintenant
                            </>
                        ) : (
                            <>
                                <Send className="size-4" /> Envoyer {selected.length > 0 && `(${selected.length})`}
                            </>
                        )}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
