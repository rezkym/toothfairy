import { Link } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { RefObject } from 'react';

import type { StaffAppointmentDetail } from '@/components/appointments/staff-appointment-detail';
import { MarkNoShowDialog } from '@/components/queue/mark-no-show-dialog';
import { StaffCancelAppointmentDialog } from '@/components/appointments/staff-cancel-appointment-dialog';
import type { StaffCancelTarget } from '@/components/appointments/staff-cancel-appointment-dialog';
import { Button } from '@/components/ui/button';
import { create as createWalkIn } from '@/routes/staff/walk-in';

/** Pemicu di halaman biasa = outline bertuliskan merah, bukan isi merah (domains/04-booking/ui.md §2.4). */
const DANGER_OUTLINE = 'text-danger-foreground hover:text-danger-foreground';

/**
 * Blok aksi `staff/appointments/show` (domains/04-booking/ui.md §2.4, D-141, D-142 butir 1): "Batalkan pendaftaran" bila `can_cancel`
 * (status boleh dibatalkan petugas, tanpa batas waktu), dengan dialog alasan wajib. Blok biasa (tidak menempel: layout
 * petugas tidak punya bottom nav); tombol penuh lebar <768px. Dialog tetap terpasang selama terbuka walau props baru
 * mematikan `can_cancel`. Fokus saat dialog ditutup: kembali ke pemicu (design/04-components/05-overlays-feedback.md §1); bila pemicu sudah hilang
 * (pendaftaran berubah status) ke `contentRef`, agar fokus tidak jatuh ke body. "Ubah jadwal" (MT-T4.7-02, D-143 butir 1) =
 * outline sekunder sebelum tombol batal, "Buka pemeriksaan" (OQ-25) = satu-satunya tombol utama, paling depan bila `visit_url` ada, tautan ke walk-in mode ubah jadwal bila `can_reschedule` (hak dari server, termasuk Menunggu pada sesi yang sudah lewat, D-697). "Tandai Tidak Hadir" (D-699) hanya bagi pasien tersisa setelah sesi lewat (`can_mark_no_show`), outline merah, dialog yang sama dengan layar Antrean dengan kalimat akibat dari server.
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

    // Hak mengikuti server (`can_reschedule`, `can_mark_no_show`), tanpa menghitung status di klien (D-697, D-699).
    const [noShowOpen, setNoShowOpen] = useState(false);
    const noShowTriggerRef = useRef<HTMLButtonElement>(null);
    const canMarkNoShow = appointment.can_mark_no_show === true;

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
                appointment.can_reschedule ||
                canMarkNoShow ||
                appointment.visit_url) && (
                <div
                    data-test="appointment-actions"
                    className="flex flex-col gap-2 md:flex-row"
                >
                    {appointment.visit_url && (
                        <Button asChild className="w-full md:w-auto">
                            <Link
                                href={appointment.visit_url}
                                data-test="open-visit-link"
                            >
                                Buka pemeriksaan
                            </Link>
                        </Button>
                    )}
                    {appointment.can_reschedule && (
                        <Button
                            asChild
                            variant="outline"
                            className="w-full md:w-auto"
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
                    {canMarkNoShow && (
                        <Button
                            ref={noShowTriggerRef}
                            type="button"
                            variant="outline"
                            data-test="mark-no-show-button"
                            className={`w-full md:w-auto ${DANGER_OUTLINE}`}
                            onClick={() => setNoShowOpen(true)}
                        >
                            Tandai Tidak Hadir
                        </Button>
                    )}
                    {appointment.can_cancel && (
                        <Button
                            ref={triggerRef}
                            type="button"
                            variant="outline"
                            data-test="cancel-appointment-button"
                            className={`w-full md:w-auto ${DANGER_OUTLINE}`}
                            onClick={openDialog}
                        >
                            Batalkan pendaftaran
                        </Button>
                    )}
                </div>
            )}

            <MarkNoShowDialog
                target={{
                    id: appointment.id,
                    patientName: appointment.patient_name,
                    notice: appointment.no_show_notice,
                }}
                open={noShowOpen}
                onOpenChange={setNoShowOpen}
                onCloseAutoFocus={(event) => {
                    event.preventDefault();
                    (noShowTriggerRef.current ?? contentRef.current)?.focus();
                }}
            />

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
