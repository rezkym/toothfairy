import { Form, Head, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import AssistantInviteController from '@/actions/App/Http/Controllers/Staff/AssistantInviteController';
import {
    errorProps,
    FocusFirstError,
    focusTrigger,
} from '@/components/form-sheet';
import type { Errors } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import {
    draftsFrom,
    rowError,
    rowFieldErrors,
    schedulePayload,
} from '@/components/onboarding/onboarding-options';
import type {
    DraftSchedule,
    Onboarding,
    ScheduleFields,
} from '@/components/onboarding/onboarding-options';
import { OnboardingScheduleSheet } from '@/components/onboarding/onboarding-schedule-sheet';
import { OnboardingStep } from '@/components/onboarding/onboarding-step';
import { DAY_NAMES } from '@/components/schedules/schedule-options';
import { Alert, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { quotaOfBranch } from '@/lib/branch-quota';
import { formatTimeRange } from '@/lib/format-date';
import { complete, index } from '@/routes/staff/onboarding';
import type { BranchQuota } from '@/types';

/** Props `staff/onboarding/show` (domains/02-access-organization/backend.md §5, D-92). */
type Props = {
    onboarding: Onboarding;
    branchQuotas: BranchQuota[];
};

/** Urut tampilan; fokus ke galat pertama setelah "Selesaikan onboarding" (design/04-components/01-buttons-forms.md §5). */
const COMPLETE_FIELDS = [
    'late_after_minutes',
    'late_tolerance_confirmed',
    'schedules_confirmed',
];
const CODE_FIELDS = ['code'];
const LOCKED_HINT = 'Masukkan kode undangan lebih dulu.';
const HINT = 'text-sm text-muted-foreground';
/** Cincin fokus design/06-accessibility.md §Fokus keyboard (2px `--ring` berjarak 2px), sama dengan halaman jadwal D-91. */
const FOCUS_RING =
    'outline-hidden focus-visible:outline-solid focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring';

/** Kotak centang konfirmasi (D-94 C5/C6): label setinggi target sentuh 44px, galat tertaut. */
function ConfirmField({
    id,
    label,
    checked,
    onChange,
    errors,
}: {
    id: string;
    label: string;
    checked: boolean;
    onChange: (checked: boolean) => void;
    errors: Errors;
}) {
    return (
        <div className="grid gap-2">
            <div className="flex items-center gap-3">
                <Checkbox
                    id={id}
                    className={`size-5 ${FOCUS_RING}`}
                    checked={checked}
                    onCheckedChange={(value) => onChange(value === true)}
                    {...errorProps(errors, id)}
                />
                <Label
                    htmlFor={id}
                    className="flex min-h-11 flex-1 items-center text-base leading-normal font-normal"
                >
                    {label}
                </Label>
            </div>
            <InputError id={`${id}-error`} message={errors[id]} />
        </div>
    );
}

/** Teks satu baris jadwal (D-91): "Selasa", "08.00–12.00 WIB"; nilai kosong = "—". */
function scheduleTexts(schedule: ScheduleFields, timeZone: string) {
    const day = schedule.day_of_week
        ? (DAY_NAMES[schedule.day_of_week] ?? '—')
        : '—';
    const time =
        schedule.start_time && schedule.end_time
            ? formatTimeRange(schedule.start_time, schedule.end_time, timeZone)
            : '—';

    return { day, time };
}

/**
 * `staff/onboarding/show` (domains/02-access-organization/ui.md §2.5, domains/02-access-organization/ui.md §1, teks & pola D-94): kerangka onboarding design/03-layout-navigation.md §8,
 * langkah bernomor `<ol>` (1) kode undangan → endpoint D-83, (2) toleransi keterlambatan dokter, (3) jadwal
 * praktik (daftar lokal, sheet D-91); satu POST `staff.onboarding.complete` (D-92). Tidak bisa dilewati.
 */
export default function OnboardingShow({ onboarding, branchQuotas }: Props) {
    const { assignment, doctor, branch } = onboarding;
    const [lateAfterMinutes, setLateAfterMinutes] = useState(
        doctor?.late_after_minutes == null
            ? ''
            : String(doctor.late_after_minutes),
    );
    const [lateToleranceConfirmed, setLateToleranceConfirmed] = useState(
        onboarding.steps.late_tolerance.completed,
    );
    const [schedulesConfirmed, setSchedulesConfirmed] = useState(
        onboarding.steps.practice_schedules.completed,
    );
    const [drafts, setDrafts] = useState<DraftSchedule[]>(() =>
        draftsFrom(onboarding.practice_schedules),
    );
    const [nextNewIndex, setNextNewIndex] = useState(0);
    const [sheet, setSheet] = useState<{ open: boolean; key: string | null }>({
        open: false,
        key: null,
    });
    const [errors, setErrors] = useState<Errors>({});
    // Kunci baris yang dikirim terakhir: memetakan galat `practice_schedules.{i}.*` ke baris (D-94 B).
    const [submittedKeys, setSubmittedKeys] = useState<string[]>([]);
    const [processing, setProcessing] = useState(false);

    const timeZone = branch?.timezone ?? '';
    const practiceLabel =
        doctor && branch ? `${doctor.display_name} · ${branch.name}` : '';
    const editedSchedule =
        drafts.find((draft) => draft.key === sheet.key) ?? null;

    const saveSchedule = (fields: ScheduleFields & { is_active?: boolean }) => {
        if (editedSchedule) {
            setDrafts((items) =>
                items.map((item) =>
                    item.key === editedSchedule.key
                        ? { ...item, ...fields }
                        : item,
                ),
            );

            return;
        }

        setDrafts((items) => [
            ...items,
            { key: `new-${nextNewIndex}`, ...fields },
        ]);
        setNextNewIndex((value) => value + 1);
    };

    const submit = () => {
        if (!assignment) {
            return;
        }

        const { rows, keys } = schedulePayload(
            onboarding.practice_schedules,
            drafts,
        );
        setSubmittedKeys(keys);
        router.post(
            complete(assignment.id).url,
            {
                late_after_minutes: lateAfterMinutes,
                late_tolerance_confirmed: lateToleranceConfirmed,
                schedules_confirmed: schedulesConfirmed,
                ...(rows.length > 0 ? { practice_schedules: rows } : {}),
            },
            {
                preserveScroll: true,
                // State lokal dipertahankan hanya bila galat; sukses bisa pindah ke assignment Pending berikutnya.
                preserveState: 'errors',
                onStart: () => setProcessing(true),
                onSuccess: () => setErrors({}),
                onError: (value) => setErrors(value),
                onFinish: () => setProcessing(false),
            },
        );
    };

    return (
        <>
            <Head title="Onboarding" />

            <div className="space-y-6">
                <header className="space-y-1">
                    {/* <1024px h1 ada di top bar (D-46); h1 ini hanya ≥1024px. */}
                    <h1 className="hidden text-2xl font-semibold lg:block">
                        Onboarding
                    </h1>
                    {practiceLabel && (
                        <p className="text-base font-medium break-words">
                            {practiceLabel}
                        </p>
                    )}
                    <p className={HINT}>
                        Selesaikan semua langkah berikut sebelum mulai bekerja
                        di praktik ini.
                    </p>
                </header>

                <ol data-test="onboarding-steps">
                    <OnboardingStep
                        number={1}
                        testId="step-invitation"
                        title="Masukkan kode undangan"
                        completed={onboarding.steps.invitation.completed}
                    >
                        {assignment ? (
                            <p className={HINT}>
                                {`Undangan dari ${doctor?.display_name ?? '—'} di ${branch?.name ?? '—'} sudah diterima.`}
                            </p>
                        ) : (
                            <Form
                                {...AssistantInviteController.accept.form()}
                                options={{ preserveScroll: true }}
                                className="grid gap-4 md:max-w-md"
                            >
                                {({
                                    processing: accepting,
                                    errors: codeErrors,
                                }) => (
                                    <>
                                        <FocusFirstError
                                            errors={codeErrors}
                                            processing={accepting}
                                            fields={CODE_FIELDS}
                                        />
                                        <div className="grid gap-2">
                                            <Label htmlFor="code">
                                                Kode undangan
                                            </Label>
                                            <Input
                                                id="code"
                                                name="code"
                                                autoComplete="off"
                                                autoCapitalize="characters"
                                                spellCheck={false}
                                                className="bg-card uppercase"
                                                {...errorProps(
                                                    codeErrors,
                                                    'code',
                                                )}
                                            />
                                            <InputError
                                                id="code-error"
                                                message={codeErrors.code}
                                            />
                                        </div>
                                        <Button
                                            type="submit"
                                            variant="outline"
                                            disabled={accepting}
                                            data-test="use-code-button"
                                            className="w-full md:w-fit"
                                        >
                                            {accepting && <Spinner />}
                                            Gunakan kode
                                        </Button>
                                    </>
                                )}
                            </Form>
                        )}
                    </OnboardingStep>

                    <OnboardingStep
                        number={2}
                        testId="step-late-tolerance"
                        title="Toleransi keterlambatan dokter"
                        completed={lateToleranceConfirmed}
                    >
                        {!assignment ? (
                            <p className={HINT}>{LOCKED_HINT}</p>
                        ) : (
                            <>
                                <p className={HINT}>
                                    {`Toleransi saat ini: ${
                                        doctor?.late_after_minutes == null
                                            ? 'Belum diatur'
                                            : `${doctor.late_after_minutes} menit`
                                    }`}
                                </p>
                                <div className="grid gap-2 md:max-w-xs">
                                    <Label htmlFor="late_after_minutes">
                                        Toleransi keterlambatan (menit)
                                    </Label>
                                    <Input
                                        id="late_after_minutes"
                                        name="late_after_minutes"
                                        type="number"
                                        inputMode="numeric"
                                        value={lateAfterMinutes}
                                        onChange={(event) =>
                                            setLateAfterMinutes(
                                                event.target.value,
                                            )
                                        }
                                        className="bg-card tabular-nums"
                                        {...errorProps(
                                            errors,
                                            'late_after_minutes',
                                        )}
                                    />
                                    <InputError
                                        id="late_after_minutes-error"
                                        message={errors.late_after_minutes}
                                    />
                                </div>
                                <ConfirmField
                                    id="late_tolerance_confirmed"
                                    label="Saya sudah meninjau toleransi keterlambatan ini."
                                    checked={lateToleranceConfirmed}
                                    onChange={setLateToleranceConfirmed}
                                    errors={errors}
                                />
                            </>
                        )}
                    </OnboardingStep>

                    <OnboardingStep
                        number={3}
                        testId="step-practice-schedules"
                        title="Jadwal praktik"
                        completed={schedulesConfirmed}
                    >
                        {!assignment ? (
                            <p className={HINT}>{LOCKED_HINT}</p>
                        ) : (
                            <>
                                {drafts.length === 0 ? (
                                    <p
                                        data-test="schedule-empty"
                                        className={HINT}
                                    >
                                        Belum ada jadwal praktik. Tambah minimal
                                        satu jadwal aktif.
                                    </p>
                                ) : (
                                    <ul data-test="schedule-list">
                                        {drafts.map((draft) => {
                                            const { day, time } = scheduleTexts(
                                                draft,
                                                timeZone,
                                            );
                                            const message = rowError(
                                                errors,
                                                submittedKeys,
                                                draft.key,
                                            );
                                            const active =
                                                draft.is_active ?? true;

                                            return (
                                                <li
                                                    key={draft.key}
                                                    data-test={`schedule-${draft.key}`}
                                                    className="grid min-h-16 grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 gap-y-1 border-b border-rule py-3"
                                                >
                                                    <div className="min-w-0">
                                                        <p className="text-base font-semibold break-words">
                                                            {day}
                                                            <span className="font-normal tabular-nums">
                                                                {` · ${time}`}
                                                            </span>
                                                        </p>
                                                        <p className="text-sm break-words text-muted-foreground tabular-nums">
                                                            {`Durasi sesi ${draft.session_duration_minutes ?? '—'} menit · Kuota default ${draft.default_capacity ?? '—'}`}
                                                        </p>
                                                    </div>
                                                    <div className="flex flex-col items-end gap-2 md:flex-row md:items-center md:gap-3">
                                                        <Badge
                                                            tone={
                                                                active
                                                                    ? 'success'
                                                                    : 'neutral'
                                                            }
                                                        >
                                                            {active
                                                                ? 'Aktif'
                                                                : 'Nonaktif'}
                                                        </Badge>
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            aria-label={`Ubah jadwal ${day} ${time}`}
                                                            data-test={`edit-schedule-${draft.key}`}
                                                            className="h-11 md:h-8"
                                                            onClick={() =>
                                                                setSheet({
                                                                    open: true,
                                                                    key: draft.key,
                                                                })
                                                            }
                                                        >
                                                            Ubah
                                                        </Button>
                                                    </div>
                                                    {message && (
                                                        <InputError
                                                            data-test={`schedule-${draft.key}-error`}
                                                            message={message}
                                                            className="col-span-2"
                                                        />
                                                    )}
                                                </li>
                                            );
                                        })}
                                    </ul>
                                )}
                                <InputError
                                    data-test="practice_schedules-error"
                                    message={errors.practice_schedules}
                                />
                                <div className="flex flex-col gap-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        data-test="add-schedule-button"
                                        className="h-11 w-full md:h-10 md:w-fit"
                                        onClick={() =>
                                            setSheet({ open: true, key: null })
                                        }
                                    >
                                        <Plus aria-hidden />
                                        Tambah jadwal
                                    </Button>
                                    <p className={HINT}>
                                        Perubahan jadwal disimpan saat Anda
                                        menekan Selesaikan onboarding.
                                    </p>
                                </div>
                                <ConfirmField
                                    id="schedules_confirmed"
                                    label="Saya sudah meninjau jadwal praktik ini."
                                    checked={schedulesConfirmed}
                                    onChange={setSchedulesConfirmed}
                                    errors={errors}
                                />
                            </>
                        )}
                    </OnboardingStep>
                </ol>

                <FocusFirstError
                    errors={errors}
                    processing={processing}
                    fields={COMPLETE_FIELDS}
                />
                {errors.assignment && (
                    <Alert variant="danger" data-test="assignment-error">
                        <AlertTitle className="font-medium">
                            {errors.assignment}
                        </AlertTitle>
                    </Alert>
                )}
                <div className="flex justify-end border-t border-border pt-6">
                    <Button
                        type="button"
                        disabled={!assignment || processing}
                        data-test="complete-onboarding-button"
                        className="h-11 w-full md:h-10 md:w-auto"
                        onClick={submit}
                    >
                        {processing && <Spinner />}
                        Selesaikan onboarding
                    </Button>
                </div>
            </div>

            {assignment && (
                <OnboardingScheduleSheet
                    schedule={editedSchedule}
                    practiceLabel={practiceLabel}
                    quota={quotaOfBranch(branchQuotas, branch?.id)}
                    errors={
                        editedSchedule
                            ? rowFieldErrors(
                                  errors,
                                  submittedKeys,
                                  editedSchedule.key,
                              )
                            : {}
                    }
                    open={sheet.open}
                    onOpenChange={(open) =>
                        setSheet((state) => ({ ...state, open }))
                    }
                    onCloseAutoFocus={(event) =>
                        focusTrigger(
                            event,
                            sheet.key === null
                                ? 'add-schedule-button'
                                : `edit-schedule-${sheet.key}`,
                        )
                    }
                    onSave={saveSchedule}
                />
            )}
        </>
    );
}

OnboardingShow.layout = {
    breadcrumbs: [
        {
            title: 'Onboarding',
            href: index(),
        },
    ],
};
