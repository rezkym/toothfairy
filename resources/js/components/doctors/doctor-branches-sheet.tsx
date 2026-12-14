import { router } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { BranchField } from '@/components/doctors/branch-field';
import type { BranchOption } from '@/components/doctors/branch-field';
import {
    FocusFirstError,
    FormSheet,
    SheetActions,
} from '@/components/form-sheet';
import type { Errors } from '@/components/form-sheet';
import { update } from '@/routes/admin/doctors/branches';

/** `id` elemen sekaligus kunci galat (design/04-components/01-buttons-forms.md §5: fokus ke galat pertama). */
const FIELDS = ['branch_ids'];

/** Bagian DoctorResource yang dipakai sheet: `branches` = nilai awal kotak centang. */
export type DoctorBranchesTarget = {
    id: number;
    display_name: string;
    /** Admin cabang: pasangan nonaktif ikut dikirim dengan `practice_active: false` dan tidak tercentang awal (D-628). */
    branches: (BranchOption & { practice_active?: boolean })[];
};

/** Galat `branch_ids` (satu pesan) atau item arraynya (`branch_ids.<i>`) dari server (D-229). */
function branchError(received: Errors): string | undefined {
    return (
        received.branch_ids ??
        Object.entries(received).find(([key]) =>
            key.startsWith('branch_ids.'),
        )?.[1]
    );
}

function BranchesForm({
    doctor,
    branches,
    onOpenChange,
}: {
    doctor: DoctorBranchesTarget;
    branches: BranchOption[];
    onOpenChange: (open: boolean) => void;
}) {
    const [selected, setSelected] = useState(() =>
        doctor.branches
            .filter((branch) => branch.practice_active !== false)
            .map((branch) => branch.id),
    );
    const [processing, setProcessing] = useState(false);
    // Disimpan sudah dipetakan agar objeknya stabil antar-render (FocusFirstError hanya bereaksi pada galat baru).
    const [errors, setErrors] = useState<Errors>({});

    function submit(event: FormEvent) {
        event.preventDefault();
        router.put(
            update.url(doctor.id),
            {
                // Himpunan LENGKAP cabang aktif, urut pilihan server; `[]` sah dan harus terkirim (D-229).
                branch_ids: branches
                    .map((branch) => branch.id)
                    .filter((id) => selected.includes(id)),
            },
            {
                preserveScroll: true,
                onStart: () => {
                    setProcessing(true);
                    setErrors({});
                },
                // Toast sukses datang dari flash server (`page.flash.toast`, D-229).
                onSuccess: () => onOpenChange(false),
                // Aturan bisnis 422 (jadwal rutin aktif / pendaftaran belum selesai): di bawah grup, tanpa toast (design/04-components/05-overlays-feedback.md §7).
                onError: (received) =>
                    setErrors({ branch_ids: branchError(received) }),
                onFinish: () => setProcessing(false),
            },
        );
    }

    return (
        <form
            onSubmit={submit}
            noValidate
            className="flex min-h-0 flex-1 flex-col"
        >
            <FocusFirstError
                errors={errors}
                processing={processing}
                fields={FIELDS}
            />
            <div className="flex flex-1 flex-col gap-4 overflow-y-auto px-4 pb-6 md:px-6">
                <BranchField
                    branches={branches}
                    errors={errors}
                    selected={selected}
                    onToggle={(id, checked) =>
                        setSelected((current) =>
                            checked
                                ? [...current, id]
                                : current.filter((item) => item !== id),
                        )
                    }
                />
            </div>
            <SheetActions
                processing={processing}
                saveTestId="save-doctor-branches-button"
                cancelTestId="cancel-doctor-branches-button"
            />
        </form>
    );
}

/**
 * Sheet "Ubah cabang praktik {nama tampil}" (domains/02-access-organization/ui.md §2.2, kontrak D-229, teks D-231): kotak centang cabang aktif dengan
 * nilai awal = cabang dokter itu; `PUT admin.doctors.branches.update` dengan himpunan pengganti. Isi form di-remount per
 * dokter, jadi tidak membawa state lama.
 */
export function DoctorBranchesSheet({
    doctor,
    branches,
    open,
    onOpenChange,
    onCloseAutoFocus,
}: {
    doctor: DoctorBranchesTarget;
    branches: BranchOption[];
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus: (event: Event) => void;
}) {
    return (
        <FormSheet
            open={open}
            onOpenChange={onOpenChange}
            onCloseAutoFocus={onCloseAutoFocus}
            title={`Ubah cabang praktik ${doctor.display_name}`}
        >
            <BranchesForm
                key={doctor.id}
                doctor={doctor}
                branches={branches}
                onOpenChange={onOpenChange}
            />
        </FormSheet>
    );
}
