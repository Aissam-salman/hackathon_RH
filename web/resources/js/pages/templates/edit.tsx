import { FlashMessage } from '@/components/flash-message';
import { FormRenderer } from '@/components/form-renderer/form-renderer';
import { FieldEditor } from '@/components/template-editor/field-editor';
import { StepEditor } from '@/components/template-editor/step-editor';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { publicationBlockers, schemaFields } from '@/lib/form-dsl';
import { cn } from '@/lib/utils';
import type { BreadcrumbItem } from '@/types';
import type { Contact } from '@/types/dossier';
import type { Field, FormSchema, FormValues, Workflow, WorkflowStep } from '@/types/form-dsl';
import type { RequestPayload } from '@inertiajs/core';
import { Head, router, usePage } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, CopyPlus, Plus, Rocket, Save, Sparkles } from 'lucide-react';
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
    source: { name: string; text: string | null } | null;
    contacts: Contact[];
    validators: { id: number; name: string; email: string }[];
    has_draft: number | null;
}

type Tab = 'fields' | 'workflow' | 'preview' | 'source';
type EditorForm = { schema: FormSchema; workflow: Workflow; validator_id: number | null };

const move = <T,>(items: T[], index: number, direction: -1 | 1): T[] => {
    const next = [...items];
    const [item] = next.splice(index, 1);
    next.splice(index + direction, 0, item);
    return next;
};

const NO_VALIDATOR = 'publisher';

export default function TemplateEdit({ template, version, source, contacts, validators }: EditProps) {
    const isDraft = version.status === 'draft';
    const [data, setData] = useState<EditorForm>({ schema: version.schema, workflow: version.workflow, validator_id: version.validator_id });
    const [processing, setProcessing] = useState(false);
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const { schema, workflow } = data;
    const [tab, setTab] = useState<Tab>('fields');
    const [previewValues, setPreviewValues] = useState<FormValues>({});

    const blockers = useMemo(() => publicationBlockers(schema, workflow), [schema, workflow]);
    const fieldIssues = useMemo(() => {
        const ids = new Set<string>();
        for (const f of schemaFields(schema)) {
            if (
                f.required === 'unknown' ||
                (f.type === 'choice' && typeof f.multiple !== 'boolean') ||
                (f.certainty === 'uncertain' && !f.confirmed)
            ) {
                ids.add(f.id);
            }
        }
        return ids;
    }, [schema]);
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

    const publish = () => save(() => router.post(route('versions.publish', version.id)));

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
            <div className="mx-auto w-full max-w-6xl space-y-6 p-4">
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
                                <Button variant="brand" onClick={publish} disabled={processing || blockers.length > 0}>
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
                        <AlertDescription>
                            Cette version est figée : les dossiers créés avec elle ne changeront jamais. Pour modifier le modèle, créez une nouvelle
                            version ; elle restera un brouillon tant qu'elle n'est pas publiée.
                        </AlertDescription>
                    </Alert>
                )}

                {isDraft &&
                    (blockers.length > 0 ? (
                        <Alert className="border-amber-300 bg-amber-50 dark:border-amber-800 dark:bg-amber-950/40">
                            <AlertTriangle className="size-4" />
                            <AlertTitle>Encore {blockers.length} point(s) à vérifier avant de publier</AlertTitle>
                            <AlertDescription>
                                <ul className="mt-1 max-h-40 list-disc space-y-0.5 overflow-y-auto pl-4">
                                    {blockers.map((b, i) => (
                                        <li key={i}>{b}</li>
                                    ))}
                                </ul>
                            </AlertDescription>
                        </Alert>
                    ) : (
                        <Alert className="border-emerald-300 bg-emerald-50 dark:border-emerald-800 dark:bg-emerald-950/40">
                            <CheckCircle2 className="size-4" />
                            <AlertDescription>
                                Tout est vérifié : vous pouvez publier le formulaire. Il sera alors proposé dans « Nouveau dossier ».
                            </AlertDescription>
                        </Alert>
                    ))}

                {errors.publish && (
                    <Alert variant="destructive">
                        <AlertDescription>{errors.publish}</AlertDescription>
                    </Alert>
                )}

                {version.notes.length > 0 && isDraft && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <Sparkles className="size-4" /> Remarques de l'IA
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <ul className="text-muted-foreground list-disc space-y-1 pl-4 text-sm">
                                {version.notes.map((note, i) => (
                                    <li key={i}>{note}</li>
                                ))}
                            </ul>
                        </CardContent>
                    </Card>
                )}

                <div className="flex gap-1 border-b">
                    {(
                        [
                            ['fields', `Champs${fieldIssues.size ? ` (${fieldIssues.size})` : ''}`],
                            ['workflow', `Signatures${stepIssues ? ` (${stepIssues})` : ''}`],
                            ['preview', 'Aperçu'],
                            ['source', 'Document Word'],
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
                    <fieldset disabled={!isDraft} className="space-y-6">
                        {schema.sections.map((section, sectionIndex) => (
                            <Card key={section.id}>
                                <CardHeader>
                                    <Input
                                        value={section.title}
                                        onChange={(e) =>
                                            setSchema({
                                                ...schema,
                                                sections: schema.sections.map((s, i) => (i === sectionIndex ? { ...s, title: e.target.value } : s)),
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
                                                field={field}
                                                previousFields={before}
                                                hasIssue={fieldIssues.has(field.id)}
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

                {tab === 'preview' && (
                    <div className="space-y-3">
                        <p className="text-muted-foreground text-sm">Essayez le formulaire comme le ferait un salarié. Rien n'est enregistré.</p>
                        <FormRenderer
                            schema={schema}
                            values={previewValues}
                            onChange={(id, value) => setPreviewValues((v) => ({ ...v, [id]: value }))}
                        />
                    </div>
                )}

                {tab === 'source' && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">{source?.name ?? 'Aucun document source'}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <pre className="max-h-[70vh] overflow-auto text-xs leading-relaxed whitespace-pre-wrap">{source?.text ?? '—'}</pre>
                        </CardContent>
                    </Card>
                )}
            </div>
        </AppLayout>
    );
}
