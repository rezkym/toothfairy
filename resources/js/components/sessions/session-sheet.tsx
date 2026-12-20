import { Form, usePage } from '@inertiajs/react';
import type { useFormContext } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';
import type { RefObject } from 'react';
import SessionController from '@/actions/App/Http/Controllers/Staff/SessionController';
import { DateField } from '@/components/date-field';
import {
    errorProps,
    FocusFirstError,
    focusTrigger,
    FormSheet,
    SheetActions,
} from '@/components/form-sheet';
import type { Errors } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import { AffectedAppointments } from '@/components/sessions/affected-appointments';
import { LateToleranceField } from '@/components/schedules/late-tolerance-field';
import { QuotaCapacityField } from '@/components/schedules/quota-capacity-field';
import {
    PracticeFields,
    practiceLabel,
    SELECT_ITEM,
    SELECT_TRIGGER,
} from '@/components/schedules/practice-fields';
import { TimeField } from '@/components/schedules/schedule-sheet';
import {
    branchOptions,
    isAffected,
    sessionLocalDate,
    sessionLocalTime,
} from '@/components/sessions/session-options';
import type {
    Session,
    SessionDoctor,
    SessionStateOption,
} from '@/components/sessions/session-options';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { whatsappError } from '@/components/whatsapp/whatsapp-send-choice';
import type { WhatsappFields } from '@/components/whatsapp/whatsapp-send-choice';
import { WhatsappSendDialog } from '@/components/whatsapp/whatsapp-send-dialog';
import {
    useSessionWhatsappRecipients,
    type WhatsappSessionChange,
} from '@/hooks/use-whatsapp-recipients';
import { quotaOfBranch } from '@/lib/branch-quota';
import type { BranchQuota } from '@/types';

/** Urut seperti tampilan; dipakai untuk fokus ke field galat pertama (design/04-components/01-buttons-forms.md §5). */
const FIELDS = [
    'doctor_id',
    'branch_id',
    'date',
    'start_time',
    'end_time',
    'capacity',
    'late_after_minutes',
    'state',
];

const SAVE_TEST_ID = 'save-session-button';
const CANCELLED_STATE = 'cancelled';

/** Ref `<Form>` Inertia (`submit`, `getData`); tipenya tidak diekspor paket React, jadi diambil dari `useFormContext`. */
type FormRef = NonNullable<ReturnType<typeof useFormContext<SessionFormData>>>;

/** Isian sheet sesi (nilai dari `getData()`); kunci bebas karena tiap isian bernama. */
type SessionFormData = Record<string, unknown>;

/** Tanggal atau jam berbeda dari nilai tersimpan (lokal cabang): pasien terdampak diberi tahu lewat WhatsApp (D-850). */
function timeChanged(session: Session, data: Record<string, unknown>): boolean {
    const zone = session.branch_timezone;

    return (
        data.date !== sessionLocalDate(session.starts_at, zone) ||
        data.start_time !== sessionLocalTime(session.starts_at, zone) ||
        data.end_time !== sessionLocalTime(session.ends_at, zone)
    );
}

/** Status berubah dari selain Dibatalkan menjadi Dibatalkan: pasien yang ikut batal diberi tahu lewat WhatsApp (D-857). */
function cancelling(session: Session, data: Record<string, unknown>): boolean {
    return data.state === CANCELLED_STATE && session.state !== CANCELLED_STATE;
}

/**
 * Pemberitahuan ubah jam dan batal sesi (domains/03-schedule-sessions/ui.md, domains/09-notifications/ui.md §3.3, D-847, D-850, D-857):
 * Simpan pada sheet Ubah dengan tanggal/jam berubah, atau Status menjadi Dibatalkan, menahan kiriman dan memuat pasien terdampak (tombol Simpan berputar). Tanpa pasien = simpan
 * langsung tanpa field `whatsapp_*` (D-856); ada pasien atau pratinjau gagal = dialog "Beri tahu {N} pasien …". Konfirmasi dialog
 * mengirim form bersama field pilihan; dialog tetap terbuka sampai berhasil, galat `whatsapp_*` tampil di dalamnya.
 */
function useSessionNotify(
    session: Session | null,
    formRef: RefObject<FormRef | null>,
) {
    // `requested` = pratinjau dimuat setelah Simpan; `dialog` = dialog terbuka (tetap terbuka selama "Coba lagi" memuat ulang).
    const [phase, setPhase] = useState<'idle' | 'requested' | 'dialog'>('idle');
    // Jalur yang ditahan: jam dan status bersamaan memakai jalur batal saja (D-857).
    const [change, setChange] = useState<WhatsappSessionChange>('time');
    const [saving, setSaving] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    // Field pilihan untuk kiriman berikutnya; null = Simpan biasa (dicek dulu apakah jam berubah).
    const fieldsRef = useRef<WhatsappFields | null>(null);
    // Galat di luar `whatsapp_*` menutup dialog; fokus lalu tetap di isian bergalat (`FocusFirstError`), bukan kembali ke Simpan.
    const fieldErrorRef = useRef(false);
    const preview = useSessionWhatsappRecipients(
        session !== null && phase !== 'idle' ? session.id : null,
        change,
    );
    const empty = preview.status === 'ready' && preview.recipients.length === 0;

    if (phase === 'requested' && preview.status !== 'loading' && !empty) {
        setPhase('dialog');
    }

    const submitDirect = phase === 'requested' && empty;

    useEffect(() => {
        if (submitDirect) {
            fieldsRef.current = {};
            formRef.current?.submit();
        }
    }, [submitDirect, formRef]);

    return {
        preview,
        change,
        loading: phase === 'requested' && preview.status === 'loading',
        dialogOpen: phase === 'dialog',
        saving,
        errors,
        closeDialog: () => setPhase('idle'),
        onCloseAutoFocus: (event: Event) => {
            if (fieldErrorRef.current) {
                fieldErrorRef.current = false;
                event.preventDefault();

                return;
            }

            focusTrigger(event, SAVE_TEST_ID);
        },
        confirm: (fields: WhatsappFields) => {
            fieldsRef.current = fields;
            formRef.current?.submit();
        },
        formProps: {
            onBefore: () => {
                if (session === null || fieldsRef.current !== null) {
                    return true;
                }

                const data = formRef.current?.getData() ?? {};

                const isCancelling = cancelling(session, data);

                if (!isCancelling && !timeChanged(session, data)) {
                    return true;
                }

                setChange(isCancelling ? 'cancel' : 'time');
                setPhase('requested');

                return false;
            },
            transform: (data: object) =>
                ({ ...data, ...fieldsRef.current }) as WhatsappFields,
            onStart: () => {
                setSaving(true);
                setErrors({});
            },
            onSuccess: () => setPhase('idle'),
            onError: (received: Record<string, string>) => {
                if (whatsappError(received) !== undefined) {
                    setErrors(received);

                    return;
                }

                fieldErrorRef.current = true;
                setPhase('idle');
            },
            onFinish: () => {
                fieldsRef.current = null;
                setSaving(false);
                setPhase((current) =>
                    current === 'requested' ? 'idle' : current,
                );
            },
        },
    };
}

/**
 * Isi sheet sesi. Berdiri sendiri agar state cabang terpilih dan kuota ikut hilang saat sheet tertutup (Radix membuang isinya) dan
 * Kuota selalu mulai dari kuota awal cabang. Kuota berganti ke kuota awal cabang bila pilihan cabang berubah (D-626).
 */
function SessionFields({
    session,
    doctors,
    states,
    defaultDate,
    branchQuotas,
    errors,
}: {
    session: Session | null;
    doctors: SessionDoctor[];
    states: SessionStateOption[];
    defaultDate: string;
    branchQuotas: BranchQuota[];
    errors: Errors;
}) {
    const zone = session?.branch_timezone ?? '';
    const [capacity, setCapacity] = useState(
        session ? String(session.capacity) : '',
    );
    const [branchId, setBranchId] = useState<number | null>(
        session?.branch_id ?? null,
    );
    const [doctorId, setDoctorId] = useState<number | null>(null);
    const quota = quotaOfBranch(branchQuotas, branchId);
    // Zona "hari ini" di kalender: zona cabang sesi (Ubah) atau cabang terpilih (Buat); zona klinik selama belum ada cabang.
    const { clinicTimezone } = usePage().props;
    const dateZone =
        session?.branch_timezone ??
        branchOptions(doctors, null).find((branch) => branch.id === branchId)
            ?.timezone ??
        clinicTimezone;
    const changeBranch = useCallback(
        (next: number | null) => {
            setBranchId(next);
            const nextQuota = quotaOfBranch(branchQuotas, next);

            setCapacity(nextQuota ? String(nextQuota.initial_capacity) : '');
        },
        [branchQuotas],
    );

    return (
        <div className="flex flex-1 flex-col gap-4 overflow-y-auto px-4 pb-6 md:px-6">
            {/* D-104: daftar terdampak baca-saja di atas field (sheet Ubah saja). */}
            {session && isAffected(session) && (
                <AffectedAppointments
                    appointments={session.affected_appointments}
                />
            )}

            {!session && (
                <PracticeFields
                    doctors={doctors}
                    errors={errors}
                    onBranchChange={changeBranch}
                    onDoctorChange={setDoctorId}
                />
            )}

            <div className="grid gap-2">
                <DateField
                    id="date"
                    name="date"
                    label="Tanggal"
                    timeZone={dateZone}
                    defaultValue={
                        session
                            ? sessionLocalDate(session.starts_at, zone)
                            : defaultDate
                    }
                    {...errorProps(errors, 'date')}
                />
                <InputError id="date-error" message={errors.date} />
            </div>

            {/* design/04-components/01-buttons-forms.md §11: field pendek berpasangan boleh dua kolom di desktop. */}
            <div className="grid gap-4 md:grid-cols-2">
                <TimeField
                    id="start_time"
                    label="Jam mulai"
                    defaultValue={
                        session
                            ? sessionLocalTime(session.starts_at, zone)
                            : undefined
                    }
                    errors={errors}
                />
                <TimeField
                    id="end_time"
                    label="Jam selesai"
                    defaultValue={
                        session
                            ? sessionLocalTime(session.ends_at, zone)
                            : undefined
                    }
                    errors={errors}
                />
            </div>

            <QuotaCapacityField
                id="capacity"
                label="Kuota"
                value={capacity}
                onChange={setCapacity}
                max={quota?.max_capacity}
                hint={
                    session
                        ? `${session.filled_capacity} pendaftar memakai kuota.`
                        : undefined
                }
                hintId="capacity-hint"
                errors={errors}
            />

            {!session && (
                <LateToleranceField
                    doctors={doctors}
                    doctorId={doctorId}
                    errors={errors}
                />
            )}

            {session && (
                <div className="grid gap-2">
                    <Label htmlFor="state">Status</Label>
                    <Select name="state" defaultValue={session.state}>
                        <SelectTrigger
                            id="state"
                            className={SELECT_TRIGGER}
                            {...errorProps(errors, 'state')}
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {states.map((state) => (
                                <SelectItem
                                    key={state.value}
                                    value={state.value}
                                    className={SELECT_ITEM}
                                >
                                    {state.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError id="state-error" message={errors.state} />
                </div>
            )}
        </div>
    );
}

/**
 * Sheet "Buat sesi manual"/"Ubah sesi" (design/04-components/05-overlays-feedback.md §2, domains/03-schedule-sessions/ui.md §2, teks D-102 butir 7–8). `session` kosong =
 * POST `staff.sessions.store`; terisi = PATCH `staff.sessions.update` tanpa field dokter/cabang (D-100).
 * Nilai tanggal/jam = lokal cabang. Sheet Ubah menampilkan daftar pendaftar terdampak bila ada (D-104). Setelah sukses, `onSaved` mengembalikan filter aktif (D-102 butir 9).
 */
export function SessionSheet({
    session,
    doctors,
    states,
    defaultDate,
    branchQuotas,
    open,
    onOpenChange,
    onCloseAutoFocus,
    onSaved,
}: {
    session: Session | null;
    doctors: SessionDoctor[];
    states: SessionStateOption[];
    defaultDate: string;
    branchQuotas: BranchQuota[];
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus: (event: Event) => void;
    onSaved: () => void;
}) {
    const form = session
        ? SessionController.update.form(session.id)
        : SessionController.store.form();
    const formRef = useRef<FormRef>(null);
    const notify = useSessionNotify(session, formRef);

    return (
        <FormSheet
            open={open}
            onOpenChange={onOpenChange}
            onCloseAutoFocus={onCloseAutoFocus}
            title={session ? 'Ubah sesi' : 'Buat sesi manual'}
            description={
                session
                    ? practiceLabel(
                          doctors,
                          session.doctor_id,
                          session.branch_id,
                      )
                    : undefined
            }
        >
            <Form
                key={session?.id ?? 'new'}
                ref={formRef}
                {...form}
                noValidate
                options={{ preserveScroll: true, preserveState: true }}
                {...notify.formProps}
                onSuccess={() => {
                    notify.formProps.onSuccess();
                    onOpenChange(false);
                    onSaved();
                }}
                className="flex min-h-0 flex-1 flex-col"
            >
                {({ processing, errors }) => (
                    <>
                        <FocusFirstError
                            errors={errors}
                            processing={processing}
                            fields={FIELDS}
                        />
                        <SessionFields
                            session={session}
                            doctors={doctors}
                            states={states}
                            defaultDate={defaultDate}
                            branchQuotas={branchQuotas}
                            errors={errors}
                        />

                        <SheetActions
                            processing={processing || notify.loading}
                            saveTestId={SAVE_TEST_ID}
                            cancelTestId="cancel-session-button"
                        />
                    </>
                )}
            </Form>

            {/* Di luar `<Form>`: kiriman form dialog tidak boleh merambat (lewat portal React) ke form sheet. */}
            {session !== null && (
                <WhatsappSendDialog
                    target={{
                        kind: 'session',
                        change: notify.change,
                        state: notify.preview,
                    }}
                    open={notify.dialogOpen}
                    onOpenChange={(next) => {
                        if (!next) {
                            notify.closeDialog();
                        }
                    }}
                    onCloseAutoFocus={notify.onCloseAutoFocus}
                    onConfirm={notify.confirm}
                    processing={notify.saving}
                    errors={notify.errors}
                />
            )}
        </FormSheet>
    );
}
