import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { Delegation } from '@/components/delegations/delegation-options';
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
import { destroy } from '@/routes/staff/delegations';

/** Bagian StaffDelegationResource yang dipakai dialog (03-system-design §2.2, D-170). */
export type RevokeDelegationTarget = Pick<
    Delegation,
    'id' | 'assistant_name' | 'branch_name'
>;

/** Isi dialog; Radix membuang isi saat tertutup, jadi membuka lagi selalu tanpa galat lama (pola D-87). */
function RevokeDelegationBody({
    target,
    onOpenChange,
    cancelRef,
}: {
    target: RevokeDelegationTarget;
    onOpenChange: (open: boolean) => void;
    cancelRef: React.RefObject<HTMLButtonElement | null>;
}) {
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | null>(null);

    function confirm() {
        router.delete(destroy.url(target.id), {
            preserveScroll: true,
            onStart: () => {
                setProcessing(true);
                setError(null);
            },
            // Toast sukses datang dari flash server (`page.flash.toast`, D-169).
            onSuccess: () => onOpenChange(false),
            // 422 key `delegation`: "Delegasi ini sudah dicabut." (D-169).
            onError: (errors) => setError(Object.values(errors)[0] ?? null),
            onFinish: () => setProcessing(false),
        });
    }

    return (
        <>
            <DialogHeader>
                <DialogTitle>
                    Cabut delegasi {target.assistant_name}?
                </DialogTitle>
                <DialogDescription>
                    {target.assistant_name} tidak dapat lagi mengubah catatan
                    medis lewat delegasi ini di {target.branch_name}.
                </DialogDescription>
            </DialogHeader>

            {error !== null && (
                <Alert variant="danger" data-test="revoke-delegation-error">
                    <AlertDescription>{error}</AlertDescription>
                </Alert>
            )}

            <DialogFooter>
                <Button
                    ref={cancelRef}
                    type="button"
                    variant="outline"
                    data-test="cancel-revoke-delegation-button"
                    className={CONTROL_SIZE}
                    onClick={() => onOpenChange(false)}
                >
                    Kembali
                </Button>
                <Button
                    type="button"
                    variant="destructive"
                    disabled={processing}
                    data-test="confirm-revoke-delegation-button"
                    className={CONTROL_SIZE}
                    onClick={confirm}
                >
                    {processing && <Spinner />}
                    Cabut delegasi
                </Button>
            </DialogFooter>
        </>
    );
}

/**
 * Dialog konfirmasi cabut delegasi (design/04 §8.1, teks D-171): judul menyebut asisten, satu kalimat akibat,
 * "Kembali" (outline, fokus awal) + "Cabut delegasi" (destructive); 422 tampil sebagai alert di dalam dialog.
 * Fokus kembali ke pemicu diurus `onCloseAutoFocus` milik halaman.
 */
export function RevokeDelegationDialog({
    target,
    open,
    onOpenChange,
    onCloseAutoFocus,
}: {
    target: RevokeDelegationTarget | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus: (event: Event) => void;
}) {
    const cancelRef = useRef<HTMLButtonElement>(null);

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                onOpenAutoFocus={(event) => {
                    // Aksi merusak: fokus awal di "Kembali" (design/04 §8.1).
                    event.preventDefault();
                    cancelRef.current?.focus();
                }}
                onCloseAutoFocus={onCloseAutoFocus}
            >
                {target !== null && (
                    <RevokeDelegationBody
                        target={target}
                        onOpenChange={onOpenChange}
                        cancelRef={cancelRef}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}
