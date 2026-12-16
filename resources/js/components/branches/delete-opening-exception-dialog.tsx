import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { FormEvent } from 'react';
import type { OpeningBranch } from '@/components/branches/opening-hours-types';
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
import { formatShortDate } from '@/lib/format-date';
import { destroy } from '@/routes/admin/branches/opening-exceptions';

/**
 * Dialog konfirmasi "Hapus pengecualian {tanggal}?" (design/04-components/05-overlays-feedback.md §1, design/05-ux-writing.md §8.2, D-621): satu kalimat
 * akibat, "Kembali" (fokus awal) dan "Hapus pengecualian" (destruktif). Galat bisnis dari server (tanggal sudah lewat, D-622) tampil sebagai
 * alert di dalam dialog tanpa toast ganda; toast sukses datang dari flash server.
 */
function DeleteBody({
    branch,
    exception,
    onOpenChange,
    onDeleted,
    backRef,
}: {
    branch: OpeningBranch;
    exception: { id: number; date: string };
    onOpenChange: (open: boolean) => void;
    onDeleted: () => void;
    backRef: React.RefObject<HTMLButtonElement | null>;
}) {
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | null>(null);

    function submit(event: FormEvent) {
        event.preventDefault();
        router.delete(
            destroy.url({ branch: branch.id, opening_exception: exception.id }),
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => {
                    setProcessing(true);
                    setError(null);
                },
                onSuccess: () => {
                    onOpenChange(false);
                    onDeleted();
                },
                onError: (errors) => setError(Object.values(errors)[0] ?? null),
                onFinish: () => setProcessing(false),
            },
        );
    }

    return (
        <form onSubmit={submit} className="grid gap-4">
            <DialogHeader>
                <DialogTitle className="break-words">
                    Hapus pengecualian {formatShortDate(exception.date)}?
                </DialogTitle>
                <DialogDescription>
                    Jam buka tanggal itu kembali mengikuti jam buka mingguan.
                </DialogDescription>
            </DialogHeader>

            {error !== null && (
                <Alert
                    variant="danger"
                    data-test="delete-opening-exception-error"
                >
                    <AlertDescription>{error}</AlertDescription>
                </Alert>
            )}

            <DialogFooter>
                <Button
                    ref={backRef}
                    type="button"
                    variant="outline"
                    data-test="cancel-delete-opening-exception-button"
                    onClick={() => onOpenChange(false)}
                >
                    Kembali
                </Button>
                <Button
                    type="submit"
                    variant="destructive"
                    disabled={processing}
                    data-test="confirm-delete-opening-exception-button"
                >
                    {processing && <Spinner />}
                    Hapus pengecualian
                </Button>
            </DialogFooter>
        </form>
    );
}

export function DeleteOpeningExceptionDialog({
    branch,
    exception,
    open,
    onOpenChange,
    onDeleted,
    onCloseAutoFocus,
}: {
    branch: OpeningBranch;
    exception: { id: number; date: string } | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onDeleted: () => void;
    onCloseAutoFocus: (event: Event) => void;
}) {
    const backRef = useRef<HTMLButtonElement>(null);

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                data-test="delete-opening-exception-dialog"
                onOpenAutoFocus={(event) => {
                    // Aksi merusak: fokus awal di "Kembali" (design/04-components/05-overlays-feedback.md §1).
                    event.preventDefault();
                    backRef.current?.focus();
                }}
                onCloseAutoFocus={onCloseAutoFocus}
            >
                {exception !== null && (
                    <DeleteBody
                        branch={branch}
                        exception={exception}
                        onOpenChange={onOpenChange}
                        onDeleted={onDeleted}
                        backRef={backRef}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}
