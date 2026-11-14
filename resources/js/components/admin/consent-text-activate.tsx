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
    DialogTrigger,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { activate } from '@/routes/admin/consent-texts';

/**
 * Isi dialog. State proses dan galat hidup di sini; Radix membuang isi saat dialog tertutup, jadi membuka dialog lagi
 * selalu mulai tanpa galat lama (pola `UserStatusDialog`, D-214).
 */
function ActivateBody({
    id,
    version,
    previouslyPublished,
    onOpenChange,
    cancelRef,
}: {
    id: number;
    version: number;
    previouslyPublished: boolean;
    onOpenChange: (open: boolean) => void;
    cancelRef: React.RefObject<HTMLButtonElement | null>;
}) {
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | null>(null);

    function confirm() {
        router.post(
            activate.url(id),
            {},
            {
                preserveScroll: true,
                onStart: () => {
                    setProcessing(true);
                    setError(null);
                },
                // Toast sukses datang dari flash server (D-216); pelaku langsung diarahkan ke /consent oleh gerbang
                // persetujuan (toast tidak terlihat), makanya konfirmasi ada di kalimat dialog ini.
                onSuccess: () => onOpenChange(false),
                onError: (errors) => setError(Object.values(errors)[0] ?? null),
                onFinish: () => setProcessing(false),
            },
        );
    }

    return (
        <>
            <DialogHeader>
                <DialogTitle>
                    Aktifkan versi {version} teks persetujuan?
                </DialogTitle>
                <DialogDescription>
                    {previouslyPublished
                        ? 'Pengguna yang belum pernah menyetujui versi ini akan diminta menyetujuinya.'
                        : 'Semua pengguna akan diminta menyetujui ulang. Anda juga akan diminta menyetujui ulang segera setelah ini.'}
                </DialogDescription>
            </DialogHeader>

            {error !== null && (
                <Alert variant="danger" data-test="consent-activate-error">
                    <AlertDescription>{error}</AlertDescription>
                </Alert>
            )}

            <DialogFooter>
                <Button
                    ref={cancelRef}
                    type="button"
                    variant="outline"
                    data-test="cancel-activate-button"
                    className={CONTROL_SIZE}
                    onClick={() => onOpenChange(false)}
                >
                    Kembali
                </Button>
                <Button
                    type="button"
                    disabled={processing}
                    data-test="confirm-activate-button"
                    className={CONTROL_SIZE}
                    onClick={confirm}
                >
                    {processing && <Spinner />}
                    Aktifkan versi {version}
                </Button>
            </DialogFooter>
        </>
    );
}

/**
 * Tombol "Aktifkan" (outline; bukan tombol utama layar, D-217 b) + dialog konfirmasi (design/04 §8.1, teks D-217 c).
 * Aktivasi bekerja pada versi yang TERSIMPAN, bukan isi editor: bila `disabled` (editor berubah) tombol nonaktif dan alasannya
 * terlihat (design/04 §1). Fokus awal dialog di "Kembali"; fokus kembali ke tombol saat dialog ditutup (DialogTrigger).
 */
export function ConsentTextActivate({
    id,
    version,
    disabled,
    previouslyPublished = false,
}: {
    id: number;
    version: number;
    disabled: boolean;
    previouslyPublished?: boolean;
}) {
    const [open, setOpen] = useState(false);
    const cancelRef = useRef<HTMLButtonElement>(null);

    return (
        <div className="grid gap-2 md:max-w-80 md:justify-items-end md:text-right">
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogTrigger asChild>
                    <Button
                        type="button"
                        variant="outline"
                        disabled={disabled}
                        aria-describedby={
                            disabled ? 'activate-consent-help' : undefined
                        }
                        data-test="activate-consent-text-button"
                        className={`${CONTROL_SIZE} w-full md:w-auto`}
                    >
                        Aktifkan
                    </Button>
                </DialogTrigger>
                <DialogContent
                    onOpenAutoFocus={(event) => {
                        // Fokus awal di "Kembali", bukan di tombol aksi (design/04 §8.1).
                        event.preventDefault();
                        cancelRef.current?.focus();
                    }}
                >
                    <ActivateBody
                        id={id}
                        version={version}
                        previouslyPublished={previouslyPublished}
                        onOpenChange={setOpen}
                        cancelRef={cancelRef}
                    />
                </DialogContent>
            </Dialog>
            {disabled && (
                <p
                    id="activate-consent-help"
                    className="text-sm text-muted-foreground"
                >
                    Simpan perubahan sebagai versi baru dahulu. Yang diaktifkan
                    hanya versi yang sudah tersimpan.
                </p>
            )}
        </div>
    );
}
