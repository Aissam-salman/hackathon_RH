import { FormRenderer } from '@/components/form-renderer/form-renderer';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import PublicLayout from '@/layouts/public-layout';
import { requesterSchema, signerSchema } from '@/lib/form-dsl';
import { formatDateTime, formatLongDateTime } from '@/lib/format';
import type { Attachment } from '@/types/dossier';
import type { Field, FormSchema, FormValues } from '@/types/form-dsl';
import type { FormDataConvertible } from '@inertiajs/core';
import { Head, useForm } from '@inertiajs/react';
import { Check, Info, ShieldCheck, X } from 'lucide-react';
import { useState } from 'react';

interface SignProps {
    token: string;
    fields: Field[];
    step: { kind: 'signature' | 'approval'; role_label: string; signer_name: string | null; position: number; total: number };
    previous: { role_label: string; signer_name: string | null; decided_at: string | null }[];
    snapshot: {
        sha256: string;
        dossier: { reference: string; template: string; requester: { name: string }; submitted_at: string | null };
        schema: FormSchema;
        data: FormValues;
        validation: { validator: { name: string }; validated_at: string };
        attachments: (Attachment & { sha256: string })[];
    };
}

/** Frozen document + explicit "Signer" / "Refuser". Loading this page never records a decision (CDC 6.2). */
export default function SignShow({ token, fields, step, previous, snapshot }: SignProps) {
    const form = useForm({ decision: '', comment: '' });
    // Yes/no questions start on "Oui" so a signer is never stuck on an unanswered default.
    const [answers, setAnswers] = useState<FormValues>(() =>
        Object.fromEntries(
            fields.flatMap((f): [string, boolean | string][] => {
                if (f.type === 'boolean') return [[f.id, true]];
                const yes = f.type === 'choice' && !f.multiple ? f.options?.find((o) => /^oui$/i.test(o.label.trim())) : undefined;
                return yes ? [[f.id, yes.value]] : [];
            }),
        ),
    );
    const [refusing, setRefusing] = useState(false);
    const verb = step.kind === 'approval' ? 'valider' : 'signer';

    const decide = (decision: 'sign' | 'refuse') => {
        form.transform((data) => ({ ...data, decision, answers: answers as Record<string, FormDataConvertible> }));
        form.post(route('sign.decide', token));
    };

    return (
        <PublicLayout>
            <Head title={`${snapshot.dossier.template} — ${verb}`} />
            <div className="grid gap-6 lg:grid-cols-[1fr_20rem]">
                <div className="min-w-0 space-y-6">
                    <div className="space-y-1">
                        <p className="text-muted-foreground text-sm">
                            {snapshot.dossier.reference} · demandé par {snapshot.dossier.requester.name}
                        </p>
                        <h1 className="text-2xl font-semibold tracking-tight">{snapshot.schema.title}</h1>
                    </div>

                    <Alert>
                        <Info className="size-4" />
                        <AlertDescription>
                            Ce document est en lecture seule : il s'agit de la version validée par {snapshot.validation.validator.name} le{' '}
                            {formatLongDateTime(snapshot.validation.validated_at)}. Vous pouvez uniquement le {verb} ou le refuser.
                        </AlertDescription>
                    </Alert>

                    <FormRenderer schema={requesterSchema(snapshot.schema)} values={snapshot.data} attachments={snapshot.attachments} readOnly />
                </div>

                <aside className="space-y-4 lg:sticky lg:top-4 lg:self-start">
                    <Card className="card-offset border-brand-ink/20">
                        <CardHeader>
                            <CardTitle className="text-base">{step.signer_name ? `${step.signer_name}, ` : ''}votre décision</CardTitle>
                            <CardDescription>
                                Étape {step.position} sur {step.total} · {step.role_label}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4 text-sm">
                            <ul className="list-plus text-muted-foreground space-y-1">
                                <li>
                                    <strong className="text-foreground">Signer</strong> enregistre votre accord sur cette version exacte, puis invite
                                    l'étape suivante.
                                </li>
                                <li>
                                    <strong className="text-foreground">Refuser</strong> arrête le circuit et informe le demandeur.
                                </li>
                                <li>Ce lien ne fonctionne qu'une seule fois.</li>
                            </ul>

                            {fields.length > 0 && !refusing && (
                                <div className="border-brand-yellow bg-brand-yellow/10 rounded-md border-l-4 p-3">
                                    <p className="mb-2 text-xs font-semibold tracking-wide uppercase">À compléter pour signer</p>
                                    <FormRenderer
                                        schema={signerSchema(snapshot.schema, fields, 'Votre réponse')}
                                        values={answers}
                                        onChange={(id, value) => setAnswers((a) => ({ ...a, [id]: value }))}
                                        errors={form.errors as Record<string, string>}
                                    />
                                </div>
                            )}

                            {refusing && (
                                <div className="grid gap-2">
                                    <Label htmlFor="comment">Motif du refus (facultatif)</Label>
                                    <Textarea id="comment" value={form.data.comment} onChange={(e) => form.setData('comment', e.target.value)} />
                                </div>
                            )}

                            {!refusing ? (
                                <div className="grid gap-2">
                                    <Button size="lg" variant="brand" onClick={() => decide('sign')} disabled={form.processing}>
                                        <Check className="size-4" /> Signer
                                    </Button>
                                    <Button variant="outline" onClick={() => setRefusing(true)} disabled={form.processing}>
                                        <X className="size-4" /> Refuser
                                    </Button>
                                </div>
                            ) : (
                                <div className="grid gap-2">
                                    <Button variant="destructive" onClick={() => decide('refuse')} disabled={form.processing}>
                                        <X className="size-4" /> Confirmer le refus
                                    </Button>
                                    <Button variant="ghost" onClick={() => setRefusing(false)} disabled={form.processing}>
                                        Retour
                                    </Button>
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    {previous.length > 0 && (
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">Déjà signé par</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <ul className="space-y-2 text-sm">
                                    {previous.map((p, i) => (
                                        <li key={i} className="flex items-start gap-2">
                                            <Check className="mt-0.5 size-4 text-emerald-600" />
                                            <span>
                                                {p.signer_name} <span className="text-muted-foreground">({p.role_label})</span>
                                                <br />
                                                <span className="text-muted-foreground text-xs">{formatDateTime(p.decided_at)}</span>
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            </CardContent>
                        </Card>
                    )}

                    <p className="text-muted-foreground flex items-start gap-2 text-xs">
                        <ShieldCheck className="mt-0.5 size-4 shrink-0" />
                        <span className="min-w-0">
                            Document protégé : il ne peut plus être modifié. Code de vérification {snapshot.sha256.slice(0, 12)}
                        </span>
                    </p>
                </aside>
            </div>
        </PublicLayout>
    );
}
