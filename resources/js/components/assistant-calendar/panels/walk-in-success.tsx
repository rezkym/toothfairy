import { CircleCheck } from 'lucide-react';
import { useEffect, useRef } from 'react';

import { PANEL_TEXT } from '@/components/assistant-calendar/panels/panel-text';
import { appointmentStatusTone } from '@/components/sessions/session-options';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import type { CalendarWalkInBooking } from '@/types/assistant-calendar';

/**
 * Ringkasan sukses walk-in di dalam panel (domains/08-assistant-calendar/ui-panels.md §3.13, isi mengikuti sheet petugas domains/04-booking/ui.md §3.4; jawaban orchestrator
 * P-Q2): "Pasien terdaftar", nama + No. RM, badge status server, "Nomor antrean N", pesan akun sementara bila ada;
 * "Daftarkan pasien lain" (form kosong, sesi sama) dan "Selesai" (menutup panel). Fokus pindah ke judul sukses.
 */
export function WalkInSuccess({
    booking,
    onRegisterAnother,
    onDone,
}: {
    booking: CalendarWalkInBooking;
    onRegisterAnother: () => void;
    onDone: () => void;
}) {
    const { appointment } = booking;
    const headingRef = useRef<HTMLHeadingElement>(null);

    useEffect(() => {
        headingRef.current?.focus();
    }, []);

    return (
        <>
            <div
                data-test="walk-in-success"
                className="flex-1 space-y-4 overflow-y-auto p-4 md:p-6"
            >
                <h3
                    ref={headingRef}
                    tabIndex={-1}
                    className="flex items-center gap-2 text-lg font-semibold outline-none"
                >
                    <CircleCheck
                        aria-hidden
                        className="size-5 text-success-solid"
                    />
                    {PANEL_TEXT.walkIn.success}
                </h3>
                <div className="space-y-1">
                    <p className="font-semibold break-words">
                        {appointment.patient_name}
                    </p>
                    <p className="text-sm text-muted-foreground tabular-nums">
                        {appointment.medical_record_number}
                    </p>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <Badge tone={appointmentStatusTone(appointment.status)}>
                        {appointment.status_label}
                    </Badge>
                    <span className="font-semibold tabular-nums">
                        {PANEL_TEXT.walkIn.queueNumber(
                            appointment.queue_number,
                        )}
                    </span>
                </div>
                {booking.temporary_account_message !== null && (
                    <Alert variant="info">
                        <AlertDescription>
                            {booking.temporary_account_message}
                        </AlertDescription>
                    </Alert>
                )}
            </div>
            <footer className="flex flex-col-reverse gap-2 border-t border-border px-4 py-3 md:flex-row md:justify-end md:px-6 md:py-4">
                <Button
                    type="button"
                    variant="outline"
                    onClick={onRegisterAnother}
                >
                    {PANEL_TEXT.walkIn.registerAnother}
                </Button>
                <Button type="button" onClick={onDone}>
                    {PANEL_TEXT.walkIn.done}
                </Button>
            </footer>
        </>
    );
}
