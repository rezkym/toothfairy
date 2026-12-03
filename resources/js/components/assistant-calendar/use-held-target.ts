import { useState } from 'react';
import type { HeldTarget } from '@/components/assistant-calendar/calendar-grid-targets';
import type { MoveDropRequest } from '@/components/assistant-calendar/use-calendar-drag';

/**
 * Pita tujuan sesi kosong yang ditahan setelah dilepas (D-329): selama dialog Pindahkan pendaftaran itu terbuka, dan setelah
 * pindah sesi sukses sampai kalender baru tiba dan kotak pengganti difokus, agar pita tidak berkedip.
 */
export function useHeldTarget(
    movingAppointmentId: number | null,
    pendingFocusId: number | null,
) {
    const [held, setHeld] = useState<HeldTarget | null>(null);
    const [previousMoving, setPreviousMoving] = useState(movingAppointmentId);

    // Dialog Pindahkan ditutup. Batal: pita tujuan samar dilepas seketika. Sukses: halaman menyetel `pendingFocusId` (kotak
    // pengganti menunggu reload) pada render yang sama, jadi pita ditahan sampai kalender baru tiba (D-329, tanpa kedip).
    if (previousMoving !== movingAppointmentId) {
        setPreviousMoving(movingAppointmentId);

        if (movingAppointmentId === null) {
            setHeld(
                held !== null && pendingFocusId !== null
                    ? { ...held, settled: true }
                    : null,
            );
        }
    }

    // Kalender baru sudah tiba dan kotak pengganti difokus (`pendingFocusId` kembali null): penahanan selesai.
    if (held?.settled === true && pendingFocusId === null) {
        setHeld(null);
    }

    /** Kotak dilepas di tujuan sah: pindah sesi menahan pita tujuan; urut ulang tidak. */
    function holdTarget(request: MoveDropRequest): void {
        setHeld(
            request.intent.kind === 'reschedule'
                ? {
                      appointmentId: request.appointment.id,
                      sessionId: request.intent.target_session_id,
                      settled: false,
                  }
                : null,
        );
    }

    return { held, holdTarget };
}
