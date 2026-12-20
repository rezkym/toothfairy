import { router } from '@inertiajs/react';
import { useState } from 'react';
import { toast } from 'sonner';

import { PANEL_TEXT } from '@/components/assistant-calendar/panels/panel-text';
import { panelVisitOptions } from '@/components/assistant-calendar/panels/panel-visit';
import type { Errors } from '@/components/form-sheet';
import type { WhatsappFields } from '@/components/whatsapp/whatsapp-send-choice';
import {
    firstErrors,
    postJson,
    sessionExpired,
    SUCCESS_TOAST_MS,
    xsrfToken,
} from '@/lib/json-post';
import { reschedule } from '@/routes/staff/appointments';
import { reorder } from '@/routes/staff/queue';
import type {
    CalendarRescheduleError,
    CalendarRescheduleStored,
    CalendarWalkInAlternative,
    CalendarWalkInBooking,
} from '@/types/assistant-calendar';

const HTTP_CREATED = 201;
const HTTP_FORBIDDEN = 403;
const HTTP_NOT_FOUND = 404;
const HTTP_SESSION_EXPIRED = 419;
const HTTP_UNPROCESSABLE = 422;

export const REASON_FIELD = 'reason';

/** Galat di luar kolom alasan: Alert danger di dialog; `reload` = daftar antrean berubah ("Muat ulang"). */
export type MoveProblem = {
    message: string;
    alternatives: CalendarWalkInAlternative[] | null;
    reload: boolean;
};

const ACCESS_LOST = {
    notFound: PANEL_TEXT.move.accessLost,
    forbidden: PANEL_TEXT.move.accessLost,
};

/**
 * Kirim dialog Pindahkan (domains/08-assistant-calendar/backend.md §1): urut ulang lewat `router.post` reorder (redirect +
 * flash toast server); pindah sesi lewat `postJson` reschedule (201 `{booking}` / 422 + `alternativeSessions`). 403/404
 * = `onAccessLost` (dialog ditutup + toast error, domains/08-assistant-calendar/ui-calendar-grid.md §3.7); 419 = muat ulang halaman; galat lain = toast error.
 */
export function useMoveSubmit({
    patientName,
    onAccessLost,
    onReordered,
    onRescheduled,
}: {
    patientName: string;
    /** Dialog ditutup (403/404, atau sesudah 201 yang tidak terbaca). */
    onAccessLost: () => void;
    onReordered: () => void;
    onRescheduled: (booking: CalendarWalkInBooking) => void;
}) {
    const [errors, setErrors] = useState<Errors>({});
    const [problem, setProblem] = useState<MoveProblem | null>(null);
    const [processing, setProcessing] = useState(false);

    function reset(): void {
        setErrors({});
        setProblem(null);
    }

    function accessLost(): void {
        toast.error(PANEL_TEXT.move.accessLost, { duration: Infinity });
        onAccessLost();
    }

    function submitReorder(
        sessionId: number,
        orderedIds: number[],
        reason: string,
    ): void {
        router.post(
            reorder.url(sessionId),
            { ordered_appointment_ids: orderedIds, reason },
            {
                ...panelVisitOptions(() => accessLost(), ACCESS_LOST),
                onStart: () => {
                    setProcessing(true);
                    reset();
                },
                onSuccess: onReordered,
                onError: (received: Record<string, string>) => {
                    setErrors({ [REASON_FIELD]: received[REASON_FIELD] });
                    const other = Object.entries(received).find(
                        ([key]) => key !== REASON_FIELD,
                    );

                    if (other !== undefined) {
                        setProblem({
                            message: other[1],
                            alternatives: null,
                            reload: other[0].startsWith(
                                'ordered_appointment_ids',
                            ),
                        });
                    }
                },
                onFinish: () => setProcessing(false),
            },
        );
    }

    async function submitReschedule(
        appointmentId: number,
        sessionId: number,
        reason: string,
        whatsappFields: WhatsappFields,
    ): Promise<void> {
        const token = xsrfToken();

        if (token === null) {
            sessionExpired();

            return;
        }

        setProcessing(true);
        reset();

        // `try` hanya membungkus permintaan: galat di sini = jaringan (R2-REVIEW R6).
        let response: Response;

        try {
            response = await postJson(
                reschedule.url(appointmentId),
                // D-847, D-856: pilihan Kirim WhatsApp ikut terkirim; galat `whatsapp_*` tampil di Alert dialog (`problem`).
                {
                    appointment_session_id: sessionId,
                    reason,
                    ...whatsappFields,
                },
                token,
            );
        } catch {
            toast.error(PANEL_TEXT.move.failed, { duration: Infinity });
            setProcessing(false);

            return;
        }

        if (response.status === HTTP_CREATED) {
            await finishRescheduled(response);

            return;
        }

        try {
            await handleReschedule(response);
        } catch (error) {
            // Respons server tak terduga (mis. 500 atau 422 yang tidak terbaca): jadwal tidak berubah.
            console.error(error);
            toast.error(PANEL_TEXT.move.failed, { duration: Infinity });
        } finally {
            setProcessing(false);
        }
    }

    /**
     * 201: server SUDAH memindah. Galat klien sesudahnya (respons tak terbaca, bug di pemanggil) tidak boleh tampil
     * sebagai "gagal": dicatat ke konsol, pengguna diberi tahu pemindahan berhasil, dialog ditutup, halaman dimuat ulang.
     */
    async function finishRescheduled(response: Response): Promise<void> {
        try {
            const stored = (await response.json()) as CalendarRescheduleStored;
            onRescheduled(stored.booking);
        } catch (error) {
            console.error(error);
            toast.success(PANEL_TEXT.move.movedReload(patientName), {
                duration: SUCCESS_TOAST_MS,
            });
            onAccessLost();
            router.reload();
        } finally {
            setProcessing(false);
        }
    }

    async function handleReschedule(response: Response): Promise<void> {
        if (
            response.status === HTTP_FORBIDDEN ||
            response.status === HTTP_NOT_FOUND
        ) {
            accessLost();

            return;
        }

        if (response.status === HTTP_SESSION_EXPIRED) {
            sessionExpired();

            return;
        }

        if (response.status !== HTTP_UNPROCESSABLE) {
            throw new Error(`HTTP ${response.status}`);
        }

        const payload = (await response.json()) as CalendarRescheduleError;
        const fieldErrors = firstErrors(
            payload as { errors?: Record<string, string[]> },
        );
        setErrors({ [REASON_FIELD]: fieldErrors[REASON_FIELD] });
        const other = Object.entries(fieldErrors).find(
            ([key]) => key !== REASON_FIELD,
        );

        if (other !== undefined || payload.alternativeSessions !== undefined) {
            setProblem({
                message: other?.[1] ?? payload.message,
                alternatives: payload.alternativeSessions ?? null,
                reload: false,
            });
        }
    }

    return {
        errors,
        problem,
        processing,
        reset,
        submitReorder,
        submitReschedule,
    };
}
