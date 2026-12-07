import { ConfirmDialog } from '@/components/confirm-dialog';
import { FlashMessage } from '@/components/flash-message';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';
import type { Contact } from '@/types/dossier';
import { Head, router, useForm } from '@inertiajs/react';
import { BookUser, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Annuaire', href: '/annuaire' }];

/** Who holds each signing role. Steps and validations are pre-filled from here. */
export default function ContactsIndex({ contacts }: { contacts: Contact[] }) {
    const [editing, setEditing] = useState<Contact | 'new' | null>(null);
    const [removing, setRemoving] = useState<Contact | null>(null);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Annuaire" />
            <div className="mx-auto w-full max-w-4xl space-y-5 p-4">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Annuaire</h1>
                        <p className="text-muted-foreground">
                            Qui occupe chaque rôle (DRH, DAF, Directeur, Manager…). Les signataires sont proposés automatiquement d'après ces rôles.
                        </p>
                    </div>
                    <Button variant="brand" onClick={() => setEditing('new')}>
                        <Plus className="size-4" /> Ajouter
                    </Button>
                </div>

                <FlashMessage />

                {contacts.length === 0 ? (
                    <div className="text-muted-foreground flex flex-col items-center gap-2 rounded-lg border border-dashed py-14 text-center">
                        <BookUser className="size-7" />
                        <p>L'annuaire est vide.</p>
                        <p className="text-sm">Ajoutez par exemple votre DRH, votre DAF et vos directeurs.</p>
                    </div>
                ) : (
                    <ul className="divide-y rounded-lg border">
                        {contacts.map((contact) => (
                            <li key={contact.id} className="flex flex-wrap items-center gap-4 p-4">
                                <span className="bg-brand-mist text-brand-ink w-40 shrink-0 truncate rounded px-2 py-1 text-sm font-semibold dark:bg-white/10 dark:text-white">
                                    {contact.job_title || 'Sans rôle'}
                                </span>
                                <div className="min-w-0 flex-1">
                                    <p className="font-medium">{contact.name}</p>
                                    <p className="text-muted-foreground truncate text-sm">{contact.email}</p>
                                </div>
                                <Button variant="ghost" size="icon" aria-label={`Modifier ${contact.name}`} onClick={() => setEditing(contact)}>
                                    <Pencil className="size-4" />
                                </Button>
                                <Button variant="ghost" size="icon" aria-label={`Retirer ${contact.name}`} onClick={() => setRemoving(contact)}>
                                    <Trash2 className="size-4" />
                                </Button>
                            </li>
                        ))}
                    </ul>
                )}
            </div>

            {editing && <ContactDialog contact={editing === 'new' ? null : editing} onClose={() => setEditing(null)} />}
            <ConfirmDialog
                open={removing !== null}
                onOpenChange={(open) => !open && setRemoving(null)}
                title={`Retirer ${removing?.name} de l'annuaire ?`}
                description={<p>Les dossiers déjà lancés ne changent pas : ils gardent le nom et l'e-mail utilisés au moment de la signature.</p>}
                confirmLabel="Retirer"
                tone="danger"
                onConfirm={() =>
                    removing && router.delete(route('contacts.destroy', removing.id), { preserveScroll: true, onFinish: () => setRemoving(null) })
                }
            />
        </AppLayout>
    );
}

function ContactDialog({ contact, onClose }: { contact: Contact | null; onClose: () => void }) {
    const form = useForm({ job_title: contact?.job_title ?? '', name: contact?.name ?? '', email: contact?.email ?? '' });

    const submit = () => {
        const options = { preserveScroll: true, onSuccess: onClose };
        if (contact) {
            form.put(route('contacts.update', contact.id), options);
        } else {
            form.post(route('contacts.store'), options);
        }
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{contact ? `Modifier ${contact.name}` : 'Ajouter à l’annuaire'}</DialogTitle>
                    <DialogDescription>Le rôle doit correspondre à celui des formulaires (ex. DRH, DAF, Directeur, Manager).</DialogDescription>
                </DialogHeader>
                <div className="grid gap-4">
                    <div className="grid gap-1.5">
                        <Label htmlFor="job_title">Rôle</Label>
                        <Input
                            id="job_title"
                            value={form.data.job_title}
                            onChange={(e) => form.setData('job_title', e.target.value)}
                            placeholder="DRH"
                        />
                        <InputError message={form.errors.job_title} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="name">Nom</Label>
                        <Input id="name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                        <InputError message={form.errors.name} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="email">E-mail</Label>
                        <Input id="email" type="email" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} />
                        <InputError message={form.errors.email} />
                    </div>
                </div>
                <DialogFooter className="gap-2">
                    <Button variant="outline" onClick={onClose} disabled={form.processing}>
                        Annuler
                    </Button>
                    <Button variant="brand" onClick={submit} disabled={form.processing}>
                        Enregistrer
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
