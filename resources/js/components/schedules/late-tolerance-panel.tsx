import { Form, usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import DoctorSettingController from '@/actions/App/Http/Controllers/Staff/DoctorSettingController';
import InputError from '@/components/input-error';
import {
    lateToleranceChangeText,
    lateToleranceCurrentText,
} from '@/components/schedules/schedule-options';
import type { ScheduleDoctor } from '@/components/schedules/schedule-options';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/** Fokus pindah ke field yang galat setelah submit gagal (design/04-components/01-buttons-forms.md §5); id field unik per dokter. */
function FocusOnError({
    fieldId,
    hasError,
    processing,
}: {
    fieldId: string;
    hasError: boolean;
    processing: boolean;
}) {
    useEffect(() => {
        if (!processing && hasError) {
            document.getElementById(fieldId)?.focus();
        }
    }, [fieldId, hasError, processing]);

    return null;
}

/**
 * Isi tab "Toleransi keterlambatan" (domains/03-schedule-sessions/ui.md §2, teks & pola D-96, domains/03-schedule-sessions/spec.md §Toleransi pasien terlambat): satu blok per dokter
 * berisi nilai aktif, pengubah terakhir (hanya bila ada riwayat), dan form ke PATCH
 * `staff.doctors.late-tolerance.update` (D-85). Tanggal di zona klinik karena toleransi melekat pada dokter.
 */
export function LateTolerancePanel({ doctors }: { doctors: ScheduleDoctor[] }) {
    const { clinicTimezone } = usePage().props;

    return (
        <section className="space-y-6">
            {doctors.map((doctor) => {
                const fieldId = `late_after_minutes_${doctor.id}`;
                const errorId = `${fieldId}-error`;
                const noteId = `${fieldId}-note`;
                const change = doctor.late_tolerance_last_change;

                return (
                    <section
                        key={doctor.id}
                        data-test={`late-tolerance-${doctor.id}`}
                        className="space-y-3 border-b border-rule pb-6 last:border-b-0"
                    >
                        <h2 className="text-lg font-semibold break-words">
                            {doctor.display_name}
                        </h2>
                        <div className="space-y-1 text-sm">
                            <p
                                data-test={`late-tolerance-${doctor.id}-current`}
                            >
                                {lateToleranceCurrentText(
                                    doctor.late_after_minutes,
                                )}
                            </p>
                            {change && (
                                <p
                                    data-test={`late-tolerance-${doctor.id}-last-change`}
                                    className="break-words text-muted-foreground"
                                >
                                    {lateToleranceChangeText(
                                        change,
                                        clinicTimezone,
                                    )}
                                </p>
                            )}
                        </div>

                        <Form
                            {...DoctorSettingController.update.form(doctor.id)}
                            options={{
                                preserveScroll: true,
                                preserveState: true,
                            }}
                            className="grid gap-4 md:max-w-xs"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <FocusOnError
                                        fieldId={fieldId}
                                        hasError={Boolean(
                                            errors.late_after_minutes,
                                        )}
                                        processing={processing}
                                    />
                                    <div className="grid gap-2">
                                        <Label htmlFor={fieldId}>
                                            Toleransi keterlambatan (menit)
                                        </Label>
                                        <Input
                                            id={fieldId}
                                            name="late_after_minutes"
                                            type="number"
                                            inputMode="numeric"
                                            defaultValue={
                                                doctor.late_after_minutes ?? ''
                                            }
                                            className="bg-card tabular-nums"
                                            aria-invalid={
                                                errors.late_after_minutes
                                                    ? true
                                                    : undefined
                                            }
                                            aria-describedby={
                                                [
                                                    doctor.late_tolerance_applies_to_other_branches
                                                        ? noteId
                                                        : null,
                                                    errors.late_after_minutes
                                                        ? errorId
                                                        : null,
                                                ]
                                                    .filter(Boolean)
                                                    .join(' ') || undefined
                                            }
                                        />
                                        {doctor.late_tolerance_applies_to_other_branches && (
                                            <p
                                                id={noteId}
                                                className="text-sm text-muted-foreground"
                                            >
                                                Toleransi keterlambatan berlaku
                                                di semua cabang tempat dokter
                                                ini praktik.
                                            </p>
                                        )}
                                        <InputError
                                            id={errorId}
                                            message={errors.late_after_minutes}
                                        />
                                    </div>
                                    <Button
                                        type="submit"
                                        disabled={processing}
                                        data-test={`save-late-tolerance-${doctor.id}`}
                                        className="h-11 w-full md:h-10 md:w-auto md:justify-self-start"
                                    >
                                        Simpan
                                    </Button>
                                </>
                            )}
                        </Form>
                    </section>
                );
            })}
        </section>
    );
}
