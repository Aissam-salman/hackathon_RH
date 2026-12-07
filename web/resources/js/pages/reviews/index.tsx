import { FlashMessage } from '@/components/flash-message';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import type { BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';

interface PendingDossier {
    id: string;
    reference: string;
    template: string;
    requester: string;
    submitted_at: string | null;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'À valider', href: '/reviews' }];

export default function ReviewsIndex({ dossiers }: { dossiers: PendingDossier[] }) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="À valider" />
            <div className="mx-auto w-full max-w-5xl space-y-6 p-4">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">Formulaires à valider</h1>
                    <p className="text-muted-foreground">Ces formulaires attendent votre décision avant l'envoi aux signataires.</p>
                </div>

                <FlashMessage />

                <div className="overflow-x-auto rounded-xl border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left">
                            <tr>
                                <th className="px-4 py-3 font-medium">Référence</th>
                                <th className="px-4 py-3 font-medium">Formulaire</th>
                                <th className="px-4 py-3 font-medium">Demandeur</th>
                                <th className="px-4 py-3 font-medium">Soumis le</th>
                                <th className="px-4 py-3" />
                            </tr>
                        </thead>
                        <tbody>
                            {dossiers.length === 0 && (
                                <tr>
                                    <td colSpan={5} className="text-muted-foreground px-4 py-10 text-center">
                                        Rien à valider pour le moment.
                                    </td>
                                </tr>
                            )}
                            {dossiers.map((dossier) => (
                                <tr key={dossier.id} className="border-t">
                                    <td className="px-4 py-3 font-mono text-xs">{dossier.reference}</td>
                                    <td className="px-4 py-3">{dossier.template}</td>
                                    <td className="px-4 py-3">{dossier.requester}</td>
                                    <td className="text-muted-foreground px-4 py-3">{formatDateTime(dossier.submitted_at)}</td>
                                    <td className="px-4 py-3 text-right">
                                        <Button size="sm" asChild>
                                            <Link href={route('dossiers.show', dossier.id)}>Examiner</Link>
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
