import { Form, usePage } from '@inertiajs/react';
import PracticeScheduleController from '@/actions/App/Http/Controllers/Staff/PracticeScheduleController';
import { DateField } from '@/components/date-field';
import {
    errorProps,
    FocusFirstError,
    FormSheet,
    SheetActions,
} from '@/components/form-sheet';
import InputError from '@/components/input-error';
import {
    PracticeFields,
    practiceLabel,
    SessionsUnchangedAlert,
} from '@/components/schedules/practice-fields';
import type {
    ScheduleDoctor,
    ScheduleException,
} from '@/components/schedules/schedule-options';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/** Teks bantuan field (design/04-components/01-buttons-forms.md §3), pola `tooth-condition-sheet.tsx`. */
const HELP = 'text-sm text-muted-foreground';

const FIELDS = ['doctor_id', 'branch_id', 'date', 'reason'];

/**
 * Sheet "Tambah pengecualian"/"Ubah pengecualian" (design/04-components/05-overlays-feedback.md §2, teks D-91), selalu dengan alert warning
 * domains/03-schedule-sessions/ui.md §2. `exception` kosong = POST `staff.schedule-exceptions.store`; terisi = PATCH
 * `staff.schedule-exceptions.update` hanya tanggal/alasan (D-90). `onSuccess` dipanggil setelah sheet tertutup.
 */
export function ExceptionSheet({
    exception,
    doctors,
    open,
    onOpenChange,
    onCloseAutoFocus,
    onSuccess,
}: {
    exception: ScheduleException | null;
    doctors: ScheduleDoctor[];
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus: (event: Event) => void;
    onSuccess: () => void;
}) {
    // Cabang dipilih di dalam sheet ini, jadi "hari ini" di kalender memakai zona klinik; server tetap menentukan tanggal yang sah.
    const { clinicTimezone } = usePage().props;
    const form = exception
        ? PracticeScheduleController.updateException.form(exception.id)
        : PracticeScheduleController.storeException.form();

    return (
        <FormSheet
            open={open}
            onOpenChange={onOpenChange}
            onCloseAutoFocus={onCloseAutoFocus}
            title={exception ? 'Ubah pengecualian' : 'Tambah pengecualian'}
            description={
                exception
                    ? practiceLabel(
                          doctors,
                          exception.doctor_id,
                          exception.branch_id,
                      )
                    : undefined
            }
        >
            <Form
                key={exception?.id ?? 'new'}
                {...form}
                options={{ preserveScroll: true, preserveState: true }}
                onSuccess={() => {
                    onOpenChange(false);
                    onSuccess();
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
                            <SessionsUnchangedAlert />

                            {!exception && (
                                <PracticeFields
                                    doctors={doctors}
                                    errors={errors}
                                />
                            )}

                            <div className="grid gap-2">
                                <DateField
                                    id="date"
                                    name="date"
                                    label="Tanggal"
                                    timeZone={clinicTimezone}
                                    defaultValue={exception?.date}
                                    {...errorProps(errors, 'date')}
                                />
                                <InputError
                                    id="date-error"
                                    message={errors.date}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="reason">
                                    Alasan{' '}
                                    <span className="font-normal text-muted-foreground">
                                        (opsional)
                                    </span>
                                </Label>
                                <Input
                                    id="reason"
                                    name="reason"
                                    autoComplete="off"
                                    defaultValue={exception?.reason ?? ''}
                                    className="bg-card"
                                    {...errorProps(
                                        errors,
                                        'reason',
                                        'reason-hint',
                                    )}
                                />
                                {/* D-220 (3): teks alasan tampil di audit log (D-218). */}
                                <p id="reason-hint" className={HELP}>
                                    Jangan menulis NIK, alamat, atau data medis.
                                </p>
                                <InputError
                                    id="reason-error"
                                    message={errors.reason}
                                />
                            </div>
                        </div>

                        <SheetActions
                            processing={processing}
                            saveTestId="save-exception-button"
                            cancelTestId="cancel-exception-button"
                        />
                    </>
                )}
            </Form>
        </FormSheet>
    );
}
