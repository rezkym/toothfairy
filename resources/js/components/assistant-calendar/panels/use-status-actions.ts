import { router } from '@inertiajs/react';
import { useState } from 'react';

import type { StatusActionKind } from '@/components/assistant-calendar/panels/appointment-status-menu';
import {
    panelVisitOptions,
    STATUS_ACTION_ACCESS_LOST,
} from '@/components/assistant-calendar/panels/panel-visit';
import type { ConfirmKind } from '@/components/assistant-calendar/panels/status-confirm-dialog';
import type { WhatsappFields } from '@/components/whatsapp/whatsapp-send-choice';
import {
    call,
    cancel,
    checkIn,
    complete,
    noShow,
    restore,
} from '@/routes/staff/appointments';

type ActionKind = StatusActionKind | 'complete';

const ROUTE_BY_ACTION: Record<ActionKind, { url: (id: number) => string }> = {
    check_in: checkIn,
    call,
    complete,
    mark_no_show: noShow,
    restore,
    cancel,
};

/** Aksi yang wajib lewat dialog konfirmasi (design/04-components/05-overlays-feedback.md §1, domains/08-assistant-calendar/ui-panels.md §3.10). */
const CONFIRMED: ActionKind[] = ['cancel', 'mark_no_show'];

/** Kunci galat 422 dari `restore` saat sesi sudah penuh (D-640); membuka konfirmasi `restore_full`. */
const FULL_SESSION_FIELD = 'confirm_full_session';

/**
 * Aksi status panel detail lewat route lama (domains/08-assistant-calendar/backend.md §1): `router.post` Inertia (redirect + flash toast, bukan JSON). Sukses
 * = dialog ditutup, detail dimuat ulang, kalender `onChanged`; 422 = galat di dialog atau alert panel; 403/404 = tutup
 * tumpukan + toast. `restore` tanpa `after_appointment_id` (kosong = paling akhir).
 */
export function useStatusActions({
    appointmentId,
    onDone,
    onAccessLost,
}: {
    appointmentId: number;
    onDone: () => void;
    onAccessLost: (message: string) => void;
}) {
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [confirmKind, setConfirmKind] = useState<ConfirmKind | null>(null);
    // D-640: pesan server "sesi sudah penuh"; tetap ada selama konfirmasi `restore_full` diproses.
    const [fullSessionMessage, setFullSessionMessage] = useState('');

    function run(kind: ActionKind, body: WhatsappFields = {}): void {
        router.post(ROUTE_BY_ACTION[kind].url(appointmentId), body, {
            ...panelVisitOptions(onAccessLost, STATUS_ACTION_ACCESS_LOST),
            onStart: () => {
                setProcessing(true);
                setErrors({});
            },
            onSuccess: () => {
                setConfirmKind(null);
                onDone();
            },
            onError: (received: Record<string, string>) => {
                if (kind === 'restore' && received[FULL_SESSION_FIELD]) {
                    setFullSessionMessage(received[FULL_SESSION_FIELD]);
                    setConfirmKind('restore_full');

                    return;
                }

                setErrors(received);
            },
            onFinish: () => setProcessing(false),
        });
    }

    return {
        processing,
        errors,
        confirmKind,
        fullSessionMessage,
        select: (kind: ActionKind) => {
            setErrors({});

            if (CONFIRMED.includes(kind)) {
                setConfirmKind(kind as ConfirmKind);

                return;
            }

            run(kind);
        },
        confirm: (body: WhatsappFields) => {
            if (confirmKind === 'restore_full') {
                run('restore', { [FULL_SESSION_FIELD]: true });
            } else if (confirmKind !== null) {
                run(confirmKind, body);
            }
        },
        dismissConfirm: () => {
            setConfirmKind(null);
            setErrors({});
        },
    };
}
