import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import type {
    MoveAppointmentDialogProps,
    MoveIntent,
} from '@/types/assistant-calendar';

/** Ringkasan niat untuk atribut uji: `reorder:<id,...>` atau `reschedule:<sesi>`. */
function intentCode(intent: MoveIntent | null): string {
    if (intent === null) {
        return '';
    }

    return intent.kind === 'reorder'
        ? `reorder:${intent.ordered_appointment_ids.join(',')}`
        : `reschedule:${intent.target_session_id}`;
}

/**
 * **STUB SEMENTARA F1 (K2)** — pengganti `MoveAppointmentDialog` milik P2 (`panels/move-appointment-dialog.tsx`,
 * `design/04` §14.13) agar halaman bisa dirangkai dan dites sebelum integrasi. Memenuhi `MoveAppointmentDialogProps` apa
 * adanya; hanya menampilkan arti (urut ulang/pindah sesi) dan tombol "Kembali" tanpa request. **Dihapus saat integrasi**:
 * halaman mengimpor komponen P2 dengan props yang sama. Teks di sini sementara (teks resmi di `panels/panel-text.ts`).
 */
export function MoveAppointmentDialog({
    open,
    appointment,
    session,
    source,
    initialIntent,
    targetSessions,
    otherDateHref,
    onClose,
}: MoveAppointmentDialogProps) {
    return (
        <Dialog open={open} onOpenChange={(next) => !next && onClose()}>
            <DialogContent
                data-test="move-dialog"
                data-source={source}
                data-intent={intentCode(initialIntent)}
                data-session={session.id}
                data-targets={targetSessions
                    .map((target) => target.id)
                    .join(',')}
                data-other-date={otherDateHref ?? ''}
            >
                <DialogHeader>
                    <DialogTitle>
                        Pindahkan {appointment.patient_name}
                    </DialogTitle>
                    <DialogDescription>
                        {initialIntent?.kind === 'reschedule'
                            ? 'Pindah ke sesi lain (akhir antrean).'
                            : 'Ubah urutan di sesi ini.'}
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button type="button" variant="outline" onClick={onClose}>
                        Kembali
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
