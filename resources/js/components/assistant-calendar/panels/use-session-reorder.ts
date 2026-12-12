import { router } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';

import type { Errors } from '@/components/form-sheet';
import { reorder } from '@/routes/staff/queue';

/**
 * Mode "Atur urutan" panel daftar sesi (domains/08-assistant-calendar/ui-panels.md §3.9, D-317 (iv)): salinan urutan saat dibuka, alasan wajib, polling
 * dijeda lewat `onSavingChange` selama mode aktif, dan `POST staff/queue/{session}/reorder` seluruh id `can_reorder`.
 */
export function useSessionReorder({
    sessionId,
    onChanged,
    onSavingChange,
}: {
    sessionId: number;
    onChanged: () => void;
    onSavingChange: (saving: boolean) => void;
}) {
    const [order, setOrder] = useState<number[] | null>(null);
    const [reason, setReason] = useState('');
    const [announcement, setAnnouncement] = useState('');
    const [errors, setErrors] = useState<Errors>({});
    const [processing, setProcessing] = useState(false);

    function setMode(next: number[] | null): void {
        setOrder(next);
        setReason('');
        setErrors({});
        setAnnouncement('');
        onSavingChange(next !== null);
    }

    function save(event: FormEvent): void {
        event.preventDefault();

        if (order === null) {
            return;
        }

        router.post(
            reorder.url(sessionId),
            { ordered_appointment_ids: order, reason },
            {
                preserveScroll: true,
                onStart: () => {
                    setProcessing(true);
                    setErrors({});
                },
                // Toast sukses dari flash server (queue.reordered).
                onSuccess: () => {
                    setMode(null);
                    onChanged();
                },
                onError: (received: Record<string, string>) =>
                    setErrors(received),
                onFinish: () => setProcessing(false),
            },
        );
    }

    return {
        order,
        setOrder,
        reason,
        setReason,
        announcement,
        setAnnouncement,
        errors,
        processing,
        setMode,
        save,
    };
}
