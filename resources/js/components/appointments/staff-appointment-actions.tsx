import { useRef, useState } from 'react';
import type { RefObject } from 'react';

import type { StaffAppointmentDetail } from '@/components/appointments/staff-appointment-detail';
import { StaffCancelAppointmentDialog } from '@/components/appointments/staff-cancel-appointment-dialog';
import type { StaffCancelTarget } from '@/components/appointments/staff-cancel-appointment-dialog';
import { CONTROL_SIZE } from '@/components/form-sheet';
import { Button } from '@/components/ui/button';

/** Pemicu di halaman biasa = outline bertuliskan merah, bukan isi merah (design/04 §1). */
const DANGER_OUTLINE = 'text-danger-foreground hover:text-danger-foreground';

/**
 * Blok aksi `staff/appointments/show` (design/06 §4, D-141, D-142 butir 1): "Batalkan pendaftaran" bila `can_cancel`
 * (status boleh dibatalkan petugas, tanpa batas waktu), dengan dialog alasan wajib. Blok biasa (tidak menempel: layout
 * petugas tidak punya bottom nav); tombol penuh lebar <768px. Dialog tetap terpasang selama terbuka walau props baru
 * mematikan `can_cancel`. Fokus saat dialog ditutup: kembali ke pemicu (design/04 §8.1); bila pemicu sudah hilang
 * (pendaftaran berubah status) ke `contentRef`, agar fokus tidak jatuh ke body. "Ubah jadwal" menyusul di MT-T4.7-02.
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

    function openDialog() {
        setTarget({
            id: appointment.id,
            patientName: appointment.patient_name,
        });
        setOpen(true);
    }

    return (
        <>
            {appointment.can_cancel && (
                <div data-test="appointment-actions" className="flex">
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
