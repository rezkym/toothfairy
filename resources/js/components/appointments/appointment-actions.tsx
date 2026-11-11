import { Link } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { RefObject } from 'react';

import type { PatientAppointmentDetail } from '@/components/appointments/appointment-detail';
import { CancelAppointmentDialog } from '@/components/appointments/cancel-appointment-dialog';
import type { CancelTarget } from '@/components/appointments/cancel-appointment-dialog';
import { CONTROL_SIZE } from '@/components/form-sheet';
import { Button } from '@/components/ui/button';
import { create as createBooking } from '@/routes/patient/booking';

/** Pemicu di halaman biasa = outline bertuliskan merah, bukan isi merah (design/04 §1). */
const DANGER_OUTLINE = 'text-danger-foreground hover:text-danger-foreground';

/**
 * Blok aksi `patient/appointments/show` (design/06 §3, D-138, D-140): "Batalkan pendaftaran" (`registered`) atau "Tarik
 * pendaftaran" (`pending_approval`) bila `can_cancel`, dengan dialog konfirmasi; lewat cutoff tombol diganti teks
 * (menit dari `bookingRules`, bukan angka tertulis). Ponsel: bar menempel di atas bottom nav; ≥768px: baris biasa.
 * Dialog tetap terpasang selama terbuka walau props baru (mis. galat 422) mematikan `can_cancel`. Fokus saat dialog
 * ditutup: kembali ke pemicu (design/04 §8.1); bila pemicu sudah hilang (pendaftaran berubah status) ke
 * `contentRef`, agar fokus tidak jatuh ke body. "Ubah jadwal" (MT-T4.7-02, D-143 butir 1) = tombol utama sebelum tombol batal,
 * tautan ke booking mode ubah jadwal bila `registered` + `can_reschedule` (false saat ada permintaan menunggu, D-138);
 * ponsel bertumpuk penuh lebar, ≥768px satu baris.
 */
export function AppointmentActions({
    appointment,
    cutoffMinutes,
    contentRef,
}: {
    appointment: PatientAppointmentDetail;
    cutoffMinutes: number;
    contentRef: RefObject<HTMLElement | null>;
}) {
    const [open, setOpen] = useState(false);
    // Salinan saat dialog dibuka: isi dialog tidak berubah oleh props baru selama terbuka.
    const [target, setTarget] = useState<CancelTarget | null>(null);
    const triggerRef = useRef<HTMLButtonElement>(null);

    const status = appointment.status;
    const cancellable =
        appointment.can_cancel &&
        (status === 'pending_approval' || status === 'registered');
    const reschedulable = appointment.can_reschedule && status === 'registered';
    const label =
        status === 'pending_approval'
            ? 'Tarik pendaftaran'
            : 'Batalkan pendaftaran';

    function openDialog() {
        if (status !== 'pending_approval' && status !== 'registered') {
            return;
        }

        setTarget({
            id: appointment.id,
            patientName: appointment.patient_name,
            status,
        });
        setOpen(true);
    }

    return (
        <>
            {(cancellable || reschedulable) && (
                <div
                    data-test="appointment-actions"
                    className="sticky bottom-[calc(--spacing(14)+env(safe-area-inset-bottom))] z-10 -mx-4 flex flex-col gap-2 border-t border-border bg-card px-4 py-3 md:static md:mx-0 md:flex-row md:border-t-0 md:p-0"
                >
                    {reschedulable && (
                        <Button
                            asChild
                            className={`${CONTROL_SIZE} w-full md:w-auto`}
                        >
                            <Link
                                href={createBooking({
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
                    {cancellable && (
                        <Button
                            ref={triggerRef}
                            type="button"
                            variant="outline"
                            data-test="cancel-appointment-button"
                            className={`${CONTROL_SIZE} w-full md:w-auto ${DANGER_OUTLINE}`}
                            onClick={openDialog}
                        >
                            {label}
                        </Button>
                    )}
                </div>
            )}
            {!cancellable && appointment.cancellation_cutoff_passed && (
                <div data-test="appointment-actions">
                    <p
                        data-test="appointment-cutoff-notice"
                        className="text-sm text-muted-foreground"
                    >
                        {`Batas pembatalan sudah lewat (${cutoffMinutes} menit sebelum sesi). Hubungi petugas.`}
                    </p>
                </div>
            )}

            <CancelAppointmentDialog
                target={target}
                open={open}
                onOpenChange={setOpen}
                onCancelled={() => {}}
                onCloseAutoFocus={(event) => {
                    event.preventDefault();
                    (triggerRef.current ?? contentRef.current)?.focus();
                }}
            />
        </>
    );
}
