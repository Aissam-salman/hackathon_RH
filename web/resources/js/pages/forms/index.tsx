import { FlashMessage } from '@/components/flash-message';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { FileText, PenLine, Send } from 'lucide-react';
import { useState } from 'react';

interface TemplateCard {
    id: number;
    name: string;
    description: string | null;
    version: number;
    field_count: number;
    step_count: number;
}

interface Employee {
    id: number;
    name: string;
    email: string;
}

interface Props {
    templates: TemplateCard[];
    can_act_for_others: boolean;
    employees: Employee[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dossiers', href: '/dossiers' },
    { title: 'Nouveau dossier', href: '/forms' },
];
const SELF = 'self';

export default function FormsIndex({ templates, can_act_for_others, employees }: Props) {
    const [starting, setStarting] = useState<TemplateCard | null>(null);
    const [distributing, setDistributing] = useState<TemplateCard | null>(null);

    const start = (template: TemplateCard) => {
        if (can_act_for_others) {
            setStarting(template);
        } else {
            router.post(route('dossiers.store', template.id));
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Nouveau dossier" />
            <div className="mx-auto w-full max-w-5xl space-y-6 p-4">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">Nouveau dossier</h1>
                    <p className="text-muted-foreground">
                        {can_act_for_others
                            ? 'Remplissez un formulaire vous-même ou pour un salarié, ou envoyez-le à des salariés pour qu’ils le remplissent.'
                            : 'Choisissez le formulaire à remplir.'}
                    </p>
                </div>

                <FlashMessage />

                {templates.length === 0 ? (
                    <p className="text-muted-foreground">Aucun formulaire publié pour le moment.</p>
                ) : (
                    <div className="grid gap-4 md:grid-cols-2">
                        {templates.map((template) => (
                            <Card key={template.id} className="flex flex-col">
                                <CardHeader className="flex-1">
                                    <FileText className="text-muted-foreground mb-2 size-5" />
                                    <CardTitle className="text-base">{template.name}</CardTitle>
                                    <CardDescription>{template.description}</CardDescription>
                                    <p className="text-muted-foreground text-xs">
                                        {template.field_count} champs · {template.step_count} étapes de signature · version {template.version}
                                    </p>
                                </CardHeader>
                                <CardFooter className="flex-wrap justify-end gap-2">
                                    {can_act_for_others && (
                                        <Button variant="outline" onClick={() => setDistributing(template)}>
                                            <Send className="size-4" /> Envoyer à des salariés
                                        </Button>
                                    )}
                                    <Button variant="brand" onClick={() => start(template)}>
                                        <PenLine className="size-4" /> Remplir
                                    </Button>
                                </CardFooter>
                            </Card>
                        ))}
                    </div>
                )}
            </div>

            {starting && <StartDialog template={starting} employees={employees} onClose={() => setStarting(null)} />}
            {distributing && <DistributeDialog template={distributing} employees={employees} onClose={() => setDistributing(null)} />}
        </AppLayout>
    );
}

function StartDialog({ template, employees, onClose }: { template: TemplateCard; employees: Employee[]; onClose: () => void }) {
    const form = useForm({ employee: SELF });

    const submit = () => {
        form.transform(({ employee }) => ({ employee_id: employee === SELF ? null : Number(employee) }));
        form.post(route('dossiers.store', template.id), { onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Remplir « {template.name} »</DialogTitle>
                    <DialogDescription>Le salarié concerné recevra le lien de signature si le circuit prévoit sa signature.</DialogDescription>
                </DialogHeader>
                <div className="grid gap-2">
                    <Label>Salarié concerné</Label>
                    <Select value={form.data.employee} onValueChange={(value) => form.setData('employee', value)}>
                        <SelectTrigger>
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={SELF}>Aucun / moi-même</SelectItem>
                            {employees.map((employee) => (
                                <SelectItem key={employee.id} value={String(employee.id)}>
                                    {employee.name} — {employee.email}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
                <DialogFooter>
                    <Button variant="ghost" onClick={onClose}>
                        Annuler
                    </Button>
                    <Button onClick={submit} disabled={form.processing}>
                        Commencer
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function DistributeDialog({ template, employees, onClose }: { template: TemplateCard; employees: Employee[]; onClose: () => void }) {
    const form = useForm<{ user_ids: number[] }>({ user_ids: [] });
    const selected = form.data.user_ids;
    const toggle = (id: number, checked: boolean) => form.setData('user_ids', checked ? [...selected, id] : selected.filter((v) => v !== id));
    const allSelected = employees.length > 0 && selected.length === employees.length;

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Envoyer « {template.name} »</DialogTitle>
                    <DialogDescription>
                        Chaque salarié reçoit un e-mail et remplit son propre formulaire. Vous le validerez ensuite avant les signatures.
                    </DialogDescription>
                </DialogHeader>

                <label className="flex items-center gap-2 border-b pb-2 text-sm font-medium">
                    <Checkbox checked={allSelected} onCheckedChange={(c) => form.setData('user_ids', c === true ? employees.map((e) => e.id) : [])} />
                    Tout sélectionner
                </label>
                <div className="max-h-72 space-y-2 overflow-y-auto">
                    {employees.map((employee) => (
                        <label key={employee.id} className="flex cursor-pointer items-center gap-2 text-sm">
                            <Checkbox checked={selected.includes(employee.id)} onCheckedChange={(c) => toggle(employee.id, c === true)} />
                            {employee.name} <span className="text-muted-foreground">{employee.email}</span>
                        </label>
                    ))}
                </div>
                <InputError message={(form.errors as Record<string, string>).user_ids} />

                <DialogFooter>
                    <Button variant="ghost" onClick={onClose}>
                        Annuler
                    </Button>
                    <Button onClick={() => form.post(route('forms.distribute', template.id), { onSuccess: onClose })} disabled={form.processing}>
                        <Send className="size-4" /> Envoyer {selected.length > 0 && `(${selected.length})`}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
