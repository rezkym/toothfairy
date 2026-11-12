import { MedicalRecordCard } from '@/components/visits/medical-record-card';
import type {
    MedicalRecordFieldVisibility,
    StaffMedicalRecord,
} from '@/components/visits/staff-visit';

/**
 * Tab Pemeriksaan hanya-baca untuk asisten (D-167: boleh membaca termasuk catatan internal, tidak boleh mengedit; D-168
 * butir c). Tanpa "Simpan"; "Ajukan perubahan" menyusul di MT-T6.4-02.
 */
export function MedicalRecordReadonly({
    fields,
    medicalRecord,
}: {
    fields: MedicalRecordFieldVisibility[];
    medicalRecord: StaffMedicalRecord;
}) {
    return (
        <ul className="grid gap-3 md:gap-4">
            {fields.map((field) => (
                <MedicalRecordCard
                    key={field.key}
                    field={field}
                    value={medicalRecord[field.key]}
                />
            ))}
        </ul>
    );
}
