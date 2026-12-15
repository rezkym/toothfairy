import { useState } from 'react';
import type { FormEvent } from 'react';
import { errorProps, FormSheet, SheetActions } from '@/components/form-sheet';
import type { Errors } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import type {
    DraftSchedule,
    ScheduleFields,
} from '@/components/onboarding/onboarding-options';
import {
    SELECT_ITEM,
    SELECT_TRIGGER,
    SessionsUnchangedAlert,
} from '@/components/schedules/practice-fields';
import { QuotaCapacityField } from '@/components/schedules/quota-capacity-field';
import { DAY_NAMES } from '@/components/schedules/schedule-options';
import {
    ActiveField,
    NumberField,
    TimeField,
} from '@/components/schedules/schedule-sheet';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { BranchQuota } from '@/types';

function textOf(value: FormDataEntryValue | null): string {
    return typeof value === 'string' ? value : '';
}

function numberOrNull(value: FormDataEntryValue | null): number | null {
    const text = textOf(value);

    return text === '' ? null : Number(text);
}

/** Nilai form sheet → field baris lokal; kosong tetap kosong agar server yang memvalidasi (D-94 B). */
function readFields(form: HTMLFormElement): ScheduleFields & {
    is_active?: boolean;
} {
    const data = new FormData(form);
    const active = data.get('is_active');

    return {
        day_of_week: numberOrNull(data.get('day_of_week')),
        start_time: textOf(data.get('start_time')),
        end_time: textOf(data.get('end_time')),
        session_duration_minutes: numberOrNull(
            data.get('session_duration_minutes'),
        ),
        default_capacity: numberOrNull(data.get('default_capacity')),
        ...(active === null ? {} : { is_active: active === '1' }),
    };
}

/**
 * Isian Kuota default sheet onboarding: jadwal baru terisi kuota awal cabang penugasan, jadwal tersimpan memakai nilainya sendiri;
 * `max` dan teks bantu = batas maksimal cabang (D-626). State di sini ikut hilang saat sheet tertutup.
 */
function OnboardingCapacityField({
    schedule,
    quota,
    errors,
}: {
    schedule: DraftSchedule | null;
    quota: BranchQuota | undefined;
    errors: Errors;
}) {
    const [capacity, setCapacity] = useState(() => {
        const value = schedule
            ? schedule.default_capacity
            : quota?.initial_capacity;

        return value == null ? '' : String(value);
    });

    return (
        <QuotaCapacityField
            id="default_capacity"
            label="Kuota default"
            value={capacity}
            onChange={setCapacity}
            max={quota?.max_capacity}
            errors={errors}
        />
    );
}

/**
 * Sheet "Tambah jadwal"/"Ubah jadwal" langkah 3 onboarding (D-91 teks, D-94 B): field D-91 tanpa Dokter/Cabang
 * (selalu pasangan assignment, jadi deskripsi "{Dokter} · {Cabang}"), "Aktif" + alert warning hanya di Ubah
 * jadwal tersimpan.
 * "Simpan" hanya mengubah daftar lokal; server menerima perubahan saat "Selesaikan onboarding".
 */
export function OnboardingScheduleSheet({
    schedule,
    practiceLabel,
    quota,
    errors,
    open,
    onOpenChange,
    onCloseAutoFocus,
    onSave,
}: {
    schedule: DraftSchedule | null;
    practiceLabel: string;
    quota: BranchQuota | undefined;
    errors: Errors;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus: (event: Event) => void;
    onSave: (fields: ScheduleFields & { is_active?: boolean }) => void;
}) {
    // Alert & "Aktif" hanya untuk jadwal tersimpan; jadwal baru selalu aktif (bawaan server D-92).
    const saved = schedule?.id !== undefined;
    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        onSave(readFields(event.currentTarget));
        onOpenChange(false);
    };

    return (
        <FormSheet
            open={open}
            onOpenChange={onOpenChange}
            onCloseAutoFocus={onCloseAutoFocus}
            title={schedule ? 'Ubah jadwal' : 'Tambah jadwal'}
            description={practiceLabel}
        >
            <form
                key={schedule?.key ?? 'new'}
                onSubmit={submit}
                noValidate
                className="flex min-h-0 flex-1 flex-col"
            >
                <div className="flex flex-1 flex-col gap-4 overflow-y-auto px-4 pb-6 md:px-6">
                    {saved && <SessionsUnchangedAlert />}

                    <div className="grid gap-2">
                        <Label htmlFor="day_of_week">Hari</Label>
                        <Select
                            name="day_of_week"
                            defaultValue={
                                schedule?.day_of_week
                                    ? String(schedule.day_of_week)
                                    : undefined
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
                                {Object.entries(DAY_NAMES).map(
                                    ([value, name]) => (
                                        <SelectItem
                                            key={value}
                                            value={value}
                                            className={SELECT_ITEM}
                                        >
                                            {name}
                                        </SelectItem>
                                    ),
                                )}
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
                        defaultValue={
                            schedule?.session_duration_minutes ?? undefined
                        }
                        errors={errors}
                    />
                    <OnboardingCapacityField
                        schedule={schedule}
                        quota={quota}
                        errors={errors}
                    />

                    {saved && (
                        <ActiveField
                            initial={schedule?.is_active ?? true}
                            errors={errors}
                        />
                    )}
                </div>

                <SheetActions
                    processing={false}
                    saveTestId="save-schedule-button"
                    cancelTestId="cancel-schedule-button"
                />
            </form>
        </FormSheet>
    );
}
