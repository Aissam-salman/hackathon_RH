import { FlashMessage } from '@/components/flash-message';
import { FormRenderer } from '@/components/form-renderer/form-renderer';
import InputError from '@/components/input-error';
import { StateBadge } from '@/components/state-badge';
import { TimedAlert } from '@/components/timed-alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { WorkflowSteps } from '@/components/workflow-steps';
import AppLayout from '@/layouts/app-layout';
import { requesterSchema } from '@/lib/form-dsl';
import type { BreadcrumbItem } from '@/types';
import type { Attachment, Contact, DossierPageProps } from '@/types/dossier';
import type { FormValues } from '@/types/form-dsl';
import type { FormDataConvertible } from '@inertiajs/core';
import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle, Save, Send } from 'lucide-react';
import { useState } from 'react';

type DossierForm = { data: Record<string, FormDataConvertible>; validate_now: boolean; designations: Record<string, string> };

interface EditProps extends DossierPageProps {
    self_validation: boolean;
    contacts: Contact[];
    suggested_designations: Record<string, number>;
}

export default function DossierEdit({
    dossier,
    schema,
    workflow,
    attachments: initialAttachments,
    self_validation,
    contacts,
    suggested_designations,
}: EditProps) {
    const form = useForm<DossierForm>({
        data: dossier.data as DossierForm['data'],
        validate_now: self_validation,
        // People pre-selected from the role directory; HR can still change them.
        designations: Object.fromEntries(Object.entries(suggested_designations ?? {}).map(([k, v]) => [k, String(v)])),
    });
    const toDesignate = self_validation ? workflow.steps.filter((step) => step.signer_source === 'designate') : [];
    const [attachments, setAttachments] = useState<Attachment[]>(initialAttachments);
    const [action, setAction] = useState<'save' | 'submit' | null>(null);
    const errors = form.errors as Record<string, string>;
    const errorCount = Object.keys(errors).length;

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Dossiers', href: '/dossiers' },
        { title: dossier.reference, href: route('dossiers.edit', dossier.id) },
    ];

    const setValue = (fieldId: string, value: unknown) => form.setData('data', { ...form.data.data, [fieldId]: value as FormDataConvertible });

    const save = () => {
        setAction('save');
        form.put(route('dossiers.update', dossier.id), { preserveScroll: true, onFinish: () => setAction(null) });
    };

    const submit = () => {
        setAction('submit');
        form.post(route('dossiers.submit', dossier.id), {
            preserveScroll: true,
            onError: () => window.scrollTo({ top: 0, behavior: 'smooth' }),
            onFinish: () => setAction(null),
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${dossier.template} — ${dossier.reference}`} />
            <div className="mx-auto grid w-full max-w-6xl gap-6 p-4 lg:grid-cols-[1fr_18rem]">
                <form
                    className="min-w-0 space-y-6"
                    onSubmit={(e) => {
                        e.preventDefault();
                        submit();
                    }}
                >
                    <div className="space-y-1">
                        <div className="flex flex-wrap items-center gap-3">
                            <h1 className="text-2xl font-semibold tracking-tight">{schema.title}</h1>
                            <StateBadge state={dossier.state} />
                        </div>
                        <p className="text-muted-foreground text-sm">
                            {dossier.reference} · version {dossier.version} du modèle · les champs marqués <span className="text-destructive">*</span>{' '}
                            sont obligatoires
                        </p>
                    </div>

                    <FlashMessage />

                    {errorCount > 0 && (
                        <TimedAlert tone="error" title="Le formulaire ne peut pas encore être soumis" resetKey={JSON.stringify(errors)}>
                            {errorCount === 1 ? '1 champ à corriger' : `${errorCount} champs à corriger`}. Votre saisie a été conservée.
                        </TimedAlert>
                    )}

                    <FormRenderer
                        schema={requesterSchema(schema)}
                        values={form.data.data as FormValues}
                        onChange={setValue}
                        errors={errors}
                        attachments={attachments}
                        uploadUrl={route('attachments.store', dossier.id)}
                        onAttachmentUploaded={(attachment) => setAttachments((current) => [...current, attachment])}
                    />

                    {self_validation && (
                        <Card className="border-primary/30">
                            <CardHeader>
                                <CardTitle className="text-base">Validation et lancement du circuit</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4 text-sm">
                                <p className="text-muted-foreground">
                                    En cliquant sur « Soumettre et signer », vous validez et signez ce formulaire. C'est enregistré dans l'historique,
                                    le contenu est figé et le signataire suivant reçoit son e-mail.
                                </p>
                                {toDesignate.map((step) => (
                                    <div key={step.id} className="grid gap-2">
                                        <Label>
                                            {step.role_label} <span className="text-destructive">*</span>
                                        </Label>
                                        <Select
                                            value={form.data.designations[step.id] ?? ''}
                                            onValueChange={(value) => form.setData('designations', { ...form.data.designations, [step.id]: value })}
                                        >
                                            <SelectTrigger>
                                                <SelectValue placeholder="Choisir la personne" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {contacts.map((contact) => (
                                                    <SelectItem key={contact.id} value={String(contact.id)}>
                                                        {contact.name} — {contact.email}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        <InputError message={errors[`designations.${step.id}`]} />
                                    </div>
                                ))}
                            </CardContent>
                        </Card>
                    )}

                    <div className="bg-background/95 sticky bottom-0 -mx-4 flex justify-end gap-3 border-t px-4 py-3 backdrop-blur">
                        <Button type="button" variant="outline" onClick={save} disabled={form.processing}>
                            {action === 'save' ? <LoaderCircle className="size-4 animate-spin" /> : <Save className="size-4" />}
                            Enregistrer le brouillon
                        </Button>
                        <Button type="submit" variant="brand" disabled={form.processing} data-tour="submit-dossier">
                            {action === 'submit' ? <LoaderCircle className="size-4 animate-spin" /> : <Send className="size-4" />}
                            {self_validation ? 'Soumettre et signer' : 'Envoyer aux RH'}
                        </Button>
                    </div>
                </form>

                <aside className="space-y-4 lg:sticky lg:top-4 lg:self-start">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">Circuit prévu</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <p className="text-muted-foreground text-sm">
                                {self_validation
                                    ? 'Les signatures seront demandées dans cet ordre :'
                                    : "Après soumission, le formulaire est d'abord examiné par un validateur. Les signatures sont ensuite demandées dans cet ordre :"}
                            </p>
                            <WorkflowSteps workflow={workflow} />
                        </CardContent>
                    </Card>
                </aside>
            </div>
        </AppLayout>
    );
}
