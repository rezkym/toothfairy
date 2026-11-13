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
import { update } from '@/routes/admin/users/status';

/** Bagian AdminUserResource yang dipakai dialog. */
export type StatusTarget = {
    id: number;
    name: string;
    account_status: 'active' | 'inactive';
};

/**
 * Isi dialog. State proses dan galat hidup di sini; Radix membuang isi saat dialog tertutup, jadi membuka dialog
 * lagi selalu mulai tanpa galat lama (pola `RevokeDialog`, D-87).
 */
function StatusDialogBody({
    target,
    onOpenChange,
    cancelRef,
}: {
    target: StatusTarget;
    onOpenChange: (open: boolean) => void;
    cancelRef: React.RefObject<HTMLButtonElement | null>;
}) {
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const deactivating = target.account_status === 'active';

    function confirm() {
        router.patch(
            update.url(target.id),
            { account_status: deactivating ? 'inactive' : 'active' },
            {
                preserveScroll: true,
                onStart: () => {
                    setProcessing(true);
                    setError(null);
                },
                // Toast sukses datang dari flash server (`page.flash.toast`, D-213).
                onSuccess: () => onOpenChange(false),
                // 422 key `account_status` (aturan bisnis D-213): alert di dalam dialog, tanpa toast (design/04 §9.4).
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
                        ? `Nonaktifkan akun ${target.name}?`
                        : `Aktifkan kembali akun ${target.name}?`}
                </DialogTitle>
                <DialogDescription>
                    {deactivating
                        ? 'Akun ini tidak akan bisa masuk dan semua sesi masuknya diakhiri. Data dan riwayatnya tetap tersimpan.'
                        : 'Akun ini dapat masuk lagi dengan password yang sama.'}
                </DialogDescription>
            </DialogHeader>

            {error !== null && (
                <Alert variant="danger" data-test="user-status-error">
                    <AlertDescription>{error}</AlertDescription>
                </Alert>
            )}

            <DialogFooter>
                <Button
                    ref={cancelRef}
                    type="button"
                    variant="outline"
                    data-test="cancel-status-button"
                    className={CONTROL_SIZE}
                    onClick={() => onOpenChange(false)}
                >
                    Kembali
                </Button>
                <Button
                    type="button"
                    variant={deactivating ? 'destructive' : 'default'}
                    disabled={processing}
                    data-test="confirm-status-button"
                    className={CONTROL_SIZE}
                    onClick={confirm}
                >
                    {processing && <Spinner />}
                    {deactivating ? 'Nonaktifkan akun' : 'Aktifkan kembali'}
                </Button>
            </DialogFooter>
        </>
    );
}

/**
 * Dialog nonaktifkan/aktifkan kembali akun (design/04 §8.1, teks D-214 d): judul menyebut nama, satu kalimat akibat,
 * "Kembali" (outline, fokus awal) dan aksi di kanan (destructive hanya untuk nonaktifkan). Dibuka lewat state halaman,
 * jadi fokus kembali ke pemicu diurus `onCloseAutoFocus` milik halaman.
 */
export function UserStatusDialog({
    target,
    open,
    onOpenChange,
    onCloseAutoFocus,
}: {
    target: StatusTarget | null;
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
