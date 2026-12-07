import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { cn } from '@/lib/utils';
import type { Contact } from '@/types/dossier';
import type { WorkflowStep } from '@/types/form-dsl';
import { ArrowDown, ArrowUp, Trash2 } from 'lucide-react';
import { CertaintyBadge, SourceQuote } from './certainty-badge';
import { Segmented } from './segmented';

const SOURCES: { value: WorkflowStep['signer_source']; label: string }[] = [
    { value: 'preset', label: 'Toujours la même personne' },
    { value: 'requester', label: 'La personne qui a rempli le formulaire' },
    { value: 'employee', label: 'Le salarié concerné' },
    { value: 'designate', label: 'Choisie par les RH à chaque dossier' },
];

interface StepEditorProps {
    step: WorkflowStep;
    index: number;
    contacts: Contact[];
    onChange: (step: WorkflowStep) => void;
    onRemove: () => void;
    onMove: (direction: -1 | 1) => void;
    isFirst: boolean;
    isLast: boolean;
}

/** One step of the signing circuit: nature, order and recipient must be confirmed (CDC 4.3, 6.1). */
export function StepEditor({ step, index, contacts, onChange, onRemove, onMove, isFirst, isLast }: StepEditorProps) {
    const set = (patch: Partial<WorkflowStep>) => onChange({ ...step, ...patch });
    const contact = contacts.find((c) => c.email === step.signer?.email);
    const needsAttention = !step.confirmed || step.kind === null || (step.signer_source === 'preset' && !step.signer?.email);

    return (
        <div className={cn('grid gap-3 rounded-lg border p-3', needsAttention && 'border-amber-400 dark:border-amber-700')}>
            <div className="flex items-center gap-2">
                <span className="flex size-6 shrink-0 items-center justify-center rounded-full border text-xs font-medium">{index + 1}</span>
                <Input value={step.role_label} onChange={(e) => set({ role_label: e.target.value })} className="h-8 font-medium" />
                <CertaintyBadge certainty={step.certainty} />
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
                <Button type="button" variant="ghost" size="icon" className="size-7" onClick={onRemove} aria-label="Supprimer l'étape">
                    <Trash2 className="size-3.5" />
                </Button>
            </div>

            <SourceQuote source={step.source} />

            <div className="flex flex-wrap items-center gap-3">
                <Label className="w-28">Action</Label>
                <Segmented
                    value={step.kind ?? 'unknown'}
                    options={[
                        { value: 'signature', label: 'Signature' },
                        { value: 'approval', label: 'Validation' },
                        { value: 'unknown', label: 'À décider', tone: 'warning' },
                    ]}
                    onChange={(kind) => set({ kind: kind === 'unknown' ? null : kind })}
                />
            </div>

            <div className="flex flex-wrap items-center gap-3">
                <Label className="w-28">Qui ?</Label>
                <Select
                    value={step.signer_source}
                    onValueChange={(source) =>
                        set({
                            signer_source: source as WorkflowStep['signer_source'],
                            signer: source === 'preset' ? (step.signer ?? { name: null, email: null }) : null,
                        })
                    }
                >
                    <SelectTrigger className="w-64">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        {SOURCES.map((s) => (
                            <SelectItem key={s.value} value={s.value}>
                                {s.label}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </div>

            {step.signer_source === 'preset' && (
                <div className="grid gap-2 pl-0 sm:pl-[7.75rem]">
                    <Select
                        value={contact ? String(contact.id) : ''}
                        onValueChange={(id) => {
                            const picked = contacts.find((c) => String(c.id) === id);
                            if (picked) set({ signer: { name: picked.name, email: picked.email } });
                        }}
                    >
                        <SelectTrigger>
                            <SelectValue
                                placeholder={step.signer?.name ? `${step.signer.name} — choisir dans l'annuaire` : "Choisir dans l'annuaire"}
                            />
                        </SelectTrigger>
                        <SelectContent>
                            {contacts.map((c) => (
                                <SelectItem key={c.id} value={String(c.id)}>
                                    {c.name} — {c.email}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <div className="grid gap-2 sm:grid-cols-2">
                        <Input
                            placeholder="Nom"
                            value={step.signer?.name ?? ''}
                            onChange={(e) => set({ signer: { name: e.target.value || null, email: step.signer?.email ?? null } })}
                        />
                        <Input
                            placeholder="Adresse e-mail"
                            type="email"
                            value={step.signer?.email ?? ''}
                            onChange={(e) => set({ signer: { name: step.signer?.name ?? null, email: e.target.value || null } })}
                        />
                    </div>
                </div>
            )}

            <label className={cn('flex items-center gap-2 rounded-md p-2 text-sm', !step.confirmed && 'bg-amber-50 dark:bg-amber-950/40')}>
                <Checkbox checked={step.confirmed} onCheckedChange={(c) => set({ confirmed: c === true })} />
                J'ai vérifié cette étape : l'action, la personne et sa place dans l'ordre.
            </label>
        </div>
    );
}
