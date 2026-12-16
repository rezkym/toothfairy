import { useEffect, useState } from 'react';
import { errorProps } from '@/components/form-sheet';
import type { Errors } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import type { ScheduleDoctor } from '@/components/schedules/schedule-options';

/** Bagian pilihan praktik yang dipakai field ini; juga dipenuhi pilihan dokter halaman Sesi (D-102). */
type PracticeDoctor = Pick<ScheduleDoctor, 'id' | 'display_name' | 'branches'>;
import { Alert, AlertTitle } from '@/components/ui/alert';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

/** Kelas pemicu Select setinggi kontrol form (design/04-components/01-buttons-forms.md §11: 44px ponsel, 40px tablet+), teks 16px. */
export const SELECT_TRIGGER =
    'w-full bg-card text-base data-[size=default]:h-11 md:data-[size=default]:h-10';
/**
 * Pemicu Select yang membungkus nilai panjang, bukan berelipsis (pengecualian D-334 (5), D-387): `text-clip` menimpa
 * `truncate` kit pada elemen nilai (twMerge, satu grup text-overflow). Pemakai: Sesi antrean, Posisi Pulihkan, Posisi
 * dialog Pindahkan kalender; dua dialog menambah `md:py-1.5` sendiri agar satu baris tetap 40px di ≥768px.
 */
export const SELECT_TRIGGER_WRAP = `${SELECT_TRIGGER} min-h-11 py-2 text-left whitespace-normal data-[size=default]:h-auto *:data-[slot=select-value]:text-clip *:data-[slot=select-value]:whitespace-normal md:min-h-10 md:data-[size=default]:h-auto`;
export const SELECT_ITEM = 'min-h-11 text-base md:min-h-10';

/** Alert warning domains/03-schedule-sessions/ui.md §2 untuk perubahan yang dapat memengaruhi sesi berpendaftar (D-91 butir 10). */
export function SessionsUnchangedAlert() {
    return (
        <Alert variant="warning" data-test="sessions-unchanged-alert">
            <AlertTitle className="font-medium">
                Sesi yang sudah punya pendaftar tidak diubah otomatis.
            </AlertTitle>
        </Alert>
    );
}

/** Deskripsi sheet Ubah (D-91 butir 9): pasangan tetap karena PATCH mengabaikannya (D-90). */
export function practiceLabel(
    doctors: PracticeDoctor[],
    doctorId: number,
    branchId: number,
): string {
    const doctor = doctors.find((item) => item.id === doctorId);
    const branch = doctor?.branches.find((item) => item.id === branchId);

    return `${doctor?.display_name ?? '—'} · ${branch?.name ?? '—'}`;
}

/**
 * Pilihan "Dokter" lalu "Cabang" untuk form tambah (D-91 butir 9). Opsi cabang mengikuti dokter terpilih;
 * keduanya terpilih otomatis bila hanya ada satu opsi. Radix Select mengirim nilainya lewat select tersembunyi.
 */
export function PracticeFields({
    doctors,
    errors,
    onBranchChange,
    onDoctorChange,
}: {
    doctors: PracticeDoctor[];
    errors: Errors;
    /** Dipanggil dengan id cabang terpilih (null bila belum ada), termasuk pilihan otomatis satu opsi; dipakai isian kuota (D-626). */
    onBranchChange?: (branchId: number | null) => void;
    /** Dipanggil dengan id dokter terpilih (null bila belum ada), termasuk pilihan otomatis satu opsi; dipakai isian toleransi dokter yang belum punya (PK-24). */
    onDoctorChange?: (doctorId: number | null) => void;
}) {
    const soleId = (items: { id: number }[]) =>
        items.length === 1 ? String(items[0].id) : '';
    const [doctorId, setDoctorId] = useState(() => soleId(doctors));
    const branches =
        doctors.find((doctor) => String(doctor.id) === doctorId)?.branches ??
        [];
    const [branchId, setBranchId] = useState(() => soleId(branches));

    useEffect(() => {
        onBranchChange?.(branchId === '' ? null : Number(branchId));
    }, [branchId, onBranchChange]);

    useEffect(() => {
        onDoctorChange?.(doctorId === '' ? null : Number(doctorId));
    }, [doctorId, onDoctorChange]);

    return (
        <>
            <div className="grid gap-2">
                <Label htmlFor="doctor_id">Dokter</Label>
                <Select
                    name="doctor_id"
                    value={doctorId}
                    onValueChange={(value) => {
                        setDoctorId(value);
                        setBranchId(
                            soleId(
                                doctors.find(
                                    (doctor) => String(doctor.id) === value,
                                )?.branches ?? [],
                            ),
                        );
                    }}
                >
                    <SelectTrigger
                        id="doctor_id"
                        className={SELECT_TRIGGER}
                        {...errorProps(errors, 'doctor_id')}
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        {doctors.map((doctor) => (
                            <SelectItem
                                key={doctor.id}
                                value={String(doctor.id)}
                                className={SELECT_ITEM}
                            >
                                {doctor.display_name}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                <InputError id="doctor_id-error" message={errors.doctor_id} />
            </div>

            <div className="grid gap-2">
                <Label htmlFor="branch_id">Cabang</Label>
                <Select
                    name="branch_id"
                    value={branchId}
                    onValueChange={setBranchId}
                >
                    <SelectTrigger
                        id="branch_id"
                        className={SELECT_TRIGGER}
                        {...errorProps(errors, 'branch_id')}
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        {branches.map((branch) => (
                            <SelectItem
                                key={branch.id}
                                value={String(branch.id)}
                                className={SELECT_ITEM}
                            >
                                {branch.name}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                <InputError id="branch_id-error" message={errors.branch_id} />
            </div>
        </>
    );
}
