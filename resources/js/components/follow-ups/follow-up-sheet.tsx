import { router } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';

import { ClinicalVersionAlert } from '@/components/clinical-version-alert';
import { DateField } from '@/components/date-field';
import { isFollowUpSaved } from '@/components/follow-ups/follow-up';
import type { StaffFollowUp } from '@/components/follow-ups/follow-up';
import {
    errorProps,
    FocusFirstError,
    FormSheet,
    SheetActions,
} from '@/components/form-sheet';
import type { Errors } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { reloadVisitPage, UNCERTAIN_SAVE_TEXT } from '@/lib/clinical-version';
import { zoneAbbreviation } from '@/lib/format-date';
import { update } from '@/routes/staff/follow-ups';
import { store } from '@/routes/staff/visits/follow-ups';

/** `id` elemen sekaligus kunci galat, urut tampilan (design/04-components/01-buttons-forms.md §5: fokus ke galat pertama). */
const FIELDS = ['due_on', 'note'];

/** Isian kosong dikirim `null` (D-188: `null`/kosong = tanpa nilai). */
const orNull = (value: string) => (value === '' ? null : value);

function FollowUpForm({
    visitId,
    branchTimezone,
    followUp,
    onOpenChange,
}: {
    visitId: number;
    branchTimezone: string;
    followUp: StaffFollowUp | null;
    onOpenChange: (open: boolean) => void;
}) {
    const [dueOn, setDueOn] = useState(followUp?.due_on ?? '');
    const [note, setNote] = useState(followUp?.note ?? '');
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Errors>({});
    const [isUncertain, setUncertain] = useState(false);
    const versionProblem =
        errors.base_version ?? (isUncertain ? UNCERTAIN_SAVE_TEXT : undefined);
    const abbreviation = zoneAbbreviation(branchTimezone);

    function submit(event: FormEvent) {
        event.preventDefault();
        const data = { due_on: orNull(dueOn), note: orNull(note) };
        const options = {
            preserveScroll: true,
            onStart: () => {
                setProcessing(true);
                setErrors({});
                setUncertain(false);
            },
            onError: (received: Errors) => setErrors(received),
            onFinish: () => setProcessing(false),
        };

        // Toast sukses datang dari flash server (`page.flash.toast`, D-188). Ubahan hanya menutup sheet bila versinya
        // ikut datang; `followUp` adalah salinan baris saat sheet dibuka, jadi versinya tidak ikut props baru (D-985).
        if (followUp === null) {
            router.post(store.url(visitId), data, {
                ...options,
                onSuccess: () => onOpenChange(false),
            });
        } else {
            router.patch(
                update.url(followUp.id),
                { ...data, base_version: followUp.version },
                {
                    ...options,
                    onSuccess: (page) => {
                        if (isFollowUpSaved(page, visitId, followUp.id)) {
                            onOpenChange(false);
                        } else {
                            setUncertain(true);
                        }
                    },
                },
            );
        }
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
                {/* Status final (D-188, 422 key `status`) tidak punya field: tampil sebagai alert di form. */}
                {versionProblem !== undefined && (
                    <ClinicalVersionAlert
                        data-test="follow-up-status-error"
                        messages={[versionProblem]}
                        onReload={reloadVisitPage}
                    />
                )}
                {errors.status && (
                    <Alert variant="danger" data-test="follow-up-status-error">
                        <AlertDescription>{errors.status}</AlertDescription>
                    </Alert>
                )}

                <div className="grid gap-2">
                    {/* Tanpa `min` dan tanpa validasi klien: server penentu (D-190 b). */}
                    <DateField
                        id="due_on"
                        label="Tanggal kontrol (opsional)"
                        timeZone={branchTimezone}
                        value={dueOn}
                        onChange={setDueOn}
                        optional
                        {...errorProps(errors, 'due_on', 'due_on-help')}
                    />
                    <p
                        id="due_on-help"
                        className="text-sm text-muted-foreground"
                    >
                        {abbreviation
                            ? `Isi tanggal kontrol, saran kontrol, atau keduanya. Tanggal mengikuti waktu setempat cabang (${abbreviation}).`
                            : 'Isi tanggal kontrol, saran kontrol, atau keduanya. Tanggal mengikuti waktu setempat cabang.'}
                    </p>
                    <InputError id="due_on-error" message={errors.due_on} />
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="note">Saran kontrol (opsional)</Label>
                    <Textarea
                        id="note"
                        value={note}
                        onChange={(event) => setNote(event.target.value)}
                        {...errorProps(errors, 'note')}
                    />
                    <InputError id="note-error" message={errors.note} />
                </div>
            </div>
            <SheetActions
                processing={processing}
                saveTestId="save-follow-up-button"
                cancelTestId="cancel-follow-up-button"
            />
        </form>
    );
}

/**
 * Sheet tambah/ubah jadwal kontrol (design/04-components/05-overlays-feedback.md §2, D-188, D-190 b/d): judul "Tambah/Ubah jadwal kontrol {nama}", field
 * "Tanggal kontrol (opsional)" (isian tanggal berkalender, tanggal lokal cabang) dan "Saran kontrol (opsional)"; tambah = POST
 * `staff.visits.follow-ups.store`, ubah = PATCH `staff.follow-ups.update` {due_on, note}. Galat 422 di bawah field, fokus ke
 * galat pertama; sukses = sheet tertutup + toast server. Ubahan yang ditolak karena versinya lama atau belum pasti
 * tersimpan membiarkan sheet terbuka dengan pesan dan "Muat ulang" (D-985). Isi form dibuang saat tertutup (Radix), jadi membuka lagi selalu bersih.
 */
export function FollowUpSheet({
    visitId,
    patientName,
    branchTimezone,
    followUp,
    open,
    onOpenChange,
    onCloseAutoFocus,
}: {
    visitId: number;
    patientName: string;
    branchTimezone: string;
    followUp: StaffFollowUp | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus: (event: Event) => void;
}) {
    return (
        <FormSheet
            open={open}
            onOpenChange={onOpenChange}
            onCloseAutoFocus={onCloseAutoFocus}
            title={
                followUp === null
                    ? `Tambah jadwal kontrol ${patientName}`
                    : `Ubah jadwal kontrol ${patientName}`
            }
        >
            <FollowUpForm
                key={followUp?.id ?? 'new'}
                visitId={visitId}
                branchTimezone={branchTimezone}
                followUp={followUp}
                onOpenChange={onOpenChange}
            />
        </FormSheet>
    );
}
