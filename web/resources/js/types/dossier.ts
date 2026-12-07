import type { FormSchema, FormValues, Workflow } from '@/types/form-dsl';

export interface DossierState {
    name: string;
    label: string;
}

export interface Attachment {
    id: number;
    field_id: string;
    name: string;
    size: number;
    url: string;
}

export interface DossierDetail {
    id: string;
    reference: string;
    template: string;
    version: number;
    requester: string;
    employee: { name: string; email: string } | null;
    state: DossierState;
    submitted_at: string | null;
    data: FormValues;
}

export interface DossierPageProps {
    dossier: DossierDetail;
    schema: FormSchema;
    workflow: Workflow;
    attachments: Attachment[];
    [key: string]: unknown;
}

export type StepStatus = 'waiting' | 'invited' | 'signed' | 'refused' | 'cancelled';

export interface CircuitStep {
    id: number;
    position: number;
    kind: 'signature' | 'approval';
    role_label: string;
    signer_name: string | null;
    signer_email: string | null;
    status: StepStatus;
    invited_at: string | null;
    last_sent_at: string | null;
    last_send_error: string | null;
    decided_at: string | null;
    decision_comment: string | null;
    template_step_id: string | null;
    decision_data: Record<string, unknown> | null;
}

export interface Review {
    decision: 'approved' | 'rejected';
    comment: string | null;
    reviewer: string;
    decided_at: string;
}

export interface HistoryEvent {
    id: number;
    event: string;
    actor: string | null;
    occurred_at: string;
    payload: Record<string, unknown> | null;
}

export interface Contact {
    id: number;
    name: string;
    email: string;
    job_title: string | null;
}
