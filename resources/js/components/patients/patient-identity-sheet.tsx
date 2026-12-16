import { Form } from '@inertiajs/react';
import PatientController from '@/actions/App/Http/Controllers/Staff/PatientController';
import { IdentityFields } from '@/components/family-members/family-member-sheets';
import type { EnumOption } from '@/components/family-members/family-member-sheets';
import {
    FocusFirstError,
    FormSheet,
    SheetActions,
} from '@/components/form-sheet';
import type { StaffPatient } from '@/components/patients/patient-options';

const IDENTITY_FIELDS = ['phone', 'nik', 'birth_date', 'gender', 'address'];

/**
 * Sheet "Ubah identitas {nama}" (domains/01-auth-account/ui.md §3, AUTH-18, D-133 butir 12): PATCH `staff.patients.update` empat field
 * identitas (D-132/D-70) dan Nomor HP anggota keluarga (D-659, D-667), field sama dengan sheet keluarga (`IdentityFields`). Toast sukses dari flash server.
 */
export function PatientIdentitySheet({
    patient,
    open,
    onOpenChange,
    onCloseAutoFocus,
    genders,
}: {
    patient: StaffPatient;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus: (event: Event) => void;
    genders: EnumOption[];
}) {
    return (
        <FormSheet
            open={open}
            onOpenChange={onOpenChange}
            onCloseAutoFocus={onCloseAutoFocus}
            title={`Ubah identitas ${patient.name}`}
            description={`No. RM ${patient.medical_record_number}`}
        >
            <Form
                {...PatientController.update.form(patient.id)}
                options={{ preserveScroll: true, preserveState: true }}
                onSuccess={() => onOpenChange(false)}
                className="flex min-h-0 flex-1 flex-col"
            >
                {({ processing, errors }) => (
                    <>
                        <FocusFirstError
                            errors={errors}
                            processing={processing}
                            fields={IDENTITY_FIELDS}
                        />
                        <div className="flex flex-1 flex-col gap-4 overflow-y-auto px-4 pb-6 md:px-6">
                            <IdentityFields
                                errors={errors}
                                genders={genders}
                                patient={patient}
                                withPhone={
                                    patient.account_user_id !== null &&
                                    patient.relationship_to_account !== 'self'
                                }
                            />
                        </div>
                        <SheetActions
                            processing={processing}
                            saveTestId="save-identity-button"
                            cancelTestId="cancel-identity-button"
                        />
                    </>
                )}
            </Form>
        </FormSheet>
    );
}
