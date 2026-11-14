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
import { update } from '@/routes/admin/doctors/status';

/** Bagian DoctorResource yang dipakai dialog. */
export type DoctorStatusTarget = {
    id: number;
    display_name: string;
    is_active: boolean;
};

/**
 * Isi dialog. State proses dan galat hidup di sini; Radix membuang isi saat dialog tertutup, jadi membuka dialog
 * lagi selalu mulai tanpa galat lama (pola `UserStatusDialog`, D-214).
 */
function StatusDialogBody({
    target,
    onOpenChange,
    cancelRef,
}: {
    target: DoctorStatusTarget;
    onOpenChange: (open: boolean) => void;
    cancelRef: React.RefObject<HTMLButtonElement | null>;
}) {
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const deactivating = target.is_active;

    function confirm() {
        router.patch(
            update.url(target.id),
            { is_active: !deactivating },
            {
                preserveScroll: true,
                onStart: () => {
                    setProcessing(true);
                    setError(null);
                },
                // Toast sukses datang dari flash server (`page.flash.toast`, D-229).
                onSuccess: () => onOpenChange(false),
                // 422 key `is_active` (aturan bisnis D-229): alert di dalam dialog, tanpa toast (design/04 §9.4).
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
                        ? `Nonaktifkan dokter ${target.display_name}?`
                        : `Aktifkan kembali dokter ${target.display_name}?`}
                </DialogTitle>
                <DialogDescription>
                    {deactivating
                        ? 'Dokter ini tidak lagi tampil di jadwal pasien dan tidak dibuatkan sesi baru. Akun dan jadwalnya tetap tersimpan.'
                        : 'Dokter ini tampil lagi di jadwal pasien dan sesi baru diterbitkan sesuai jadwalnya.'}
                </DialogDescription>
            </DialogHeader>

            {error !== null && (
                <Alert variant="danger" data-test="doctor-status-error">
                    <AlertDescription>{error}</AlertDescription>
                </Alert>
            )}

            <DialogFooter>
                <Button
                    ref={cancelRef}
                    type="button"
                    variant="outline"
                    data-test="cancel-doctor-status-button"
                    className={CONTROL_SIZE}
                    onClick={() => onOpenChange(false)}
                >
                    Kembali
                </Button>
                <Button
                    type="button"
                    variant={deactivating ? 'destructive' : 'default'}
                    disabled={processing}
                    data-test="confirm-doctor-status-button"
                    className={CONTROL_SIZE}
                    onClick={confirm}
                >
                    {processing && <Spinner />}
                    {deactivating ? 'Nonaktifkan dokter' : 'Aktifkan kembali'}
                </Button>
            </DialogFooter>
        </>
    );
}

/**
 * Dialog nonaktifkan/aktifkan kembali dokter (design/04 §8.1, teks D-231 b): judul menyebut nama tampil, satu kalimat
 * akibat, "Kembali" (outline, fokus awal) dan aksi di kanan (destructive hanya untuk nonaktifkan). Dibuka lewat state
 * halaman, jadi fokus kembali ke pemicu diurus `onCloseAutoFocus` milik halaman.
 */
export function DoctorStatusDialog({
    target,
    open,
    onOpenChange,
    onCloseAutoFocus,
}: {
    target: DoctorStatusTarget | null;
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
                    <StatusDialogBody
                        key={target.id}
                        target={target}
                        onOpenChange={onOpenChange}
                        cancelRef={cancelRef}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}
