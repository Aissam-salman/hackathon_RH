import { FlashMessage } from '@/components/flash-message';
import { StateBadge } from '@/components/state-badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';
import type { DossierState } from '@/types/dossier';
import { Head, Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';

interface DossierRow {
    id: string;
    reference: string;
    template: string;
    version: number;
    requester: string;
    employee: string | null;
    state: DossierState;
    editable: boolean;
    updated_at: string;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Dossiers', href: '/dossiers' }];
const dateFormat = new Intl.DateTimeFormat('fr-FR', { dateStyle: 'short', timeStyle: 'short' });

export default function DossiersIndex({ dossiers }: { dossiers: DossierRow[] }) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dossiers" />
            <div className="mx-auto w-full max-w-6xl space-y-6 p-4">
                <div className="flex items-center justify-between gap-4">
                    <h1 className="text-2xl font-semibold tracking-tight">Dossiers</h1>
                    <Button asChild>
                        <Link href={route('forms.index')}>
                            <Plus className="size-4" /> Nouveau dossier
                        </Link>
                    </Button>
                </div>

                <FlashMessage />

                <div className="overflow-x-auto rounded-xl border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left">
                            <tr>
                                <th className="px-4 py-3 font-medium">Référence</th>
                                <th className="px-4 py-3 font-medium">Formulaire</th>
                                <th className="px-4 py-3 font-medium">Rempli par</th>
                                <th className="px-4 py-3 font-medium">Salarié concerné</th>
                                <th className="px-4 py-3 font-medium">État</th>
                                <th className="px-4 py-3 font-medium">Mis à jour</th>
                                <th className="px-4 py-3" />
                            </tr>
                        </thead>
                        <tbody>
                            {dossiers.length === 0 && (
                                <tr>
                                    <td colSpan={7} className="text-muted-foreground px-4 py-10 text-center">
                                        Aucun dossier pour le moment.
                                    </td>
                                </tr>
                            )}
                            {dossiers.map((dossier) => (
                                <tr key={dossier.id} className="border-t">
                                    <td className="px-4 py-3 font-mono text-xs">{dossier.reference}</td>
                                    <td className="px-4 py-3">
                                        {dossier.template} <span className="text-muted-foreground">v{dossier.version}</span>
                                    </td>
                                    <td className="px-4 py-3">{dossier.requester}</td>
                                    <td className="px-4 py-3">{dossier.employee ?? '—'}</td>
                                    <td className="px-4 py-3">
                                        <StateBadge state={dossier.state} />
                                    </td>
                                    <td className="text-muted-foreground px-4 py-3">{dateFormat.format(new Date(dossier.updated_at))}</td>
                                    <td className="px-4 py-3 text-right">
                                        <Button variant="outline" size="sm" asChild>
                                            <Link href={dossier.editable ? route('dossiers.edit', dossier.id) : route('dossiers.show', dossier.id)}>
                                                {dossier.editable ? 'Continuer' : 'Consulter'}
                                            </Link>
                                        </Button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>
        </AppLayout>
    );
}
