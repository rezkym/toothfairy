import { errorProps } from '@/components/form-sheet';
import type { Errors } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/**
 * Isian "Toleransi keterlambatan (menit)" di form Tambah jadwal dan Buat sesi manual (PK-24, D-648, domains/03-schedule-sessions/ui.md §2).
 * Tampil hanya selama dokter terpilih belum punya toleransi; dokter yang sudah punya tidak ditanya dan nilai kiriman tidak menimpanya.
 * Batas dihitung server sesudah jadwal atau sesi yang disimpan ikut dihitung, jadi galat batas tampil di bawah isian ini.
 */
export function LateToleranceField({
    doctors,
    doctorId,
    errors,
}: {
    doctors: { id: number; late_after_minutes?: number | null }[];
    doctorId: number | null;
    errors: Errors;
}) {
    const doctor = doctors.find((item) => item.id === doctorId);

    if (doctor === undefined || (doctor.late_after_minutes ?? null) !== null) {
        return null;
    }

    return (
        <div className="grid gap-2">
            <Label htmlFor="late_after_minutes">
                Toleransi keterlambatan (menit)
            </Label>
            <Input
                id="late_after_minutes"
                name="late_after_minutes"
                type="number"
                inputMode="numeric"
                className="bg-card tabular-nums"
                {...errorProps(errors, 'late_after_minutes')}
            />
            <InputError
                id="late_after_minutes-error"
                message={errors.late_after_minutes}
            />
        </div>
    );
}
