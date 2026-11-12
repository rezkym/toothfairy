import { Form } from '@inertiajs/react';

import MedicalRecordController from '@/actions/App/Http/Controllers/Staff/MedicalRecordController';
import { CONTROL_SIZE, FocusFirstError } from '@/components/form-sheet';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { MedicalRecordCard } from '@/components/visits/medical-record-card';
import type {
    MedicalRecordFieldVisibility,
    StaffMedicalRecord,
} from '@/components/visits/staff-visit';

/**
 * Form tab Pemeriksaan untuk dokter (design/06 §4, design/04 §2.2, D-165, D-168 butir b): satu kartu per field lalu satu
 * tombol "Simpan" (rata kanan desktop, penuh lebar ponsel) → PATCH `staff.visits.medical-record.update` dengan delapan
 * field. Toast sukses dari flash server; galat 422 di bawah field dan fokus ke field galat pertama.
 */
export function MedicalRecordForm({
    visitId,
    fields,
    medicalRecord,
}: {
    visitId: number;
    fields: MedicalRecordFieldVisibility[];
    medicalRecord: StaffMedicalRecord;
}) {
    const keys = fields.map((field) => field.key);

    return (
        <Form
            {...MedicalRecordController.update.form(visitId)}
            options={{ preserveScroll: true }}
            data-test="medical-record-form"
            className="grid gap-4 md:gap-6"
        >
            {({ processing, errors }) => (
                <>
                    <FocusFirstError
                        errors={errors}
                        processing={processing}
                        fields={keys}
                    />
                    <ul className="grid gap-3 md:gap-4">
                        {fields.map((field) => (
                            <MedicalRecordCard
                                key={field.key}
                                field={field}
                                value={medicalRecord[field.key]}
                                error={errors[field.key]}
                                editable
                            />
                        ))}
                    </ul>
                    <div className="flex md:justify-end">
                        <Button
                            type="submit"
                            disabled={processing}
                            data-test="save-medical-record-button"
                            className={`${CONTROL_SIZE} w-full md:w-auto`}
                        >
                            {processing && <Spinner />}
                            Simpan
                        </Button>
                    </div>
                </>
            )}
        </Form>
    );
}
