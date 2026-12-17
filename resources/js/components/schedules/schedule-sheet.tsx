import { Form } from '@inertiajs/react';
import { useCallback, useState } from 'react';
import PracticeScheduleController from '@/actions/App/Http/Controllers/Staff/PracticeScheduleController';
import {
    errorProps,
    FocusFirstError,
    FormSheet,
    SheetActions,
} from '@/components/form-sheet';
import type { Errors } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import {
    PracticeFields,
    practiceLabel,
    SELECT_ITEM,
    SELECT_TRIGGER,
    SessionsUnchangedAlert,
} from '@/components/schedules/practice-fields';
import { LateToleranceField } from '@/components/schedules/late-tolerance-field';
import { QuotaCapacityField } from '@/components/schedules/quota-capacity-field';
import { DAY_NAMES } from '@/components/schedules/schedule-options';
import type {
    PracticeSchedule,
    ScheduleDoctor,
} from '@/components/schedules/schedule-options';
import { TimeInput } from '@/components/time-input';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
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
    'day_of_week',
    'start_time',
    'end_time',
    'session_duration_minutes',
    'default_capacity',
    'late_after_minutes',
    'is_active',
];

/**
 * Kotak centang "Aktif" (hanya sheet Ubah, D-91). Radix Checkbox bukan input native, jadi nilainya dikirim
 * lewat input tersembunyi `1`/`0` agar menonaktifkan benar-benar terkirim (pola BranchSheet, D-90 boolean).
 */
export function ActiveField({
    initial,
    errors,
}: {
    initial: boolean;
    errors: Errors;
}) {
    const [checked, setChecked] = useState(initial);

    return (
        <div className="grid gap-2">
            <div className="flex min-h-11 items-center gap-3">
                <Checkbox
                    id="is_active"
                    className="size-5"
                    checked={checked}
                    onCheckedChange={(value) => setChecked(value === true)}
                    {...errorProps(errors, 'is_active')}
                />
                <Label
                    htmlFor="is_active"
                    className="min-h-11 flex-1 text-base"
                >
                    Aktif
                </Label>
                <input
                    type="hidden"
                    name="is_active"
                    value={checked ? '1' : '0'}
                />
            </div>
            <InputError id="is_active-error" message={errors.is_active} />
        </div>
    );
}

export function NumberField({
    id,
    label,
    defaultValue,
    errors,
}: {
    id: string;
    label: string;
    defaultValue?: number;
    errors: Errors;
}) {
    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{label}</Label>
            <Input
                id={id}
                name={id}
                type="number"
                inputMode="numeric"
                defaultValue={defaultValue}
                className="bg-card tabular-nums"
                {...errorProps(errors, id)}
            />
            <InputError id={`${id}-error`} message={errors[id]} />
        </div>
    );
}

export function TimeField({
    id,
    label,
    defaultValue,
    errors,
}: {
    id: string;
    label: string;
    defaultValue?: string;
    errors: Errors;
}) {
    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{label}</Label>
            <TimeInput
                id={id}
                name={id}
                defaultValue={defaultValue}
                className="bg-card tabular-nums"
                {...errorProps(errors, id)}
            />
            <InputError id={`${id}-error`} message={errors[id]} />
        </div>
    );
}

/**
 * Isi sheet jadwal. Berdiri sendiri agar state cabang terpilih dan kuota ikut hilang saat sheet tertutup (Radix membuang isinya);
 * Kuota default mulai dari kuota awal cabang dan berganti bila pilihan cabang berubah (D-626).
 */
function ScheduleFields({
    schedule,
    doctors,
    branchQuotas,
    errors,
}: {
    schedule: PracticeSchedule | null;
    doctors: ScheduleDoctor[];
    branchQuotas: BranchQuota[];
    errors: Errors;
}) {
    const [capacity, setCapacity] = useState(
        schedule ? String(schedule.default_capacity) : '',
    );
    const [branchId, setBranchId] = useState<number | null>(
        schedule?.branch_id ?? null,
    );
    const [doctorId, setDoctorId] = useState<number | null>(null);
    const quota = quotaOfBranch(branchQuotas, branchId);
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
            {schedule ? (
                <SessionsUnchangedAlert />
            ) : (
                <PracticeFields
                    doctors={doctors}
                    errors={errors}
                    onBranchChange={changeBranch}
                    onDoctorChange={setDoctorId}
                />
            )}

            <div className="grid gap-2">
                <Label htmlFor="day_of_week">Hari</Label>
                <Select
                    name="day_of_week"
                    defaultValue={
                        schedule ? String(schedule.day_of_week) : undefined
                    }
                >
                    <SelectTrigger
                        id="day_of_week"
                        className={SELECT_TRIGGER}
                        {...errorProps(errors, 'day_of_week')}
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        {Object.entries(DAY_NAMES).map(([value, name]) => (
                            <SelectItem
                                key={value}
                                value={value}
                                className={SELECT_ITEM}
                            >
                                {name}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                <InputError
                    id="day_of_week-error"
                    message={errors.day_of_week}
                />
            </div>

            {/* design/04-components/01-buttons-forms.md §11: field pendek berpasangan boleh dua kolom di desktop. */}
            <div className="grid gap-4 md:grid-cols-2">
                <TimeField
                    id="start_time"
                    label="Jam mulai"
                    defaultValue={schedule?.start_time}
                    errors={errors}
                />
                <TimeField
                    id="end_time"
                    label="Jam selesai"
                    defaultValue={schedule?.end_time}
                    errors={errors}
                />
            </div>

            <NumberField
                id="session_duration_minutes"
                label="Durasi sesi (menit)"
                defaultValue={schedule?.session_duration_minutes}
                errors={errors}
            />
            <QuotaCapacityField
                id="default_capacity"
                label="Kuota default"
                value={capacity}
                onChange={setCapacity}
                max={quota?.max_capacity}
                errors={errors}
            />

            {!schedule && (
                <LateToleranceField
                    doctors={doctors}
                    doctorId={doctorId}
                    errors={errors}
                />
            )}

            {schedule && (
                <ActiveField initial={schedule.is_active} errors={errors} />
            )}
        </div>
    );
}

/**
 * Sheet "Tambah jadwal"/"Ubah jadwal" (design/04-components/05-overlays-feedback.md §2, teks D-91). `schedule` kosong = POST
 * `staff.schedules.store`; terisi = PATCH `staff.schedules.update` tanpa field dokter/cabang (D-90).
 */
export function ScheduleSheet({
    schedule,
    doctors,
    branchQuotas,
    open,
    onOpenChange,
    onCloseAutoFocus,
}: {
    schedule: PracticeSchedule | null;
    doctors: ScheduleDoctor[];
    branchQuotas: BranchQuota[];
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus: (event: Event) => void;
}) {
    const form = schedule
        ? PracticeScheduleController.update.form(schedule.id)
        : PracticeScheduleController.store.form();

    return (
        <FormSheet
            open={open}
            onOpenChange={onOpenChange}
            onCloseAutoFocus={onCloseAutoFocus}
            title={schedule ? 'Ubah jadwal' : 'Tambah jadwal'}
            description={
                schedule
                    ? practiceLabel(
                          doctors,
                          schedule.doctor_id,
                          schedule.branch_id,
                      )
                    : undefined
            }
        >
            <Form
                key={schedule?.id ?? 'new'}
                {...form}
                noValidate
                options={{ preserveScroll: true, preserveState: true }}
                onSuccess={() => onOpenChange(false)}
                className="flex min-h-0 flex-1 flex-col"
            >
                {({ processing, errors }) => (
                    <>
                        <FocusFirstError
                            errors={errors}
                            processing={processing}
                            fields={FIELDS}
                        />
                        <ScheduleFields
                            schedule={schedule}
                            doctors={doctors}
                            branchQuotas={branchQuotas}
                            errors={errors}
                        />

                        <SheetActions
                            processing={processing}
                            saveTestId="save-schedule-button"
                            cancelTestId="cancel-schedule-button"
                        />
                    </>
                )}
            </Form>
        </FormSheet>
    );
}
