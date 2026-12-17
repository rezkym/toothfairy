import { useRef, useState } from 'react';

import { patientMeta } from '@/components/booking/walk-in-patient-field';
import type { WalkInPatient } from '@/components/booking/walk-in-patient-field';
import { Badge } from '@/components/ui/badge';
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

/** Jawaban server saat pasien baru mirip pasien lain: flash Inertia atau JSON 409 (domains/04-booking/backend.md §2). */
export type SimilarPatients = {
    similar_patients: WalkInPatient[];
    similar_reason: 'nik' | 'identity';
};

const INTRO = {
    identity:
        'Data yang diisi mirip dengan pasien yang sudah terdaftar. Pakai data pasien yang ada bila orangnya sama.',
    nik: 'NIK ini sudah dipakai pasien yang sudah terdaftar. Pakai data pasien tersebut, atau kosongkan NIK untuk membuat pasien baru.',
} as const;

type SimilarPatientsDialogProps = {
    /** null = tertutup. */
    similar: SimilarPatients | null;
    processing: boolean;
    onClose: () => void;
    onUsePatient: (patient: WalkInPatient) => void;
    onConfirmNew: () => void;
    onClearNik: () => void;
    onCloseAutoFocus: (event: Event) => void;
};

/**
 * Dialog "Kemungkinan pasien yang sama" untuk petugas (domains/04-booking/ui.md §2.6, design/04-components/05-overlays-feedback.md §1), dipakai halaman
 * walk-in dan panel walk-in kalender. Fokus awal "Kembali" karena pasien ganda tidak bisa digabung lagi. Dialog tidak mengirim apa
 * pun; NIK yang sama tidak punya pilihan membuat pasien baru tanpa mengosongkan NIK.
 */
export function SimilarPatientsDialog({
    similar,
    processing,
    onClose,
    onUsePatient,
    onConfirmNew,
    onClearNik,
    onCloseAutoFocus,
}: SimilarPatientsDialogProps) {
    const backRef = useRef<HTMLButtonElement>(null);
    // Isi terakhir dipertahankan selama animasi tutup.
    const [shown, setShown] = useState(similar);

    if (similar !== null && similar !== shown) {
        setShown(similar);
    }

    return (
        <Dialog
            open={similar !== null}
            onOpenChange={(open) => {
                if (!open) {
                    onClose();
                }
            }}
        >
            <DialogContent
                data-test="similar-patients-dialog"
                className="max-h-[calc(100svh-2rem)] grid-rows-[auto_minmax(0,1fr)_auto]"
                onOpenAutoFocus={(event) => {
                    event.preventDefault();
                    backRef.current?.focus();
                }}
                onCloseAutoFocus={onCloseAutoFocus}
            >
                <DialogHeader>
                    <DialogTitle>Kemungkinan pasien yang sama</DialogTitle>
                    <DialogDescription>
                        {shown && INTRO[shown.similar_reason]}
                    </DialogDescription>
                </DialogHeader>

                <ul className="flex flex-col gap-2 overflow-y-auto">
                    {shown?.similar_patients.map((patient) => (
                        <SimilarPatientRow
                            key={patient.id}
                            patient={patient}
                            disabled={processing}
                            onUse={() => onUsePatient(patient)}
                        />
                    ))}
                </ul>

                <DialogFooter>
                    <Button
                        ref={backRef}
                        type="button"
                        variant="outline"
                        onClick={onClose}
                    >
                        Kembali
                    </Button>
                    <Button
                        type="button"
                        disabled={processing}
                        data-test="similar-patients-submit"
                        onClick={
                            shown?.similar_reason === 'nik'
                                ? onClearNik
                                : onConfirmNew
                        }
                    >
                        {processing && <Spinner />}
                        {shown?.similar_reason === 'nik'
                            ? 'Kosongkan NIK'
                            : 'Tetap buat pasien baru'}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function SimilarPatientRow({
    patient,
    disabled,
    onUse,
}: {
    patient: WalkInPatient;
    disabled: boolean;
    onUse: () => void;
}) {
    return (
        <li
            data-test={`similar-patient-${patient.id}`}
            className="flex flex-col gap-3 rounded-lg bg-muted p-4"
        >
            <div className="flex min-w-0 flex-col gap-1">
                <p className="flex flex-wrap items-center gap-2 text-base font-semibold break-words">
                    {patient.name}
                    <Badge tone="neutral" className="tabular-nums">
                        {patient.medical_record_number}
                    </Badge>
                </p>
                <p className="text-sm text-muted-foreground tabular-nums">
                    {patientMeta(patient)}
                </p>
            </div>
            <Button
                type="button"
                variant="outline"
                disabled={disabled}
                aria-label={`Pakai data ini: ${patient.name}, ${patient.medical_record_number}`}
                className="self-start bg-card"
                onClick={onUse}
            >
                Pakai data ini
            </Button>
        </li>
    );
}
