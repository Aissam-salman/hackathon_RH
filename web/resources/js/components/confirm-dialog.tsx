import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import type { ReactNode } from 'react';
import { useState } from 'react';

interface ConfirmDialogProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    description: ReactNode;
    confirmLabel: string;
    tone?: 'danger' | 'default';
    /** Optional free-text reason (e.g. why a dossier is cancelled). */
    reasonLabel?: string;
    onConfirm: (reason: string) => void;
    processing?: boolean;
}

/** Plain-language confirmation for actions that are hard to undo. */
export function ConfirmDialog({
    open,
    onOpenChange,
    title,
    description,
    confirmLabel,
    tone = 'default',
    reasonLabel,
    onConfirm,
    processing,
}: ConfirmDialogProps) {
    const [reason, setReason] = useState('');

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription asChild>
                        <div className="space-y-2 text-sm">{description}</div>
                    </DialogDescription>
                </DialogHeader>
                {reasonLabel && (
                    <div className="grid gap-2">
                        <Label htmlFor="confirm-reason">{reasonLabel}</Label>
                        <Textarea id="confirm-reason" value={reason} onChange={(e) => setReason(e.target.value)} />
                    </div>
                )}
                <DialogFooter className="gap-2">
                    <Button variant="outline" onClick={() => onOpenChange(false)} disabled={processing}>
                        Annuler
                    </Button>
                    <Button variant={tone === 'danger' ? 'destructive' : 'default'} onClick={() => onConfirm(reason)} disabled={processing}>
                        {confirmLabel}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
