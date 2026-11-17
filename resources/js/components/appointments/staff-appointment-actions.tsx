import { Link } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { RefObject } from 'react';

import type { StaffAppointmentDetail } from '@/components/appointments/staff-appointment-detail';
import { StaffCancelAppointmentDialog } from '@/components/appointments/staff-cancel-appointment-dialog';
import type { StaffCancelTarget } from '@/components/appointments/staff-cancel-appointment-dialog';
import { CONTROL_SIZE } from '@/components/form-sheet';
import { Button } from '@/components/ui/button';
import { create as createWalkIn } from '@/routes/staff/walk-in';

/** Pemicu di halaman biasa = outline bertuliskan merah, bukan isi merah (design/04 §1). */
const DANGER_OUTLINE = 'text-danger-foreground hover:text-danger-foreground';

/**
 * Blok aksi `staff/appointments/show` (design/06 §4, D-141, D-142 butir 1): "Batalkan pendaftaran" bila `can_cancel`
 * (status boleh dibatalkan petugas, tanpa batas waktu), dengan dialog alasan wajib. Blok biasa (tidak menempel: layout
 * petugas tidak punya bottom nav); tombol penuh lebar <768px. Dialog tetap terpasang selama terbuka walau props baru
 * mematikan `can_cancel`. Fokus saat dialog ditutup: kembali ke pemicu (design/04 §8.1); bila pemicu sudah hilang
 * (pendaftaran berubah status) ke `contentRef`, agar fokus tidak jatuh ke body. "Ubah jadwal" (MT-T4.7-02, D-143 butir 1) =
 * outline sekunder sebelum tombol batal, "Buka pemeriksaan" (OQ-25) = satu-satunya tombol utama, paling depan bila `visit_url` ada, tautan ke walk-in mode ubah jadwal bila `registered`/`late` + `can_reschedule`.
 */
export function StaffAppointmentActions({
    appointment,
    contentRef,
}: {
    appointment: StaffAppointmentDetail;
    contentRef: RefObject<HTMLElement | null>;
}) {
    const [open, setOpen] = useState(false);
    // Salinan saat dialog dibuka: isi dialog tidak berubah oleh props baru selama terbuka.
    const [target, setTarget] = useState<StaffCancelTarget | null>(null);
    const triggerRef = useRef<HTMLButtonElement>(null);

    const reschedulable =
        appointment.can_reschedule &&
        (appointment.status === 'registered' || appointment.status === 'late');

    function openDialog() {
        setTarget({
            id: appointment.id,
            patientName: appointment.patient_name,
        });
        setOpen(true);
    }

    return (
        <>
            {(appointment.can_cancel ||
                reschedulable ||
                appointment.visit_url) && (
                <div
                    data-test="appointment-actions"
                    className="flex flex-col gap-2 md:flex-row"
                >
                    {appointment.visit_url && (
                        <Button
                            asChild
                            className={`${CONTROL_SIZE} w-full md:w-auto`}
                        >
                            <Link
                                href={appointment.visit_url}
                                data-test="open-visit-link"
                            >
                                Buka pemeriksaan
                            </Link>
                        </Button>
                    )}
                    {reschedulable && (
                        <Button
                            asChild
                            variant="outline"
                            className={`${CONTROL_SIZE} w-full md:w-auto`}
                        >
                            <Link
                                href={createWalkIn({
                                    query: {
                                        reschedule_appointment_id:
                                            appointment.id,
                                    },
                                })}
                                data-test="reschedule-appointment-link"
                            >
                                Ubah jadwal
                            </Link>
                        </Button>
                    )}
                    {appointment.can_cancel && (
                        <Button
                            ref={triggerRef}
                            type="button"
                            variant="outline"
                            data-test="cancel-appointment-button"
                            className={`${CONTROL_SIZE} w-full md:w-auto ${DANGER_OUTLINE}`}
                            onClick={openDialog}
                        >
                            Batalkan pendaftaran
                        </Button>
                    )}
                </div>
            )}

            <StaffCancelAppointmentDialog
                target={target}
                open={open}
                onOpenChange={setOpen}
                onCloseAutoFocus={(event) => {
                    event.preventDefault();
                    (triggerRef.current ?? contentRef.current)?.focus();
                }}
            />
        </>
    );
}
