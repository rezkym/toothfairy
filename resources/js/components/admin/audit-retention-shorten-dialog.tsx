import { useRef } from 'react';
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

/** Yang akan dikonfirmasi: kelompok, masa simpan baru (tahun, selalu lebih pendek) dan perkiraan catatan yang jadi terhapus. */
export type ShortenTarget = {
    logName: string;
    label: string;
    retention: number;
    estimate: number;
};

const NUMBER = new Intl.NumberFormat('id-ID');

/**
 * Dialog "Perpendek masa simpan {kelompok}?" (domains/11-admin-settings/ui.md §2.A, §4.A, D-605, design/04-components/05-overlays-feedback.md §1): judul
 * menyebut kelompok, dua kalimat akibat dengan perkiraan jumlah (kalimat kedua = jalan keluar, design/05-ux-writing.md §2), "Kembali" (fokus awal)
 * dan aksi destructive. Menyimpan tidak menghapus apa pun; penghapusan hanya di pembersihan harian pukul 03.00.
 */
export function AuditRetentionShortenDialog({
    target,
    open,
    processing,
    error,
    onConfirm,
    onOpenChange,
    onCloseAutoFocus,
}: {
    target: ShortenTarget | null;
    open: boolean;
    processing: boolean;
    error?: string;
    onConfirm: () => void;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus: (event: Event) => void;
}) {
    const backRef = useRef<HTMLButtonElement>(null);

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                data-test="audit-retention-dialog"
                onOpenAutoFocus={(event) => {
                    // Aksi merusak: fokus awal di "Kembali" (design/04-components/05-overlays-feedback.md §1).
                    event.preventDefault();
                    backRef.current?.focus();
                }}
                onCloseAutoFocus={onCloseAutoFocus}
            >
                {target !== null && (
                    <div className="grid gap-4">
                        <DialogHeader>
                            <DialogTitle className="break-words">
                                Perpendek masa simpan {target.label}?
                            </DialogTitle>
                            <DialogDescription data-test="audit-retention-dialog-body">
                                {target.estimate > 0 ? (
                                    <>
                                        Sekitar{' '}
                                        <span className="tabular-nums">
                                            {NUMBER.format(target.estimate)}
                                        </span>{' '}
                                        catatan yang lebih lama dari{' '}
                                        {target.retention} tahun akan dihapus
                                        pada pembersihan berikutnya pukul 03.00
                                        dan tidak bisa dikembalikan. Sebelum jam
                                        itu, Anda masih dapat mengembalikan
                                        pengaturan ini.
                                    </>
                                ) : (
                                    <>
                                        Tidak ada catatan yang saat ini lebih
                                        lama dari {target.retention} tahun.
                                        Catatan yang melewati batas baru akan
                                        dihapus pada pembersihan harian pukul
                                        03.00 dan tidak bisa dikembalikan.
                                    </>
                                )}
                            </DialogDescription>
                        </DialogHeader>

                        {error !== undefined && (
                            <Alert
                                variant="danger"
                                data-test="audit-retention-dialog-error"
                            >
                                <AlertDescription>{error}</AlertDescription>
                            </Alert>
                        )}

                        <DialogFooter>
                            <Button
                                ref={backRef}
                                type="button"
                                variant="outline"
                                data-test="audit-retention-dialog-back"
                                onClick={() => onOpenChange(false)}
                            >
                                Kembali
                            </Button>
                            <Button
                                type="button"
                                variant="destructive"
                                disabled={processing}
                                data-test="audit-retention-dialog-confirm"
                                onClick={onConfirm}
                            >
                                {processing && <Spinner />}
                                Perpendek masa simpan
                            </Button>
                        </DialogFooter>
                    </div>
                )}
            </DialogContent>
        </Dialog>
    );
}
