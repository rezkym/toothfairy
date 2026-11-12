import { Form } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { FormEvent, ReactNode } from 'react';

import MedicalRecordController from '@/actions/App/Http/Controllers/Staff/MedicalRecordController';
import { CONTROL_SIZE, FocusFirstError } from '@/components/form-sheet';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { MedicalRecordCard } from '@/components/visits/medical-record-card';
import { RequestChangeDialog } from '@/components/visits/request-change-dialog';
import type {
    MedicalRecordChanges,
    MedicalRecordFieldVisibility,
    StaffMedicalRecord,
} from '@/components/visits/staff-visit';

const BUTTON_WIDTH = 'w-full md:w-auto';

/**
 * Field yang nilainya berbeda dari catatan aktif saat halaman dibuka (D-177 a1): hanya field itu yang diajukan, agar
 * perubahan dokter di antara waktu buka halaman tidak ikut "dikembalikan".
 */
function collectChanges(
    form: HTMLFormElement,
    fields: MedicalRecordFieldVisibility[],
    medicalRecord: StaffMedicalRecord,
): MedicalRecordChanges {
    const data = new FormData(form);
    // Isian textarea selalu string; nilai lain (File) tidak mungkin, dianggap kosong.
    const valueOf = (key: string): string => {
        const value = data.get(key);

        return typeof value === 'string' ? value : '';
    };
    const changed = fields.filter(
        (field) => valueOf(field.key) !== (medicalRecord[field.key] ?? ''),
    );

    return {
        fields: changed.map(({ key, label }) => ({ key, label })),
        proposedValues: Object.fromEntries(
            changed.map((field) => [field.key, valueOf(field.key)]),
        ),
    };
}

/**
 * Form tab Pemeriksaan (design/06 §4, design/04 §2.2): satu kartu per field lalu tombol aksi (rata kanan desktop, penuh
 * lebar ponsel).
 * - `canSave` (dokter/asisten berdelegasi, D-165/D-168/D-169): PATCH `staff.visits.medical-record.update` lewat "Simpan"
 *   (utama); galat 422 di bawah field + fokus ke field galat pertama; toast dari flash server.
 * - `canRequestChange` (asisten, D-175/D-176 f, D-177): "Ajukan perubahan" → dialog alasan berisi field yang berubah. Tanpa
 *   hak simpan tombol ini menjadi tombol utama; dengan hak simpan ia tombol outline sekunder (D-177 a2). Tanpa perubahan →
 *   alert danger teks lang "Tidak ada perubahan catatan medis yang diajukan." tanpa dialog. Sukses → form kembali ke
 *   catatan aktif (perubahan baru berlaku setelah disetujui dokter).
 */
export function MedicalRecordForm({
    visitId,
    patientName,
    fields,
    medicalRecord,
    canSave,
    canRequestChange,
}: {
    visitId: number;
    patientName: string;
    fields: MedicalRecordFieldVisibility[];
    medicalRecord: StaffMedicalRecord;
    canSave: boolean;
    canRequestChange: boolean;
}) {
    const keys = fields.map((field) => field.key);
    const formRef = useRef<HTMLFormElement | null>(null);
    const [changes, setChanges] = useState<MedicalRecordChanges | null>(null);
    const [dialogOpen, setDialogOpen] = useState(false);
    const [noChanges, setNoChanges] = useState(false);

    // Alert "tidak ada perubahan" hilang begitu isian diubah lagi.
    const clearNoChanges = () => setNoChanges(false);

    function startRequest(form: HTMLFormElement | null) {
        if (form === null) {
            return;
        }

        formRef.current = form;
        const collected = collectChanges(form, fields, medicalRecord);
        const hasChanges = collected.fields.length > 0;
        setNoChanges(!hasChanges);

        if (hasChanges) {
            setChanges(collected);
            setDialogOpen(true);
        }
    }

    const cards = (errors: Record<string, string>) => (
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
    );

    const requestButton = (primary: boolean): ReactNode => (
        <Button
            type={primary ? 'submit' : 'button'}
            variant={primary ? 'default' : 'outline'}
            data-test="request-change-button"
            className={`${CONTROL_SIZE} ${BUTTON_WIDTH}`}
            onClick={
                primary
                    ? undefined
                    : (event) => startRequest(event.currentTarget.form)
            }
        >
            Ajukan perubahan
        </Button>
    );

    const actions = (save: ReactNode) => (
        <div className="grid gap-3">
            {noChanges && (
                <Alert variant="danger" data-test="request-change-empty">
                    <AlertDescription>
                        Tidak ada perubahan catatan medis yang diajukan.
                    </AlertDescription>
                </Alert>
            )}
            <div className="flex flex-col gap-2 md:flex-row-reverse md:justify-start">
                {save}
                {canRequestChange && requestButton(!canSave)}
            </div>
        </div>
    );

    return (
        <>
            {canSave ? (
                <Form
                    {...MedicalRecordController.update.form(visitId)}
                    options={{ preserveScroll: true }}
                    data-test="medical-record-form"
                    className="grid gap-4 md:gap-6"
                    onInput={clearNoChanges}
                >
                    {({ processing, errors }) => (
                        <>
                            <FocusFirstError
                                errors={errors}
                                processing={processing}
                                fields={keys}
                            />
                            {cards(errors)}
                            {actions(
                                <Button
                                    type="submit"
                                    disabled={processing}
                                    data-test="save-medical-record-button"
                                    className={`${CONTROL_SIZE} ${BUTTON_WIDTH}`}
                                >
                                    {processing && <Spinner />}
                                    Simpan
                                </Button>,
                            )}
                        </>
                    )}
                </Form>
            ) : (
                <form
                    data-test="medical-record-form"
                    noValidate
                    className="grid gap-4 md:gap-6"
                    onInput={clearNoChanges}
                    onSubmit={(event: FormEvent<HTMLFormElement>) => {
                        event.preventDefault();
                        startRequest(event.currentTarget);
                    }}
                >
                    {cards({})}
                    {actions(null)}
                </form>
            )}

            {canRequestChange && (
                <RequestChangeDialog
                    visitId={visitId}
                    patientName={patientName}
                    changes={changes}
                    open={dialogOpen}
                    onOpenChange={setDialogOpen}
                    onSubmitted={() => formRef.current?.reset()}
                    onCloseAutoFocus={(event) => {
                        event.preventDefault();
                        document
                            .querySelector<HTMLElement>(
                                '[data-test="request-change-button"]',
                            )
                            ?.focus();
                    }}
                />
            )}
        </>
    );
}
