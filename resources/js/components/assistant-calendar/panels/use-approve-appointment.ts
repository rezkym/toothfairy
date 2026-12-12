import { router } from '@inertiajs/react';
import { useState } from 'react';
import { toast } from 'sonner';

import {
    panelVisitOptions,
    STATUS_ACTION_ACCESS_LOST,
} from '@/components/assistant-calendar/panels/panel-visit';
import { approve as approveRoute } from '@/routes/staff/appointments';

/**
 * Setujui pendaftaran menunggu dari kalender (domains/08-assistant-calendar/ui-calendar-grid.md §3.5, domains/08-assistant-calendar/ui-panels.md §3.9, §3.10; R2-REVIEW R5): satu perilaku untuk kotak
 * kalender, panel detail, dan panel daftar sesi. `POST approve` tanpa body lewat `router` (flash toast sukses dari
 * server); 422 (sesi ditutup/berakhir) = toast error pesan server yang tetap tampil + `onDone` (muat ulang); 403/404 =
 * `onAccessLost` bila ada (panel menutup tumpukan), selain itu toast akses hilang + `onDone`; galat jaringan = toast
 * error (`panelVisitOptions`).
 */
export function useApproveAppointment({
    onDone,
    onAccessLost,
}: {
    onDone: () => void;
    onAccessLost?: (message: string) => void;
}) {
    const [approvingId, setApprovingId] = useState<number | null>(null);

    function accessLost(message: string): void {
        if (onAccessLost !== undefined) {
            onAccessLost(message);

            return;
        }

        toast.error(message, { duration: Infinity });
        onDone();
    }

    function approve(id: number): void {
        router.post(
            approveRoute.url(id),
            {},
            {
                ...panelVisitOptions(accessLost, STATUS_ACTION_ACCESS_LOST),
                onStart: () => setApprovingId(id),
                onSuccess: onDone,
                onError: (received: Record<string, string>) => {
                    const message = Object.values(received)[0];

                    if (message !== undefined) {
                        toast.error(message, { duration: Infinity });
                    }

                    onDone();
                },
                onFinish: () => setApprovingId(null),
            },
        );
    }

    return { approvingId, approve };
}
