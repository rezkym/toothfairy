import { MedicalRecordCard } from '@/components/visits/medical-record-card';
import type {
    MedicalRecordFieldVisibility,
    StaffMedicalRecord,
} from '@/components/visits/staff-visit';

/**
 * Tab Pemeriksaan hanya-baca (D-167: asisten boleh membaca termasuk catatan internal; D-168 butir c) untuk pengguna tanpa
 * hak simpan maupun hak mengajukan perubahan, mis. kunjungan yang belum punya catatan medis (D-176 f, D-177 a3).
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
                    choices={
                        field.key === 'treatment'
                            ? medicalRecord.treatment_choices
                            : undefined
                    }
                />
            ))}
        </ul>
    );
}
