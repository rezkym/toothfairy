import { Form } from '@inertiajs/react';
import SessionController from '@/actions/App/Http/Controllers/Staff/SessionController';
import {
    errorProps,
    FocusFirstError,
    FormSheet,
    SheetActions,
} from '@/components/form-sheet';
import type { Errors } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import { AffectedAppointments } from '@/components/sessions/affected-appointments';
import {
    PracticeFields,
    practiceLabel,
    SELECT_ITEM,
    SELECT_TRIGGER,
} from '@/components/schedules/practice-fields';
import { TimeField } from '@/components/schedules/schedule-sheet';
import {
    isAffected,
    sessionLocalDate,
    sessionLocalTime,
} from '@/components/sessions/session-options';
import type {
    Session,
    SessionDoctor,
    SessionStateOption,
} from '@/components/sessions/session-options';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

/** Urut seperti tampilan; dipakai untuk fokus ke field galat pertama (design/04-components/01-buttons-forms.md §5). */
const FIELDS = [
    'doctor_id',
    'branch_id',
    'date',
    'start_time',
    'end_time',
    'capacity',
    'state',
];

/** "Kuota" + teks bantu jumlah pemakai kuota di sheet Ubah (D-102 butir 8); galat SCHED-09 di bawah field. */
function CapacityField({
    defaultValue,
    filled,
    errors,
}: {
    defaultValue: number;
    filled?: number;
    errors: Errors;
}) {
    const describedBy = [
        filled !== undefined && 'capacity-hint',
        errors.capacity && 'capacity-error',
    ]
        .filter(Boolean)
        .join(' ');

    return (
        <div className="grid gap-2">
            <Label htmlFor="capacity">Kuota</Label>
            <Input
                id="capacity"
                name="capacity"
                type="number"
                inputMode="numeric"
                defaultValue={defaultValue}
                className="bg-card tabular-nums"
                aria-invalid={errors.capacity ? true : undefined}
                aria-describedby={describedBy || undefined}
            />
            {filled !== undefined && (
                <p
                    id="capacity-hint"
                    className="text-sm text-muted-foreground tabular-nums"
                >
                    {`${filled} pendaftar memakai kuota.`}
                </p>
            )}
            <InputError id="capacity-error" message={errors.capacity} />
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
    defaultCapacity,
    open,
    onOpenChange,
    onCloseAutoFocus,
    onSaved,
}: {
    session: Session | null;
    doctors: SessionDoctor[];
    states: SessionStateOption[];
    defaultDate: string;
    defaultCapacity: number;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus: (event: Event) => void;
    onSaved: () => void;
}) {
    const form = session
        ? SessionController.update.form(session.id)
        : SessionController.store.form();
    const zone = session?.branch_timezone ?? '';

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
                                />
                            )}

                            <div className="grid gap-2">
                                <Label htmlFor="date">Tanggal</Label>
                                <Input
                                    id="date"
                                    name="date"
                                    type="date"
                                    defaultValue={
                                        session
                                            ? sessionLocalDate(
                                                  session.starts_at,
                                                  zone,
                                              )
                                            : defaultDate
                                    }
                                    className="bg-card tabular-nums"
                                    {...errorProps(errors, 'date')}
                                />
                                <InputError
                                    id="date-error"
                                    message={errors.date}
                                />
                            </div>

                            {/* design/04-components/01-buttons-forms.md §11: field pendek berpasangan boleh dua kolom di desktop. */}
                            <div className="grid gap-4 md:grid-cols-2">
                                <TimeField
                                    id="start_time"
                                    label="Jam mulai"
                                    defaultValue={
                                        session
                                            ? sessionLocalTime(
                                                  session.starts_at,
                                                  zone,
                                              )
                                            : undefined
                                    }
                                    errors={errors}
                                />
                                <TimeField
                                    id="end_time"
                                    label="Jam selesai"
                                    defaultValue={
                                        session
                                            ? sessionLocalTime(
                                                  session.ends_at,
                                                  zone,
                                              )
                                            : undefined
                                    }
                                    errors={errors}
                                />
                            </div>

                            <CapacityField
                                defaultValue={
                                    session?.capacity ?? defaultCapacity
                                }
                                filled={session?.filled_capacity}
                                errors={errors}
                            />

                            {session && (
                                <div className="grid gap-2">
                                    <Label htmlFor="state">Status</Label>
                                    <Select
                                        name="state"
                                        defaultValue={session.state}
                                    >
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
                                    <InputError
                                        id="state-error"
                                        message={errors.state}
                                    />
                                </div>
                            )}
                        </div>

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
