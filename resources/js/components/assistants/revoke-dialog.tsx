import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';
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
import { destroy } from '@/routes/staff/assistant-assignments';

/** Bagian StaffAssistantResource yang dipakai dialog; `id` = ID assignment (domains/02-access-organization/backend.md §5, D-86). */
export type RevokeTarget = { id: number; name: string; branch_name: string };

/**
 * Isi dialog. State proses dan galat hidup di sini; Radix membuang isi saat dialog tertutup, jadi
 * membuka dialog lagi selalu mulai tanpa galat lama.
 */
function RevokeDialogBody({
    target,
    onOpenChange,
    cancelRef,
    query,
}: {
    target: RevokeTarget;
    onOpenChange: (open: boolean) => void;
    cancelRef: React.RefObject<HTMLButtonElement | null>;
    query?: Record<string, string>;
}) {
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | null>(null);

    function confirm() {
        router.delete(destroy.url(target.id, { query }), {
            preserveScroll: true,
            onStart: () => {
                setProcessing(true);
                setError(null);
            },
            // Toast sukses datang dari flash server (`page.flash.toast`, D-86).
            onSuccess: () => onOpenChange(false),
            // 422 key `assignment`: "Penugasan asisten ini sudah dicabut." (D-86).
            onError: (errors) => setError(Object.values(errors)[0] ?? null),
            onFinish: () => setProcessing(false),
        });
    }

    return (
        <>
            <DialogHeader>
                <DialogTitle>Cabut asisten {target.name}?</DialogTitle>
                <DialogDescription>
                    Akses {target.name} ke data praktik Anda di{' '}
                    {target.branch_name} akan dihentikan, termasuk delegasi ubah
                    data medis.
                </DialogDescription>
            </DialogHeader>

            {error !== null && (
                <Alert variant="danger" data-test="revoke-error">
                    <AlertDescription>{error}</AlertDescription>
                </Alert>
            )}

            <DialogFooter>
                <Button
                    ref={cancelRef}
                    type="button"
                    variant="outline"
                    data-test="cancel-revoke-button"
                    onClick={() => onOpenChange(false)}
                >
                    Kembali
                </Button>
                <Button
                    type="button"
                    variant="destructive"
                    disabled={processing}
                    data-test="confirm-revoke-button"
                    onClick={confirm}
                >
                    {processing && <Spinner />}
                    Cabut asisten
                </Button>
            </DialogFooter>
        </>
    );
}

/**
 * Dialog konfirmasi cabut assignment (design/04-components/05-overlays-feedback.md §1, teks D-87): judul menyebut nama asisten, satu kalimat
 * akibat, "Kembali" (outline, kiri; fokus awal) dan "Cabut asisten" (destructive, kanan). Dibuka lewat state
 * halaman, jadi fokus kembali ke pemicu diurus `onCloseAutoFocus` milik halaman.
 */
export function RevokeDialog({
    target,
    open,
    onOpenChange,
    onCloseAutoFocus,
    query,
}: {
    target: RevokeTarget | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus: (event: Event) => void;
    /**
     * Query halaman yang sedang dipakai (segmen, cari, halaman, urut); ikut permintaan DELETE agar server kembali ke daftar yang
     * sama (D-330). Server hanya memakai kunci daftar putih.
     */
    query?: Record<string, string>;
}) {
    const cancelRef = useRef<HTMLButtonElement>(null);

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                onOpenAutoFocus={(event) => {
                    // Aksi merusak: fokus awal di "Kembali", bukan di tombol aksi (design/04-components/05-overlays-feedback.md §1).
                    event.preventDefault();
                    cancelRef.current?.focus();
                }}
                onCloseAutoFocus={onCloseAutoFocus}
            >
                {target !== null && (
                    <RevokeDialogBody
                        target={target}
                        onOpenChange={onOpenChange}
                        cancelRef={cancelRef}
                        query={query}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}
