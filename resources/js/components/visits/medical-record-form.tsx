import { Form } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { FormEvent, ReactNode } from 'react';

import MedicalRecordController from '@/actions/App/Http/Controllers/Staff/MedicalRecordController';
import { ClinicalVersionAlert } from '@/components/clinical-version-alert';
import { FocusFirstError } from '@/components/form-sheet';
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
import {
    reloadVisitPage,
    savedVersion,
    UNCERTAIN_SAVE_TEXT,
} from '@/lib/clinical-version';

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
 * Form simpan langsung yang memegang versi catatan (domains/06-clinical-records/spec.md §4.18, D-985). Versi diambil saat
 * form dipasang, dari render yang sama dengan isian bawaannya, lalu hanya diganti oleh `saved_version` simpanan sendiri.
 */
function SaveForm({
    visitId,
    initialVersion,
    fieldKeys,
    onInput,
    cards,
    actions,
}: {
    visitId: number;
    initialVersion: number;
    fieldKeys: string[];
    onInput: () => void;
    cards: (errors: Record<string, string>) => ReactNode;
    actions: (save: ReactNode, versionProblem: string | undefined) => ReactNode;
}) {
    const version = useRef(initialVersion);
    const [isUncertain, setUncertain] = useState(false);

    return (
        <Form
            {...MedicalRecordController.update.form(visitId)}
            options={{ preserveScroll: true }}
            transform={(data) => ({ ...data, base_version: version.current })}
            onStart={() => setUncertain(false)}
            onSuccess={(page) => {
                const saved = savedVersion(page, {
                    kind: 'medical_record',
                    visit_id: visitId,
                    tooth_number: null,
                    follow_up_id: null,
                });

                if (saved === null) {
                    setUncertain(true);
                } else {
                    version.current = saved;
                }
            }}
            data-test="medical-record-form"
            className="grid gap-4 md:gap-6"
            onInput={onInput}
        >
            {({ processing, errors }) => (
                <>
                    <FocusFirstError
                        errors={errors}
                        processing={processing}
                        fields={fieldKeys}
                    />
                    {cards(errors)}
                    {actions(
                        <Button
                            type="submit"
                            disabled={processing}
                            data-test="save-medical-record-button"
                            className={BUTTON_WIDTH}
                        >
                            {processing && <Spinner />}
                            Simpan
                        </Button>,
                        errors.base_version ??
                            (isUncertain ? UNCERTAIN_SAVE_TEXT : undefined),
                    )}
                </>
            )}
        </Form>
    );
}

/**
 * Form tab Pemeriksaan (domains/06-clinical-records/ui.md §2.1, design/04-components/01-buttons-forms.md §11): satu kartu per field lalu tombol aksi (rata kanan desktop, penuh
 * lebar ponsel).
 * - `canSave` (dokter/asisten berdelegasi, D-165/D-168/D-169): PATCH `staff.visits.medical-record.update` lewat "Simpan"
 *   (utama); galat 422 di bawah field + fokus ke field galat pertama; toast dari flash server.
 * - `canRequestChange` (asisten, D-175/D-176 f, D-177): "Ajukan perubahan" → dialog alasan berisi field yang berubah. Tanpa
 *   hak simpan tombol ini menjadi tombol utama; dengan hak simpan ia tombol outline sekunder (D-177 a2). Tanpa perubahan →
 *   alert danger teks lang "Tidak ada perubahan catatan medis yang diajukan." tanpa dialog. Sukses → form dipasang ulang
 *   dari catatan aktif terbaru (perubahan baru berlaku setelah disetujui dokter).
 * - Simpanan yang ditolak karena versinya lama, atau belum pasti tersimpan, memberi pesan dengan "Muat ulang" di atas
 *   tombol; isian tetap ada (D-985).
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
    // Naik sesudah "Ajukan perubahan" berhasil: form dipasang ulang, sehingga isi dan versinya sama-sama terbaru.
    const [revision, setRevision] = useState(0);
    const [changes, setChanges] = useState<MedicalRecordChanges | null>(null);
    const [dialogOpen, setDialogOpen] = useState(false);
    const [noChanges, setNoChanges] = useState(false);

    // Alert "tidak ada perubahan" hilang begitu isian diubah lagi.
    const clearNoChanges = () => setNoChanges(false);

    function startRequest(form: HTMLFormElement | null) {
        if (form === null) {
            return;
        }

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
            className={BUTTON_WIDTH}
            onClick={
                primary
                    ? undefined
                    : (event) => startRequest(event.currentTarget.form)
            }
        >
            Ajukan perubahan
        </Button>
    );

    const actions = (save: ReactNode, versionProblem?: string) => (
        <div className="grid gap-3">
            {noChanges && (
                <Alert variant="danger" data-test="request-change-empty">
                    <AlertDescription>
                        Tidak ada perubahan catatan medis yang diajukan.
                    </AlertDescription>
                </Alert>
            )}
            {versionProblem !== undefined && (
                <ClinicalVersionAlert
                    data-test="medical-record-conflict"
                    messages={[versionProblem]}
                    onReload={reloadVisitPage}
                />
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
                <SaveForm
                    key={revision}
                    visitId={visitId}
                    initialVersion={medicalRecord.version ?? 0}
                    fieldKeys={keys}
                    onInput={clearNoChanges}
                    cards={cards}
                    actions={actions}
                />
            ) : (
                <form
                    key={revision}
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
                    onSubmitted={() => setRevision((current) => current + 1)}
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
