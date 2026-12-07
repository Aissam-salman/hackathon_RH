import { Alert, AlertDescription } from '@/components/ui/alert';
import type { SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import { CheckCircle2 } from 'lucide-react';

export function FlashMessage() {
    const { flash } = usePage<SharedData & { flash: { success: string | null } }>().props;

    if (!flash?.success) return null;

    return (
        <Alert className="border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-100">
            <CheckCircle2 className="size-4" />
            <AlertDescription>{flash.success}</AlertDescription>
        </Alert>
    );
}
