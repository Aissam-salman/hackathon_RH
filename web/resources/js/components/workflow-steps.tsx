import type { Workflow } from '@/types/form-dsl';

const sourceLabel = {
    preset: null,
    requester: 'La personne qui remplit',
    employee: 'Le salarié concerné',
    designate: 'À désigner avant envoi',
} as const;

/** Planned signature circuit of a template version. */
export function WorkflowSteps({ workflow }: { workflow: Workflow }) {
    return (
        <ol className="space-y-3">
            {workflow.steps.map((step, index) => (
                <li key={step.id} className="flex gap-3">
                    <span className="flex size-6 shrink-0 items-center justify-center rounded-full border text-xs font-medium">{index + 1}</span>
                    <div className="text-sm">
                        <p className="font-medium">
                            {step.role_label}
                            <span className="text-muted-foreground font-normal"> · {step.kind === 'approval' ? 'validation' : 'signature'}</span>
                        </p>
                        <p className="text-muted-foreground">{step.signer?.name ?? sourceLabel[step.signer_source]}</p>
                    </div>
                </li>
            ))}
        </ol>
    );
}
