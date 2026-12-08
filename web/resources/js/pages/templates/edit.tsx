import { FlashMessage } from '@/components/flash-message';
import { FormRenderer } from '@/components/form-renderer/form-renderer';
import { FieldEditor } from '@/components/template-editor/field-editor';
import { StepEditor } from '@/components/template-editor/step-editor';
import { TimedAlert } from '@/components/timed-alert';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { publicationBlockers, requesterSchema, schemaFields } from '@/lib/form-dsl';
import { cn } from '@/lib/utils';
import type { BreadcrumbItem } from '@/types';
import type { Contact } from '@/types/dossier';
import type { Field, FillerMode, FormSchema, FormValues, Workflow, WorkflowStep } from '@/types/form-dsl';
import type { RequestPayload } from '@inertiajs/core';
import { Head, router, usePage } from '@inertiajs/react';
import { CopyPlus, Plus, Rocket, Save, Sparkles } from 'lucide-react';
import { useMemo, useState } from 'react';

interface EditProps {
    template: { id: number; name: string };
    version: {
        id: number;
        number: number;
        status: 'draft' | 'published' | 'archived';
        schema: FormSchema;
        workflow: Workflow;
        validator_id: number | null;
        notes: string[];
        model: string | null;
        published_at: string | null;
    };
    blockers: string[];
    source: { name: string; text: string | null; pages: string[] } | null;
    contacts: Contact[];
    validators: { id: number; name: string; email: string }[];
    people: { id: number; name: string; email: string }[];
    has_draft: number | null;
}

type Tab = 'preview' | 'fields' | 'workflow';
type EditorForm = { schema: FormSchema; workflow: Workflow; validator_id: number | null };

const move = <T,>(items: T[], index: number, direction: -1 | 1): T[] => {
    const next = [...items];
    const [item] = next.splice(index, 1);
    next.splice(index + direction, 0, item);
    return next;
};

const NO_VALIDATOR = 'publisher';

export default function TemplateEdit({ template, version, source, contacts, validators, people }: EditProps) {
    const isDraft = version.status === 'draft';
    const [data, setData] = useState<EditorForm>({ schema: version.schema, workflow: version.workflow, validator_id: version.validator_id });
    const [processing, setProcessing] = useState(false);
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const { schema, workflow } = data;
    const [tab, setTab] = useState<Tab>('preview');
    const [previewValues, setPreviewValues] = useState<FormValues>({});

    const blockers = useMemo(() => publicationBlockers(schema, workflow), [schema, workflow]);
    const stepIssues = workflow.steps.filter((s) => !s.confirmed || s.kind === null || (s.signer_source === 'preset' && !s.signer?.email)).length;

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Modèles', href: '/templates' },
        { title: `${template.name} — v${version.number}`, href: route('versions.edit', version.id) },
    ];

    const setSchema = (next: FormSchema) => setData((d) => ({ ...d, schema: next }));
    const setSectionFields = (sectionIndex: number, fields: Field[]) =>
        setSchema({ ...schema, sections: schema.sections.map((s, i) => (i === sectionIndex ? { ...s, fields } : s)) });
    const setSteps = (steps: WorkflowStep[]) => setData((d) => ({ ...d, workflow: { steps } }));

    const save = (onSuccess?: () => void) =>
        router.put(route('versions.update', version.id), data as unknown as RequestPayload, {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onSuccess,
        });

    // Nothing to read up front: if something is missing, Publish opens the tab where it is highlighted.
    const publish = () => {
        if (blockers.length > 0) {
            setTab(stepIssues > 0 ? 'workflow' : 'fields');
            window.scrollTo({ top: 0, behavior: 'smooth' });
            return;
        }
        save(() => router.post(route('versions.publish', version.id)));
    };

    const newFieldId = () => {
        const ids = new Set(schemaFields(schema).map((f) => f.id));
        let n = ids.size + 1;
        while (ids.has(`champ_${n}`)) n++;
        return `champ_${n}`;
    };

    let previous: Field[] = [];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${template.name} — revue`} />
            <div className="mx-auto w-full max-w-7xl space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="min-w-0 flex-1 space-y-2">
                        <div className="flex items-center gap-2">
                            <Badge variant={isDraft ? 'secondary' : 'default'}>
                                {isDraft ? 'Brouillon' : version.status === 'published' ? 'Publié' : 'Ancienne version'} · version {version.number}
                            </Badge>
                            {version.model && (
                                <span className="text-muted-foreground flex items-center gap-1 text-xs">
                                    <Sparkles className="size-3" /> proposé par l'IA
                                </span>
                            )}
                        </div>
                        {isDraft ? (
                            <Input
                                value={schema.title}
                                onChange={(e) => setSchema({ ...schema, title: e.target.value })}
                                className="h-11 text-xl font-semibold"
                            />
                        ) : (
                            <h1 className="text-2xl font-semibold tracking-tight">{schema.title}</h1>
                        )}
                    </div>
                    <div className="flex gap-2">
                        {isDraft ? (
                            <>
                                <Button variant="outline" onClick={() => save()} disabled={processing}>
                                    <Save className="size-4" /> Enregistrer
                                </Button>
                                <Button variant="brand" onClick={publish} disabled={processing} data-tour="publish">
                                    <Rocket className="size-4" /> Publier
                                </Button>
                            </>
                        ) : (
                            <Button onClick={() => router.post(route('versions.duplicate', version.id))}>
                                <CopyPlus className="size-4" /> Créer une nouvelle version
                            </Button>
                        )}
                    </div>
                </div>

                <FlashMessage />

                {!isDraft && (
                    <Alert>
                        <AlertDescription>Formulaire publié. Pour le modifier, créez une nouvelle version.</AlertDescription>
                    </Alert>
                )}

                {errors.publish && (
                    <TimedAlert tone="error" resetKey={errors.publish}>
                        {errors.publish}
                    </TimedAlert>
                )}

                <div className="flex gap-1 border-b" data-tour="edit-tabs">
                    {(
                        [
                            ['preview', 'Aperçu'],
                            ['fields', 'Champs'],
                            ['workflow', `Signatures${stepIssues ? ` (${stepIssues} à vérifier)` : ''}`],
                        ] as [Tab, string][]
                    ).map(([key, label]) => (
                        <button
                            key={key}
                            type="button"
                            onClick={() => setTab(key)}
                            className={cn(
                                '-mb-px border-b-2 px-4 py-2 text-sm font-medium',
                                tab === key ? 'border-primary text-foreground' : 'text-muted-foreground hover:text-foreground border-transparent',
                            )}
                        >
                            {label}
                        </button>
                    ))}
                </div>

                {tab === 'fields' && (
                    <div className="max-w-3xl">
                        <fieldset disabled={!isDraft} className="min-w-0 space-y-6">
                            <FillerCard
                                filler={workflow.filler ?? { mode: 'at_launch', user_id: null }}
                                people={people}
                                error={errors['workflow.filler.user_id']}
                                onChange={(filler) => setData((d) => ({ ...d, workflow: { ...d.workflow, filler } }))}
                            />
                            {schema.sections.map((section, sectionIndex) => (
                                <Card key={section.id}>
                                    <CardHeader>
                                        <Input
                                            value={section.title}
                                            onChange={(e) =>
                                                setSchema({
                                                    ...schema,
                                                    sections: schema.sections.map((s, i) =>
                                                        i === sectionIndex ? { ...s, title: e.target.value } : s,
                                                    ),
                                                })
                                            }
                                            className="h-9 font-semibold"
                                        />
                                    </CardHeader>
                                    <CardContent className="space-y-2">
                                        {section.fields.map((field, fieldIndex) => {
                                            const before = previous;
                                            previous = [...previous, field];
                                            return (
                                                <FieldEditor
                                                    key={field.id}
                                                    steps={workflow.steps}
                                                    field={field}
                                                    previousFields={before}
                                                    hasIssue={false}
                                                    isFirst={fieldIndex === 0}
                                                    isLast={fieldIndex === section.fields.length - 1}
                                                    onChange={(next) =>
                                                        setSectionFields(
                                                            sectionIndex,
                                                            section.fields.map((f, i) => (i === fieldIndex ? next : f)),
                                                        )
                                                    }
                                                    onRemove={() =>
                                                        setSectionFields(
                                                            sectionIndex,
                                                            section.fields.filter((_, i) => i !== fieldIndex),
                                                        )
                                                    }
                                                    onMove={(d) => setSectionFields(sectionIndex, move(section.fields, fieldIndex, d))}
                                                />
                                            );
                                        })}
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={() =>
                                                setSectionFields(sectionIndex, [
                                                    ...section.fields,
                                                    {
                                                        id: newFieldId(),
                                                        label: 'Nouveau champ',
                                                        type: 'text',
                                                        required: 'optional',
                                                        certainty: 'explicit',
                                                    },
                                                ])
                                            }
                                        >
                                            <Plus className="size-4" /> Ajouter un champ
                                        </Button>
                                    </CardContent>
                                </Card>
                            ))}
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() =>
                                    setSchema({
                                        ...schema,
                                        sections: [
                                            ...schema.sections,
                                            { id: `section_${schema.sections.length + 1}`, title: 'Nouvelle section', fields: [] },
                                        ],
                                    })
                                }
                            >
                                <Plus className="size-4" /> Ajouter une section
                            </Button>
                        </fieldset>
                    </div>
                )}

                {tab === 'preview' && (
                    <PreviewTab
                        schema={schema}
                        values={previewValues}
                        onChange={(id, value) => setPreviewValues((v) => ({ ...v, [id]: value }))}
                        source={source}
                    />
                )}

                {tab === 'workflow' && (
                    <fieldset disabled={!isDraft} className="space-y-4">
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">Validation du formulaire</CardTitle>
                            </CardHeader>
                            <CardContent className="grid gap-2">
                                <Label>Validateur des formulaires soumis (avant toute signature)</Label>
                                <Select
                                    value={data.validator_id ? String(data.validator_id) : NO_VALIDATOR}
                                    onValueChange={(v) => setData((d) => ({ ...d, validator_id: v === NO_VALIDATOR ? null : Number(v) }))}
                                >
                                    <SelectTrigger className="max-w-md">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value={NO_VALIDATOR}>La personne qui publie (par défaut)</SelectItem>
                                        {validators.map((v) => (
                                            <SelectItem key={v.id} value={String(v.id)}>
                                                {v.name} — {v.email}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </CardContent>
                        </Card>

                        <div className="space-y-3">
                            {workflow.steps.map((step, index) => (
                                <StepEditor
                                    key={step.id}
                                    step={step}
                                    index={index}
                                    contacts={contacts}
                                    isFirst={index === 0}
                                    isLast={index === workflow.steps.length - 1}
                                    onChange={(next) => setSteps(workflow.steps.map((s, i) => (i === index ? next : s)))}
                                    onRemove={() => setSteps(workflow.steps.filter((_, i) => i !== index))}
                                    onMove={(d) => setSteps(move(workflow.steps, index, d))}
                                />
                            ))}
                        </div>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() =>
                                setSteps([
                                    ...workflow.steps,
                                    {
                                        id: `step_${Date.now()}`,
                                        kind: 'signature',
                                        role_label: 'Nouvelle étape',
                                        signer_source: 'designate',
                                        signer: null,
                                        certainty: 'explicit',
                                        confirmed: false,
                                    },
                                ])
                            }
                        >
                            <Plus className="size-4" /> Ajouter une étape
                        </Button>
                    </fieldset>
                )}
            </div>
        </AppLayout>
    );
}

/** The generated form, next to the original Word document, to compare at a glance. */
function PreviewTab({
    schema,
    values,
    onChange,
    source,
}: {
    schema: FormSchema;
    values: FormValues;
    onChange: (id: string, value: unknown) => void;
    source: EditProps['source'];
}) {
    return (
        <div className="grid items-start gap-6 lg:grid-cols-2">
            <section className="min-w-0 space-y-2">
                <div className="flex items-baseline justify-between gap-3">
                    <h2 className="text-sm font-semibold">Formulaire en ligne</h2>
                    <span className="text-muted-foreground text-xs">Essayez-le : rien n'est enregistré.</span>
                </div>
                <div className="bg-muted/40 max-h-[calc(100vh-14rem)] overflow-y-auto rounded-lg border p-3">
                    <FormRenderer schema={requesterSchema(schema)} values={values} onChange={onChange} />
                </div>
            </section>

            <section className="min-w-0 space-y-2">
                <h2 className="text-sm font-semibold">Document Word d'origine</h2>
                <div className="bg-muted/40 max-h-[calc(100vh-14rem)] overflow-y-auto rounded-lg border p-3">
                    {source?.pages.length ? (
                        <div className="space-y-3">
                            {source.pages.map((url, i) => (
                                <img
                                    key={url}
                                    src={url}
                                    alt={`${source.name} — page ${i + 1}`}
                                    className="w-full rounded border bg-white shadow-sm"
                                />
                            ))}
                        </div>
                    ) : (
                        <pre className="text-xs leading-relaxed whitespace-pre-wrap">{source?.text ?? 'Aucun document Word associé.'}</pre>
                    )}
                </div>
            </section>
        </div>
    );
}

/** Who fills in the form, decided once in the template. Signers' own questions are set per field ("Rempli par"). */
function FillerCard({
    filler,
    people,
    error,
    onChange,
}: {
    filler: NonNullable<Workflow['filler']>;
    people: EditProps['people'];
    error?: string;
    onChange: (filler: NonNullable<Workflow['filler']>) => void;
}) {
    const options: { mode: FillerMode; title: string; hint: string }[] = [
        { mode: 'at_launch', title: 'Choisi au lancement', hint: 'Vous décidez à chaque fois' },
        { mode: 'employee', title: 'Le salarié concerné', hint: 'Chaque salarié remplit le sien' },
        { mode: 'person', title: 'Une personne précise', hint: 'Toujours la même (ex. un manager)' },
    ];

    return (
        <Card>
            <CardHeader>
                <CardTitle className="text-base">Qui remplit ce formulaire ?</CardTitle>
            </CardHeader>
            <CardContent className="space-y-3">
                <div className="grid gap-2 sm:grid-cols-3">
                    {options.map((o) => (
                        <button
                            key={o.mode}
                            type="button"
                            onClick={() => onChange({ mode: o.mode, user_id: o.mode === 'person' ? filler.user_id : null })}
                            className={cn(
                                'rounded-lg border-2 p-3 text-left transition-colors',
                                filler.mode === o.mode
                                    ? 'border-brand-ink bg-brand-mist dark:border-brand-steel-light dark:bg-white/5'
                                    : 'hover:bg-accent',
                            )}
                        >
                            <p className="text-sm font-medium">{o.title}</p>
                            <p className="text-muted-foreground text-xs">{o.hint}</p>
                        </button>
                    ))}
                </div>
                {filler.mode === 'person' && (
                    <div className="grid gap-1.5">
                        <Select
                            value={filler.user_id ? String(filler.user_id) : undefined}
                            onValueChange={(v) => onChange({ mode: 'person', user_id: Number(v) })}
                        >
                            <SelectTrigger className="max-w-md">
                                <SelectValue placeholder="Choisir la personne" />
                            </SelectTrigger>
                            <SelectContent>
                                {people.map((p) => (
                                    <SelectItem key={p.id} value={String(p.id)}>
                                        {p.name} — {p.email}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        {error && <p className="text-destructive text-sm">{error}</p>}
                    </div>
                )}
                <p className="text-muted-foreground text-xs">
                    Une question réservée à un signataire (ex. « Prévu au budget » pour le DAF) se règle champ par champ, avec « Rempli par ».
                </p>
            </CardContent>
        </Card>
    );
}
