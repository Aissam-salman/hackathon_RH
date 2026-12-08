import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import type { Contact } from '@/types/dossier';
import type { Workflow } from '@/types/form-dsl';
import { useForm } from '@inertiajs/react';
import { ArrowLeft, Check, X } from 'lucide-react';
import { useState } from 'react';

type ReviewForm = {
    decision: 'approved' | 'rejected' | '';
    comment: string;
    designations: Record<string, string>;
};

/** Validator decision before any signature request (CDC 5.2). */
export function ReviewPanel({
    dossierId,
    workflow,
    contacts,
    suggested = {},
}: {
    dossierId: string;
    workflow: Workflow;
    contacts: Contact[];
    /** People pre-selected from the role directory, by workflow step id. */
    suggested?: Record<string, number>;
}) {
    const toDesignate = workflow.steps.filter((step) => step.signer_source === 'designate');
    const form = useForm<ReviewForm>({
        decision: '',
        comment: '',
        designations: Object.fromEntries(Object.entries(suggested).map(([k, v]) => [k, String(v)])),
    });
    const errors = form.errors as Record<string, string>;
    // The comment box only appears once HR chooses to refuse: approving needs no comment.
    const [rejecting, setRejecting] = useState(false);

    const decide = (decision: 'approved' | 'rejected') => {
        form.transform((data) => ({ ...data, decision, comment: decision === 'rejected' ? data.comment : '' }));
        form.post(route('reviews.store', dossierId), { preserveScroll: true });
    };

    return (
        <Card className="border-amber-300 dark:border-amber-800">
            <CardHeader>
                <CardTitle className="text-base">Votre validation</CardTitle>
                <CardDescription>
                    Aucune signature n'est demandée tant que vous n'avez pas validé. Après validation, le contenu est figé et le premier signataire
                    est invité.
                </CardDescription>
            </CardHeader>
            <CardContent className="space-y-4">
                {!rejecting &&
                    toDesignate.map((step) => (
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

                {rejecting ? (
                    <>
                        <div className="grid gap-2">
                            <Label htmlFor="review-comment">
                                Motif du refus <span className="text-destructive">*</span>
                            </Label>
                            <Textarea
                                id="review-comment"
                                autoFocus
                                rows={4}
                                placeholder="Expliquez ce qui doit être corrigé : la personne le verra dans son e-mail."
                                value={form.data.comment}
                                onChange={(e) => form.setData('comment', e.target.value)}
                            />
                            <InputError message={errors.comment ?? errors.decision} />
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <Button
                                variant="destructive"
                                onClick={() => decide('rejected')}
                                disabled={form.processing || form.data.comment.trim() === ''}
                            >
                                <X className="size-4" /> Confirmer le refus
                            </Button>
                            <Button variant="ghost" onClick={() => setRejecting(false)} disabled={form.processing}>
                                <ArrowLeft className="size-4" /> Retour
                            </Button>
                        </div>
                    </>
                ) : (
                    <>
                        <InputError message={errors.decision} />
                        <div className="flex flex-wrap gap-2">
                            <Button variant="brand" onClick={() => decide('approved')} disabled={form.processing}>
                                <Check className="size-4" /> Valider et lancer les signatures
                            </Button>
                            <Button variant="outline" onClick={() => setRejecting(true)} disabled={form.processing}>
                                <X className="size-4" /> Refuser
                            </Button>
                        </div>
                    </>
                )}
            </CardContent>
        </Card>
    );
}
