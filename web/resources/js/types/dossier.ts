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
