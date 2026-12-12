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
import { formatDateTimeWithZone } from '@/lib/format-date';
import { destroy } from '@/routes/staff/assistant-invites';

/** Bagian AssistantInviteResource yang dipakai dialog; tanpa kode undangan (DL-37). */
export type RevokeInviteTarget = {
    id: number;
    branch_name: string;
    branch_timezone: string;
    expires_at: string;
};

/** Isi dialog; state proses dan galat hidup di sini sehingga membuka dialog lagi selalu mulai tanpa galat lama. */
function RevokeInviteBody({
    target,
    onOpenChange,
    onSuccess,
    cancelRef,
    query,
}: {
    target: RevokeInviteTarget;
    onOpenChange: (open: boolean) => void;
    onSuccess?: () => void;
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
            // Toast sukses datang dari flash server (D-249, MT-T10.5-01).
            onSuccess: () => {
                onOpenChange(false);
                onSuccess?.();
            },
            // 422 key `invite`: "Undangan ini tidak dapat dicabut."
            onError: (errors) => setError(Object.values(errors)[0] ?? null),
            onFinish: () => setProcessing(false),
        });
    }

    return (
        <>
            <DialogHeader>
                <DialogTitle>Batalkan undangan?</DialogTitle>
                <DialogDescription>
                    Undangan untuk {target.branch_name} (berlaku sampai{' '}
                    {formatDateTimeWithZone(
                        target.expires_at,
                        target.branch_timezone,
                    )}
                    ) tidak dapat dipakai lagi. Kode yang sudah Anda berikan
                    menjadi tidak berlaku.
                </DialogDescription>
            </DialogHeader>

            {error !== null && (
                <Alert variant="danger" data-test="revoke-invite-error">
                    <AlertDescription>{error}</AlertDescription>
                </Alert>
            )}

            <DialogFooter>
                <Button
                    ref={cancelRef}
                    type="button"
                    variant="outline"
                    data-test="cancel-revoke-invite-button"
                    onClick={() => onOpenChange(false)}
                >
                    Kembali
                </Button>
                <Button
                    type="button"
                    variant="destructive"
                    disabled={processing}
                    data-test="confirm-revoke-invite-button"
                    onClick={confirm}
                >
                    {processing && <Spinner />}
                    Batalkan undangan
                </Button>
            </DialogFooter>
        </>
    );
}

/** Dialog konfirmasi batalkan undangan (design/04-components/05-overlays-feedback.md §1; D-237 butir 4): fokus awal di "Kembali" (aksi merusak). */
export function RevokeInviteDialog({
    target,
    open,
    onOpenChange,
    onCloseAutoFocus,
    onSuccess,
    query,
}: {
    target: RevokeInviteTarget | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** Dipanggil setelah pembatalan berhasil (mis. sheet daftar memuat ulang). */
    onSuccess?: () => void;
    onCloseAutoFocus: (event: Event) => void;
    /**
     * Query halaman `staff/assistants` yang sedang dipakai; ikut permintaan DELETE agar server kembali ke daftar yang sama
     * (D-330). Halaman admin tidak mengisinya (redirect asalnya `back`). Server hanya memakai kunci daftar putih.
     */
    query?: Record<string, string>;
}) {
    const cancelRef = useRef<HTMLButtonElement>(null);

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                onOpenAutoFocus={(event) => {
                    event.preventDefault();
                    cancelRef.current?.focus();
                }}
                onCloseAutoFocus={onCloseAutoFocus}
            >
                {target !== null && (
                    <RevokeInviteBody
                        target={target}
                        onOpenChange={onOpenChange}
                        onSuccess={onSuccess}
                        cancelRef={cancelRef}
                        query={query}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}
