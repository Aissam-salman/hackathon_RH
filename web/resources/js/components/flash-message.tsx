import { TimedAlert } from '@/components/timed-alert';
import type { SharedData } from '@/types';
import { usePage } from '@inertiajs/react';

export function FlashMessage() {
    const page = usePage<SharedData & { flash: { success: string | null } }>();
    const message = page.props.flash?.success;

    if (!message) return null;

    // Keyed on the visit so the same message shows again after a new action.
    return (
        <TimedAlert tone="success" resetKey={`${page.url}|${message}|${page.version}`}>
            {message}
        </TimedAlert>
    );
}
