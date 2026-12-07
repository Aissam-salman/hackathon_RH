import { Input } from '@/components/ui/input';
import type { Attachment } from '@/types/dossier';
import type { Field } from '@/types/form-dsl';
import { LoaderCircle, Paperclip, X } from 'lucide-react';
import { useState } from 'react';
import { formatSize } from './format';

interface FileFieldProps {
    field: Field;
    value: unknown;
    attachments: Attachment[];
    onChange?: (ids: number[]) => void;
    uploadUrl?: string;
    onUploaded?: (attachment: Attachment) => void;
    readOnly?: boolean;
    invalid?: boolean;
}

const xsrfToken = () =>
    decodeURIComponent(
        document.cookie
            .split('; ')
            .find((cookie) => cookie.startsWith('XSRF-TOKEN='))
            ?.split('=')[1] ?? '',
    );

export function FileField({ field, value, attachments, onChange, uploadUrl, onUploaded, readOnly, invalid }: FileFieldProps) {
    const ids = Array.isArray(value) ? (value as number[]) : [];
    const files = attachments.filter((attachment) => ids.includes(attachment.id));
    const [uploading, setUploading] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const upload = async (file: File) => {
        if (!uploadUrl) return;
        setUploading(true);
        setError(null);

        const body = new FormData();
        body.append('field_id', field.id);
        body.append('file', file);

        try {
            const response = await fetch(uploadUrl, {
                method: 'POST',
                body,
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-XSRF-TOKEN': xsrfToken() },
            });
            const json = await response.json();

            if (!response.ok) {
                setError(json.errors?.file?.[0] ?? json.message ?? "Échec de l'envoi du fichier.");
                return;
            }

            onUploaded?.(json as Attachment);
            onChange?.([...ids, json.id]);
        } catch {
            setError("Échec de l'envoi du fichier.");
        } finally {
            setUploading(false);
        }
    };

    return (
        <div className="space-y-2">
            {files.length > 0 && (
                <ul className="space-y-1">
                    {files.map((attachment) => (
                        <li key={attachment.id} className="flex items-center gap-2 text-sm">
                            <Paperclip className="text-muted-foreground size-4" />
                            <a href={attachment.url} className="underline underline-offset-4">
                                {attachment.name}
                            </a>
                            <span className="text-muted-foreground">({formatSize(attachment.size)})</span>
                            {!readOnly && (
                                <button
                                    type="button"
                                    aria-label={`Retirer ${attachment.name}`}
                                    className="text-muted-foreground hover:text-destructive"
                                    onClick={() => onChange?.(ids.filter((id) => id !== attachment.id))}
                                >
                                    <X className="size-4" />
                                </button>
                            )}
                        </li>
                    ))}
                </ul>
            )}
            {readOnly && files.length === 0 && <p className="text-muted-foreground text-sm">Aucun fichier.</p>}
            {!readOnly && (
                <div className="flex items-center gap-3">
                    <Input
                        id={field.id}
                        type="file"
                        accept={field.file?.accept?.join(',')}
                        disabled={uploading}
                        aria-invalid={invalid}
                        className="max-w-sm"
                        onChange={(e) => {
                            const file = e.target.files?.[0];
                            if (file) void upload(file);
                            e.target.value = '';
                        }}
                    />
                    {uploading && <LoaderCircle className="text-muted-foreground size-4 animate-spin" />}
                </div>
            )}
            {error && <p className="text-destructive text-sm">{error}</p>}
        </div>
    );
}
