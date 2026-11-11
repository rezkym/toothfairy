import { useRef } from 'react';

import { CONTROL_SIZE } from '@/components/form-sheet';
import { sessionLocalTime } from '@/components/sessions/session-options';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { formatWeekdayDayMonth } from '@/lib/format-date';

/**
 * Dialog konfirmasi pindah jadwal oleh petugas (design/05 §6, design/04 §8.1, D-35, teks D-143 butir 6): judul "Pindahkan
 * {nama} ke {Sel 10 Nov 08.00}?", satu kalimat akibat (jadwal lama langsung dibatalkan), "Kembali" (outline, fokus awal
 * karena jadwal lama dibatalkan) + "Ubah jadwal" (default). Dialog tidak mengirim apa pun: pemanggil menutupnya lalu
 * mengirim POST, dan galat 422 tampil di panel halaman (bukan di dalam dialog).
 */
export function RescheduleConfirmDialog({
    open,
    onOpenChange,
    onConfirm,
    onCloseAutoFocus,
    patientName,
    referenceNumber,
    session,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onConfirm: () => void;
    onCloseAutoFocus?: (event: Event) => void;
    patientName: string;
    referenceNumber: string;
    session: { starts_at: string; branch_timezone: string };
}) {
    const backRef = useRef<HTMLButtonElement>(null);
    const zone = session.branch_timezone;
    const target = `${formatWeekdayDayMonth(session.starts_at, zone)} ${sessionLocalTime(session.starts_at, zone).replace(':', '.')}`;

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                data-test="reschedule-confirm-dialog"
                onOpenAutoFocus={(event) => {
                    event.preventDefault();
                    backRef.current?.focus();
                }}
                onCloseAutoFocus={onCloseAutoFocus}
            >
                <DialogHeader>
                    <DialogTitle className="break-words">
                        {`Pindahkan ${patientName} ke ${target}?`}
                    </DialogTitle>
                    <DialogDescription>
                        {`Jadwal lama ${referenceNumber} langsung dibatalkan dan pasien mendapat nomor antrean baru.`}
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button
                        ref={backRef}
                        type="button"
                        variant="outline"
                        data-test="reschedule-confirm-back"
                        className={CONTROL_SIZE}
                        onClick={() => onOpenChange(false)}
                    >
                        Kembali
                    </Button>
                    <Button
                        type="button"
                        data-test="reschedule-confirm-submit"
                        className={CONTROL_SIZE}
                        onClick={onConfirm}
                    >
                        Ubah jadwal
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
