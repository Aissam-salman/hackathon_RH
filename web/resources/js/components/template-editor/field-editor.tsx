import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { cn } from '@/lib/utils';
import type { ChoiceOption, Condition, ConditionOperator, Field, FieldType, RequiredState, TableColumn } from '@/types/form-dsl';
import { ArrowDown, ArrowUp, ChevronDown, ChevronRight, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { CertaintyBadge, SourceQuote } from './certainty-badge';
import { Segmented } from './segmented';

const TYPES: { value: FieldType; label: string }[] = [
    { value: 'text', label: 'Texte court' },
    { value: 'textarea', label: 'Texte long' },
    { value: 'email', label: 'E-mail' },
    { value: 'date', label: 'Date' },
    { value: 'number', label: 'Nombre' },
    { value: 'money', label: 'Montant (€)' },
    { value: 'boolean', label: 'Oui / Non' },
    { value: 'choice', label: 'Choix' },
    { value: 'table', label: 'Tableau' },
    { value: 'file', label: 'Pièce jointe' },
];

const REQUIRED: { value: RequiredState; label: string; tone?: 'warning' }[] = [
    { value: 'required', label: 'Obligatoire' },
    { value: 'optional', label: 'Facultatif' },
    { value: 'unknown', label: 'À décider', tone: 'warning' },
];

const OPERATORS: { value: ConditionOperator; label: string }[] = [
    { value: 'eq', label: 'est égal à' },
    { value: 'neq', label: 'est différent de' },
    { value: 'in', label: 'est parmi' },
    { value: 'contains', label: 'contient' },
    { value: 'filled', label: 'est renseigné' },
];

const slug = (text: string) =>
    text
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '_')
        .replace(/^_+|_+$/g, '')
        .slice(0, 40) || 'option';

interface FieldEditorProps {
    field: Field;
    previousFields: Field[];
    onChange: (field: Field) => void;
    onRemove: () => void;
    onMove: (direction: -1 | 1) => void;
    isFirst: boolean;
    isLast: boolean;
    hasIssue: boolean;
}

export function FieldEditor({ field, previousFields, onChange, onRemove, onMove, isFirst, isLast, hasIssue }: FieldEditorProps) {
    const [open, setOpen] = useState(hasIssue);
    const set = (patch: Partial<Field>) => onChange({ ...field, ...patch });

    return (
        <div className={cn('rounded-lg border', hasIssue && 'border-amber-400 dark:border-amber-700')}>
            <div className="flex items-center gap-2 p-3">
                <button type="button" onClick={() => setOpen(!open)} className="flex min-w-0 flex-1 items-center gap-2 text-left">
                    {open ? <ChevronDown className="size-4 shrink-0" /> : <ChevronRight className="size-4 shrink-0" />}
                    <span className="truncate font-medium">{field.label || 'Sans libellé'}</span>
                    <span className="text-muted-foreground shrink-0 text-xs">{TYPES.find((t) => t.value === field.type)?.label}</span>
                    {field.required === 'required' && <span className="text-destructive">*</span>}
                    {field.visible_if && <span className="text-muted-foreground shrink-0 text-xs">· conditionnel</span>}
                </button>
                <CertaintyBadge certainty={field.certainty} />
                {hasIssue && <span className="size-2 shrink-0 rounded-full bg-amber-500" title="À confirmer" />}
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    className="size-7"
                    disabled={isFirst}
                    onClick={() => onMove(-1)}
                    aria-label="Monter"
                >
                    <ArrowUp className="size-3.5" />
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    className="size-7"
                    disabled={isLast}
                    onClick={() => onMove(1)}
                    aria-label="Descendre"
                >
                    <ArrowDown className="size-3.5" />
                </Button>
                <Button type="button" variant="ghost" size="icon" className="size-7" onClick={onRemove} aria-label="Supprimer le champ">
                    <Trash2 className="size-3.5" />
                </Button>
            </div>

            {open && (
                <div className="grid gap-4 border-t p-3">
                    <SourceQuote source={field.source} />

                    <div className="grid gap-3 sm:grid-cols-[1fr_12rem]">
                        <div className="grid gap-1.5">
                            <Label>Libellé</Label>
                            <Input value={field.label} onChange={(e) => set({ label: e.target.value })} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label>Type</Label>
                            <Select value={field.type} onValueChange={(type) => set({ type: type as FieldType })}>
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {TYPES.map((t) => (
                                        <SelectItem key={t.value} value={t.value}>
                                            {t.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-3">
                        <Label className="w-28">Réponse</Label>
                        <Segmented value={field.required} options={REQUIRED} onChange={(required) => set({ required })} />
                    </div>

                    {field.type === 'choice' && (
                        <>
                            <div className="flex flex-wrap items-center gap-3">
                                <Label className="w-28">Nombre de choix</Label>
                                <Segmented
                                    value={field.multiple === true ? 'multiple' : field.multiple === false ? 'single' : 'unknown'}
                                    options={[
                                        { value: 'single', label: 'Un seul' },
                                        { value: 'multiple', label: 'Plusieurs' },
                                        { value: 'unknown', label: 'À décider', tone: 'warning' },
                                    ]}
                                    onChange={(v) => set({ multiple: v === 'unknown' ? null : v === 'multiple' })}
                                />
                            </div>
                            <OptionsEditor options={field.options ?? []} onChange={(options) => set({ options })} />
                        </>
                    )}

                    {field.type === 'table' && <TableEditor field={field} onChange={set} />}

                    <div className="grid gap-1.5">
                        <Label>Texte d'aide affiché sous la question (facultatif)</Label>
                        <Input value={field.help ?? ''} onChange={(e) => set({ help: e.target.value || null })} />
                    </div>

                    <ConditionEditor
                        condition={field.visible_if ?? null}
                        previousFields={previousFields}
                        onChange={(visible_if) => set({ visible_if })}
                    />

                    {field.certainty === 'uncertain' && (
                        <label className="flex items-center gap-2 rounded-md bg-amber-50 p-2 text-sm dark:bg-amber-950/40">
                            <Checkbox checked={field.confirmed === true} onCheckedChange={(c) => set({ confirmed: c === true })} />
                            J'ai vérifié ce champ dans le document Word.
                        </label>
                    )}
                </div>
            )}
        </div>
    );
}

function OptionsEditor({ options, onChange }: { options: ChoiceOption[]; onChange: (options: ChoiceOption[]) => void }) {
    const update = (index: number, label: string) =>
        onChange(options.map((o, i) => (i === index ? { label, value: o.value.startsWith('option') || !o.value ? slug(label) : o.value } : o)));

    return (
        <div className="grid gap-2">
            <Label>Options</Label>
            {options.map((option, index) => (
                <div key={index} className="flex gap-2">
                    <Input value={option.label} onChange={(e) => update(index, e.target.value)} />
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        onClick={() => onChange(options.filter((_, i) => i !== index))}
                        aria-label="Retirer"
                    >
                        <Trash2 className="size-4" />
                    </Button>
                </div>
            ))}
            <Button
                type="button"
                variant="outline"
                size="sm"
                className="w-fit"
                onClick={() => onChange([...options, { value: `option_${options.length + 1}`, label: '' }])}
            >
                <Plus className="size-4" /> Ajouter une option
            </Button>
        </div>
    );
}

function TableEditor({ field, onChange }: { field: Field; onChange: (patch: Partial<Field>) => void }) {
    const columns = field.columns ?? [];
    const setColumn = (index: number, patch: Partial<TableColumn>) =>
        onChange({ columns: columns.map((c, i) => (i === index ? { ...c, ...patch } : c)) });

    return (
        <div className="grid gap-3">
            <div className="grid gap-2">
                <Label>Colonnes</Label>
                {columns.map((column, index) => (
                    <div key={index} className="flex gap-2">
                        <Input
                            value={column.label}
                            onChange={(e) => setColumn(index, { label: e.target.value, id: column.id || slug(e.target.value) })}
                        />
                        <Select value={column.type} onValueChange={(type) => setColumn(index, { type: type as TableColumn['type'] })}>
                            <SelectTrigger className="w-40">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {TYPES.filter((t) => t.value !== 'table' && t.value !== 'file').map((t) => (
                                    <SelectItem key={t.value} value={t.value}>
                                        {t.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            onClick={() => onChange({ columns: columns.filter((_, i) => i !== index) })}
                        >
                            <Trash2 className="size-4" />
                        </Button>
                    </div>
                ))}
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    className="w-fit"
                    onClick={() => onChange({ columns: [...columns, { id: `col_${columns.length + 1}`, label: '', type: 'text' }] })}
                >
                    <Plus className="size-4" /> Ajouter une colonne
                </Button>
            </div>
            <div className="grid gap-1.5">
                <Label>Lignes fixes (une par ligne, vide = lignes libres)</Label>
                <Textarea
                    value={(field.rows ?? []).join('\n')}
                    onChange={(e) => {
                        const rows = e.target.value.split('\n');
                        onChange({ rows: rows.some((r) => r.trim()) ? rows : undefined });
                    }}
                />
            </div>
        </div>
    );
}

function ConditionEditor({
    condition,
    previousFields,
    onChange,
}: {
    condition: Condition | null;
    previousFields: Field[];
    onChange: (condition: Condition | null) => void;
}) {
    // The editor handles simple conditions; combined ones (all/any/not) are kept as-is.
    if (condition && !('field' in condition)) {
        return <p className="text-muted-foreground text-xs">Condition d'affichage combinée (conservée telle quelle).</p>;
    }

    const target = previousFields.find((f) => f.id === condition?.field);
    const choices =
        target?.type === 'boolean'
            ? [
                  { value: 'true', label: 'Oui' },
                  { value: 'false', label: 'Non' },
              ]
            : (target?.options ?? []);

    const toValue = (raw: string): unknown => (target?.type === 'boolean' ? raw === 'true' : raw);
    const currentValue = condition && 'value' in condition ? condition.value : undefined;

    return (
        <div className="grid gap-2">
            <label className="flex items-center gap-2 text-sm font-medium">
                <Checkbox
                    checked={condition !== null}
                    disabled={previousFields.length === 0}
                    onCheckedChange={(c) => onChange(c === true && previousFields[0] ? { field: previousFields[0].id, op: 'filled' } : null)}
                />
                Afficher seulement si…
            </label>
            {condition && 'field' in condition && (
                <div className="flex flex-wrap gap-2 pl-6">
                    <Select value={condition.field} onValueChange={(field) => onChange({ field, op: condition.op })}>
                        <SelectTrigger className="w-56">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {previousFields.map((f) => (
                                <SelectItem key={f.id} value={f.id}>
                                    {f.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <Select value={condition.op} onValueChange={(op) => onChange({ field: condition.field, op: op as ConditionOperator })}>
                        <SelectTrigger className="w-40">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {OPERATORS.map((o) => (
                                <SelectItem key={o.value} value={o.value}>
                                    {o.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    {condition.op !== 'filled' && condition.op !== 'empty' && condition.op !== 'in' && condition.op !== 'not_in' && (
                        <Select
                            value={currentValue === undefined || currentValue === null ? '' : String(currentValue)}
                            onValueChange={(raw) => onChange({ ...condition, value: toValue(raw) })}
                        >
                            <SelectTrigger className="w-44">
                                <SelectValue placeholder="valeur" />
                            </SelectTrigger>
                            <SelectContent>
                                {choices.map((c) => (
                                    <SelectItem key={c.value} value={c.value}>
                                        {c.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    )}
                    {(condition.op === 'in' || condition.op === 'not_in') && (
                        <div className="flex flex-wrap gap-3">
                            {choices.map((c) => {
                                const values = Array.isArray(currentValue) ? (currentValue as string[]) : [];
                                return (
                                    <label key={c.value} className="flex items-center gap-1.5 text-sm">
                                        <Checkbox
                                            checked={values.includes(c.value)}
                                            onCheckedChange={(checked) =>
                                                onChange({
                                                    ...condition,
                                                    value: checked === true ? [...values, c.value] : values.filter((v) => v !== c.value),
                                                })
                                            }
                                        />
                                        {c.label}
                                    </label>
                                );
                            })}
                        </div>
                    )}
                </div>
            )}
        </div>
    );
}
