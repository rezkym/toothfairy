import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { CONTROL_SIZE } from '@/components/form-sheet';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { update } from '@/routes/admin/doctors/branches/status';

/** Praktik dokter di satu cabang milik Admin (D-242 butir 3b). */
export type DoctorPracticeTarget = {
    doctorId: number;
    doctorName: string;
    branchId: number;
    branchName: string;
    /** Status praktik sekarang (`doctor_branches.is_active`). */
    active: boolean;
};

function PracticeDialogBody({
    target,
    onOpenChange,
    cancelRef,
}: {
    target: DoctorPracticeTarget;
    onOpenChange: (open: boolean) => void;
    cancelRef: React.RefObject<HTMLButtonElement | null>;
}) {
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const deactivating = target.active;

    function confirm() {
        router.patch(
            update.url({ doctor: target.doctorId, branch: target.branchId }),
            { is_active: !deactivating },
            {
                preserveScroll: true,
                onStart: () => {
                    setProcessing(true);
                    setError(null);
                },
                // Toast sukses datang dari flash server (`page.flash.toast`).
                onSuccess: () => onOpenChange(false),
                // 422 key `is_active` (aturan D-222 butir 1): alert di dalam dialog, tanpa toast (design/04 §9.4).
                onError: (errors) => setError(Object.values(errors)[0] ?? null),
                onFinish: () => setProcessing(false),
            },
        );
    }

    return (
        <>
            <DialogHeader>
                <DialogTitle>
                    {deactivating
                        ? `Nonaktifkan praktik ${target.doctorName} di ${target.branchName}?`
                        : `Aktifkan kembali praktik ${target.doctorName} di ${target.branchName}?`}
                </DialogTitle>
                <DialogDescription>
                    {deactivating
                        ? 'Dokter ini tidak lagi tampil di jadwal pasien cabang ini dan tidak dibuatkan sesi baru di sana. Anda tidak dapat mengoperasikan praktik ini sampai diaktifkan lagi.'
                        : 'Dokter ini tampil lagi di jadwal pasien cabang ini dan sesi baru diterbitkan sesuai jadwalnya.'}
                </DialogDescription>
            </DialogHeader>

            {error !== null && (
                <Alert variant="danger" data-test="doctor-practice-error">
                    <AlertDescription>{error}</AlertDescription>
                </Alert>
            )}

            <DialogFooter>
                <Button
                    ref={cancelRef}
                    type="button"
                    variant="outline"
                    data-test="cancel-doctor-practice-button"
                    className={CONTROL_SIZE}
                    onClick={() => onOpenChange(false)}
                >
                    Kembali
                </Button>
                <Button
                    type="button"
                    variant={deactivating ? 'destructive' : 'default'}
                    disabled={processing}
                    data-test="confirm-doctor-practice-button"
                    className={CONTROL_SIZE}
                    onClick={confirm}
                >
                    {processing && <Spinner />}
                    {deactivating ? 'Nonaktifkan praktik' : 'Aktifkan kembali'}
                </Button>
            </DialogFooter>
        </>
    );
}

/**
 * Dialog aktif/nonaktif praktik dokter di satu cabang (design/04 §8.1; pola `DoctorStatusDialog`, D-231): judul menyebut
 * dokter dan cabang, satu kalimat akibat (termasuk bahwa Admin tidak dapat mengoperasikan praktik nonaktif, P9), "Kembali"
 * (outline, fokus awal) dan aksi di kanan (destructive hanya untuk nonaktifkan).
 */
export function DoctorPracticeDialog({
    target,
    open,
    onOpenChange,
    onCloseAutoFocus,
}: {
    target: DoctorPracticeTarget | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus: (event: Event) => void;
}) {
    const cancelRef = useRef<HTMLButtonElement>(null);

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                onOpenAutoFocus={(event) => {
                    // Fokus awal di "Kembali", bukan di tombol aksi (design/04 §8.1).
                    event.preventDefault();
                    cancelRef.current?.focus();
                }}
                onCloseAutoFocus={onCloseAutoFocus}
            >
                {target !== null && (
                    <PracticeDialogBody
                        key={`${target.doctorId}-${target.branchId}`}
                        target={target}
                        onOpenChange={onOpenChange}
                        cancelRef={cancelRef}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}
