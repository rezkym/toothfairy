import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';

import { ClinicalVersionAlert } from '@/components/clinical-version-alert';
import { isFollowUpSaved } from '@/components/follow-ups/follow-up';
import type { StaffFollowUp } from '@/components/follow-ups/follow-up';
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
import { reloadVisitPage, UNCERTAIN_SAVE_TEXT } from '@/lib/clinical-version';
import { update } from '@/routes/staff/follow-ups';

/** Aksi status final (D-188): selesai = `completed`, batal = `cancelled`. */
export type FollowUpStatusTarget = {
    followUp: StaffFollowUp;
    kind: 'complete' | 'cancel';
};

/** Teks D-190 (d) per aksi. */
const TEXT = {
    complete: {
        title: (name: string) => `Tandai jadwal kontrol ${name} selesai?`,
        description: 'Jadwal yang sudah selesai tidak dapat diubah lagi.',
        action: 'Tandai selesai',
        status: 'completed',
        variant: 'default',
    },
    cancel: {
        title: (name: string) => `Batalkan jadwal kontrol ${name}?`,
        description:
            'Pasien akan menerima notifikasi. Jadwal yang dibatalkan tidak dapat diubah lagi.',
        action: 'Batalkan jadwal kontrol',
        status: 'cancelled',
        variant: 'destructive',
    },
} as const;

/** Isi dialog; Radix membuang isi saat tertutup, jadi membuka lagi selalu tanpa galat lama (pola D-87). */
function FollowUpStatusBody({
    visitId,
    target,
    patientName,
    onOpenChange,
    cancelRef,
}: {
    visitId: number;
    target: FollowUpStatusTarget;
    patientName: string;
    onOpenChange: (open: boolean) => void;
    cancelRef: React.RefObject<HTMLButtonElement | null>;
}) {
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [versionProblem, setVersionProblem] = useState<string | null>(null);
    const text = TEXT[target.kind];

    function confirm() {
        router.patch(
            update.url(target.followUp.id),
            // `target` adalah salinan baris saat dialog dibuka, jadi versinya tidak ikut props baru (D-985).
            { status: text.status, base_version: target.followUp.version },
            {
                preserveScroll: true,
                onStart: () => {
                    setProcessing(true);
                    setError(null);
                    setVersionProblem(null);
                },
                // Toast sukses datang dari flash server (`page.flash.toast`, D-188).
                onSuccess: (page) => {
                    if (isFollowUpSaved(page, visitId, target.followUp.id)) {
                        onOpenChange(false);
                    } else {
                        setVersionProblem(UNCERTAIN_SAVE_TEXT);
                    }
                },
                // 422 key `status`: "Tindak lanjut yang sudah selesai atau dibatalkan tidak dapat diubah." (D-188).
                onError: (errors) => {
                    if (errors.base_version) {
                        setVersionProblem(errors.base_version);
                    } else {
                        setError(Object.values(errors)[0] ?? null);
                    }
                },
                onFinish: () => setProcessing(false),
            },
        );
    }

    return (
        <>
            <DialogHeader>
                <DialogTitle>{text.title(patientName)}</DialogTitle>
                <DialogDescription>{text.description}</DialogDescription>
            </DialogHeader>

            {versionProblem !== null && (
                <ClinicalVersionAlert
                    data-test="follow-up-status-error"
                    messages={[versionProblem]}
                    onReload={reloadVisitPage}
                />
            )}
            {error !== null && (
                <Alert variant="danger" data-test="follow-up-status-error">
                    <AlertDescription>{error}</AlertDescription>
                </Alert>
            )}

            <DialogFooter>
                <Button
                    ref={cancelRef}
                    type="button"
                    variant="outline"
                    data-test="cancel-follow-up-status-button"
                    onClick={() => onOpenChange(false)}
                >
                    Kembali
                </Button>
                <Button
                    type="button"
                    variant={text.variant}
                    disabled={processing}
                    data-test="confirm-follow-up-status-button"
                    onClick={confirm}
                >
                    {processing && <Spinner />}
                    {text.action}
                </Button>
            </DialogFooter>
        </>
    );
}

/**
 * Dialog konfirmasi "Tandai selesai" / "Batalkan jadwal kontrol" (design/04-components/05-overlays-feedback.md §1, D-188 final, D-190 b/d): judul menyebut
 * pasien, satu kalimat akibat, "Kembali" (outline, fokus awal — kedua aksi tidak dapat diurungkan) + aksi (default /
 * destructive) → PATCH `staff.follow-ups.update` {status, base_version}; 422 = alert di dalam dialog, versi lama atau
 * belum pasti disertai "Muat ulang" (D-985). Fokus kembali ke pemicu diurus
 * `onCloseAutoFocus` milik panel.
 */
export function FollowUpStatusDialog({
    visitId,
    target,
    patientName,
    open,
    onOpenChange,
    onCloseAutoFocus,
}: {
    visitId: number;
    target: FollowUpStatusTarget | null;
    patientName: string;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus: (event: Event) => void;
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
                    <FollowUpStatusBody
                        visitId={visitId}
                        target={target}
                        patientName={patientName}
                        onOpenChange={onOpenChange}
                        cancelRef={cancelRef}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}
