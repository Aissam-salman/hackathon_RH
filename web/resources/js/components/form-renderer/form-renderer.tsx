import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { visibleFieldIds } from '@/lib/form-dsl';
import { cn } from '@/lib/utils';
import type { Attachment } from '@/types/dossier';
import type { Field, FormSchema, FormValues } from '@/types/form-dsl';
import { useMemo } from 'react';
import { FieldControl } from './field-control';
import { FileField } from './file-field';
import { formatValue } from './format';
import { TableField } from './table-field';

export interface FormRendererProps {
    schema: FormSchema;
    values: FormValues;
    onChange?: (fieldId: string, value: unknown) => void;
    errors?: Record<string, string>;
    readOnly?: boolean;
    attachments?: Attachment[];
    uploadUrl?: string;
    onAttachmentUploaded?: (attachment: Attachment) => void;
    /** Role label of each signer step, to say who answers signer fields ("Complété par DAF"). */
    signerRoles?: Record<string, string>;
}

/**
 * Renders a form DSL schema, editable or read-only. Visibility rules mirror the server (app/Forms/RulesBuilder.php).
 * The same component serves the requester form, the admin preview and the frozen view shown to signers.
 */
export function FormRenderer({
    schema,
    values,
    onChange,
    errors = {},
    readOnly = false,
    attachments = [],
    uploadUrl,
    onAttachmentUploaded,
    signerRoles = {},
}: FormRendererProps) {
    const visible = useMemo(() => visibleFieldIds(schema, values), [schema, values]);

    return (
        <div className="space-y-6">
            {schema.sections.map((section) => {
                const fields = section.fields.filter((field) => visible.has(field.id));
                if (fields.length === 0) return null;

                return (
                    <Card key={section.id}>
                        <CardHeader>
                            <CardTitle className="text-lg">{section.title}</CardTitle>
                        </CardHeader>
                        <CardContent className={cn('grid gap-6', readOnly && 'gap-4')}>
                            {fields.map((field) => (
                                <FieldRow
                                    key={field.id}
                                    field={field}
                                    value={values[field.id] ?? null}
                                    onChange={(value) => onChange?.(field.id, value)}
                                    errors={errors}
                                    readOnly={readOnly}
                                    attachments={attachments}
                                    uploadUrl={uploadUrl}
                                    onAttachmentUploaded={onAttachmentUploaded}
                                    signerRole={field.filled_by ? (signerRoles[field.filled_by] ?? 'un signataire') : undefined}
                                />
                            ))}
                        </CardContent>
                    </Card>
                );
            })}
        </div>
    );
}

interface FieldRowProps {
    field: Field;
    value: unknown;
    onChange: (value: unknown) => void;
    errors: Record<string, string>;
    readOnly: boolean;
    attachments: Attachment[];
    uploadUrl?: string;
    onAttachmentUploaded?: (attachment: Attachment) => void;
    signerRole?: string;
}

function FieldRow({ field, value, onChange, errors, readOnly, attachments, uploadUrl, onAttachmentUploaded, signerRole }: FieldRowProps) {
    const error = errors[field.id];
    const isWide = field.type === 'table' || field.type === 'textarea';

    const control = (() => {
        if (field.type === 'table') {
            return <TableField field={field} value={value} onChange={onChange} errors={errors} readOnly={readOnly} />;
        }
        if (field.type === 'file') {
            return (
                <FileField
                    field={field}
                    value={value}
                    attachments={attachments}
                    onChange={onChange}
                    uploadUrl={uploadUrl}
                    onUploaded={onAttachmentUploaded}
                    readOnly={readOnly}
                    invalid={Boolean(error)}
                />
            );
        }
        if (readOnly) {
            return <p className={cn('text-sm', isWide && 'whitespace-pre-line')}>{formatValue(field, value)}</p>;
        }
        return <FieldControl field={field} value={value} onChange={onChange} invalid={Boolean(error)} />;
    })();

    if (readOnly) {
        return (
            <div className={cn('grid gap-1', !isWide && field.type !== 'file' && 'sm:grid-cols-[minmax(0,16rem)_1fr] sm:gap-4')}>
                <dt className="text-muted-foreground text-sm">
                    {field.label}
                    {signerRole && <span className="block text-xs italic">complété par {signerRole} à la signature</span>}
                </dt>
                <dd>{control}</dd>
            </div>
        );
    }

    return (
        <div className="grid gap-2">
            <Label htmlFor={field.id} className="leading-snug">
                {field.label}
                {field.required === 'required' && (
                    <span className="text-destructive" aria-hidden>
                        {' '}
                        *
                    </span>
                )}
            </Label>
            {field.help && <p className="text-muted-foreground text-sm">{field.help}</p>}
            {control}
            {error && <p className="text-destructive text-sm">{error}</p>}
        </div>
    );
}
