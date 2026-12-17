import { Form, usePage } from '@inertiajs/react';
import { useCallback, useState } from 'react';
import SessionController from '@/actions/App/Http/Controllers/Staff/SessionController';
import { DateField } from '@/components/date-field';
import {
    errorProps,
    FocusFirstError,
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
                {...form}
                noValidate
                options={{ preserveScroll: true, preserveState: true }}
                onSuccess={() => {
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
                            processing={processing}
                            saveTestId="save-session-button"
                            cancelTestId="cancel-session-button"
                        />
                    </>
                )}
            </Form>
        </FormSheet>
    );
}
