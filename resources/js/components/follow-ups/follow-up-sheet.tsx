import { router } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';

import { describedBy } from '@/components/delegations/delegation-form-fields';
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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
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
    const abbreviation = zoneAbbreviation(branchTimezone);

    function submit(event: FormEvent) {
        event.preventDefault();
        const data = { due_on: orNull(dueOn), note: orNull(note) };
        const options = {
            preserveScroll: true,
            onStart: () => {
                setProcessing(true);
                setErrors({});
            },
            // Toast sukses datang dari flash server (`page.flash.toast`, D-188).
            onSuccess: () => onOpenChange(false),
            onError: (received: Errors) => setErrors(received),
            onFinish: () => setProcessing(false),
        };

        if (followUp === null) {
            router.post(store.url(visitId), data, options);
        } else {
            router.patch(update.url(followUp.id), data, options);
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
                {errors.status && (
                    <Alert variant="danger" data-test="follow-up-status-error">
                        <AlertDescription>{errors.status}</AlertDescription>
                    </Alert>
                )}

                <div className="grid gap-2">
                    <Label htmlFor="due_on">Tanggal kontrol (opsional)</Label>
                    {/* Tanpa `min` dan tanpa validasi klien: server penentu (D-190 b). */}
                    <Input
                        id="due_on"
                        type="date"
                        value={dueOn}
                        onChange={(event) => setDueOn(event.target.value)}
                        className="bg-card tabular-nums"
                        {...describedBy(errors, 'due_on', true)}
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
 * "Tanggal kontrol (opsional)" (input date, tanggal lokal cabang) dan "Saran kontrol (opsional)"; tambah = POST
 * `staff.visits.follow-ups.store`, ubah = PATCH `staff.follow-ups.update` {due_on, note}. Galat 422 di bawah field, fokus ke
 * galat pertama; sukses = sheet tertutup + toast server. Isi form dibuang saat tertutup (Radix), jadi membuka lagi selalu bersih.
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
