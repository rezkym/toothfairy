import { Head, router, useForm } from '@inertiajs/react';
import { useEffect, useId, useState } from 'react';
import type { ReactNode } from 'react';
import { toast } from 'sonner';

import { SessionPicker } from '@/components/appointments/session-picker';
import type { SessionPickerSession } from '@/components/appointments/session-picker';
import { BookingChecklist } from '@/components/booking/booking-checklist';
import { BookingSummarySheet } from '@/components/booking/booking-summary-sheet';
import type { BookingSummary } from '@/components/booking/booking-summary-sheet';
import type {
    BookingWindow,
    DateStripDate,
} from '@/components/booking/date-strip';
import type { DoctorChipDoctor } from '@/components/booking/doctor-chip';
import {
    SELECT_ITEM,
    SELECT_TRIGGER,
} from '@/components/schedules/practice-fields';
import {
    formatSessionTime,
    sessionLocalTime,
} from '@/components/sessions/session-options';
import { Alert, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useIsMobile } from '@/hooks/use-mobile';
import {
    formatLongDate,
    formatPlainTimeRange,
    formatWeekdayDayMonth,
} from '@/lib/format-date';
import { store } from '@/routes/patient/appointments';
import { create } from '@/routes/patient/booking';

type Filters = {
    branch_id: number | null;
    doctor_id: number | null;
    date: string;
};

type FamilyMember = {
    id: number;
    name: string;
    medical_record_number: string;
    relationship_to_account: string | null;
    relationship_label: string | null;
};

type ActiveAppointment = {
    id: number;
    patient_id: number;
    appointment_session_id: number;
    status: string;
    status_label: string;
};

type BookingSession = SessionPickerSession & {
    doctor_id: number;
    doctor_name: string;
    branch_id: number;
    queue_version: number;
};

/** Props `patient/booking/create` (03-system-design §2.2, kontrak D-105 + D-117). */
type Props = {
    branches: { id: number; name: string; timezone: string }[];
    doctors: DoctorChipDoctor[];
    filters: Filters;
    bookingWindow: BookingWindow;
    dates: DateStripDate[];
    sessions: BookingSession[];
    server_time: string;
    familyMembers: FamilyMember[];
    defaultPatientId: number | null;
    activeAppointments: ActiveAppointment[];
    bookingRules: { self_cancellation_cutoff_minutes: number };
};

type BookingForm = {
    patient_id: number | null;
    appointment_session_id: number | null;
};

type Problem = { variant: 'danger' | 'warning'; message: string };

/** Teks D-118 butir 5 (pola design/07 §4 "Gagal teknis"). */
const SUBMIT_FAILED =
    'Gagal mengirim pendaftaran. Periksa koneksi lalu coba lagi.';

/**
 * Fokus setelah sheet sukses tertutup (design/05 §9, D-119 butir 3): ke tombol "Daftar" bila aktif; sesi terpilih sudah
 * dikosongkan sehingga tombol nonaktif dan tidak bisa difokus, jadi fokus ke alasan nonaktif tepat di atasnya.
 */
function focusSubmitArea(event: Event): void {
    event.preventDefault();

    const submit = document.querySelector<HTMLButtonElement>(
        '[data-test="booking-submit"]',
    );
    const target =
        submit !== null && !submit.disabled
            ? submit
            : document.querySelector<HTMLElement>(
                  '[data-test="booking-submit-reason"]',
              );

    target?.focus();
}

/** Kunjungan GET filter seperti `public/schedule` (D-107 butir 4): state halaman (pasien terpilih) dipertahankan. */
function visit(query: Partial<Record<keyof Filters, number | string>>): void {
    router.get(
        create({ query }).url,
        {},
        { preserveScroll: true, preserveState: true, replace: true },
    );
}

/** Filter efektif yang dikirim ulang saat dokter/tanggal berganti. */
function selection(
    filters: Filters,
): Partial<Record<keyof Filters, number | string>> {
    return {
        ...(filters.branch_id !== null && { branch_id: filters.branch_id }),
        ...(filters.doctor_id !== null && { doctor_id: filters.doctor_id }),
        date: filters.date,
    };
}

/** "Siti Aminah (Diri sendiri) · RM-2026-00012" (design/05 §3.4 butir 1). */
function patientOptionLabel(member: FamilyMember): string {
    const relationship = member.relationship_label
        ? ` (${member.relationship_label})`
        : '';

    return `${member.name}${relationship} · ${member.medical_record_number}`;
}

/** "Selasa, 10 November 2026 · 08.00–12.00 WIB" (D-118 butir 8), zona cabang; rentang jam tidak dipatah. */
function SessionSummaryText({ session }: { session: BookingSession }) {
    return (
        <>
            {formatLongDate(session.starts_at, session.branch_timezone)} ·{' '}
            <span className="whitespace-nowrap">
                {formatSessionTime(session)}
            </span>
        </>
    );
}

/** Ringkasan pilihan ponsel "Sel 10 Nov · 08.00–12.00 · drg. Rina" (design/05 §7). */
function mobileSelectionText(session: BookingSession): string {
    const zone = session.branch_timezone;
    const time = formatPlainTimeRange(
        sessionLocalTime(session.starts_at, zone),
        sessionLocalTime(session.ends_at, zone),
    );

    return `${formatWeekdayDayMonth(session.starts_at, zone)} · ${time} · ${session.doctor_name}`;
}

/**
 * `patient/booking/create` (design/06 §3, design/05 varian pasien, BOOK-01/11/14/19, D-15, DL-50, D-118):
 * ≥1024px dua panel "Pilih sesi" + "Detail pendaftaran" (§2), <1024px satu kolom dengan tombol menempel di atas
 * bottom nav (§7). Masalah 422 server tampil di tempat yang sama (§4, DL-35); gagal jaringan = toast error.
 * Sukses = flash `booking` (D-117) → sheet `booking-summary-sheet` tanpa toast (design/05 §5); sisa kuota kartu mengikuti
 * props hasil redirect (LIVE-04). Menutup sheet mengosongkan sesi terpilih (D-119). Polling sisa kuota di T5.5.
 */
export default function BookingCreate({
    branches,
    doctors,
    filters,
    bookingWindow,
    dates,
    sessions,
    familyMembers,
    defaultPatientId,
    activeAppointments,
    bookingRules,
}: Props) {
    const isMobile = useIsMobile();
    const reasonId = useId();
    const form = useForm<BookingForm>({
        patient_id: defaultPatientId,
        appointment_session_id: null,
    });
    const [sentAppointment, setSentAppointment] =
        useState<BookingSummary | null>(null);
    const [summaryOpen, setSummaryOpen] = useState(false);

    // Flash satu respons (D-117): sheet sukses terbuka sekali per pendaftaran, tanpa toast.
    useEffect(() => {
        return router.on('flash', (event) => {
            const booking = (event as CustomEvent).detail?.flash?.booking as
                | { appointment: BookingSummary }
                | undefined;

            if (booking) {
                setSentAppointment(booking.appointment);
                setSummaryOpen(true);
            }
        });
    }, []);

    const patient =
        familyMembers.find((member) => member.id === form.data.patient_id) ??
        null;
    const session =
        sessions.find((item) => item.id === form.data.appointment_session_id) ??
        null;
    const branchName =
        branches.find((branch) => branch.id === filters.branch_id)?.name ?? '';
    const doctorName =
        doctors.find((doctor) => doctor.id === filters.doctor_id)
            ?.display_name ?? '';

    function activeAppointmentOf(sessionId: number): ActiveAppointment | null {
        return (
            activeAppointments.find(
                (appointment) =>
                    appointment.patient_id === form.data.patient_id &&
                    appointment.appointment_session_id === sessionId,
            ) ?? null
        );
    }

    const problem = currentProblem();
    const reason =
        patient === null
            ? 'Pilih pasien dulu'
            : session === null
              ? 'Pilih sesi dulu'
              : problem?.variant === 'danger' || !session.can_book
                ? 'Pilih sesi lain atau ganti pasien dulu'
                : null;

    /** Urutan design/05 §4: pesan server lebih dulu (server yang memutuskan, DL-35), lalu deteksi dini klien. */
    function currentProblem(): Problem | null {
        const serverMessage =
            form.errors.patient_id ?? form.errors.appointment_session_id;

        if (serverMessage) {
            return { variant: 'danger', message: serverMessage };
        }

        if (session === null) {
            return null;
        }

        const active = activeAppointmentOf(session.id);

        if (patient !== null && active !== null) {
            return {
                variant: 'danger',
                message: `${patient.name} sudah terdaftar di sesi ini (${active.status_label})`,
            };
        }

        if (session.state !== 'open' || session.is_finished) {
            return { variant: 'danger', message: 'Sesi ini sudah ditutup' };
        }

        if (session.can_book && session.remaining_capacity === 1) {
            return {
                variant: 'warning',
                message: 'Kuota tinggal 1. Segera kirim pendaftaran.',
            };
        }

        return null;
    }

    /** Ganti tanggal/dokter/cabang: sesi lama tidak lagi tampil, jadi pilihan sesi dan masalahnya dihapus. */
    function changeFilters(
        query: Partial<Record<keyof Filters, number | string>>,
    ): void {
        form.setData('appointment_session_id', null);
        form.clearErrors();
        visit(query);
    }

    function selectPatient(value: string): void {
        form.setData('patient_id', Number(value));
        form.clearErrors('patient_id');
    }

    function selectSession(id: number): void {
        form.setData('appointment_session_id', id);
        form.clearErrors();
    }

    /** "Daftar lagi", ×, dan Esc: sesi yang baru didaftarkan tidak lagi terpilih; pasien dan filter tetap (D-119 butir 2). */
    function changeSummaryOpen(open: boolean): void {
        setSummaryOpen(open);

        if (!open) {
            form.setData('appointment_session_id', null);
            form.clearErrors();
        }
    }

    function submitFailed(): false {
        toast.error(SUBMIT_FAILED, { duration: Infinity });

        return false;
    }

    function submit(): void {
        form.post(store().url, {
            preserveScroll: true,
            preserveState: true,
            onNetworkError: submitFailed,
            onHttpException: submitFailed,
        });
    }

    const patientField = (
        <div className="grid grid-cols-1 gap-2">
            <Label htmlFor="patient">Pasien</Label>
            <Select
                value={
                    form.data.patient_id === null
                        ? undefined
                        : String(form.data.patient_id)
                }
                onValueChange={selectPatient}
            >
                <SelectTrigger id="patient" className={SELECT_TRIGGER}>
                    <SelectValue placeholder="Pilih pasien dulu" />
                </SelectTrigger>
                <SelectContent>
                    {familyMembers.map((member) => (
                        <SelectItem
                            key={member.id}
                            value={String(member.id)}
                            className={SELECT_ITEM}
                        >
                            {patientOptionLabel(member)}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </div>
    );

    const problemAlert = problem && (
        <Alert variant={problem.variant} data-test="booking-alert">
            <AlertTitle>{problem.message}</AlertTitle>
        </Alert>
    );

    const summary = (
        <dl
            data-test="booking-summary"
            className="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-2 rounded-xl bg-muted p-4 text-sm"
        >
            <SummaryRow label="Dokter">{doctorName || '—'}</SummaryRow>
            <SummaryRow label="Cabang">{branchName || '—'}</SummaryRow>
            <SummaryRow label="Sesi" testId="booking-summary-session">
                {session ? <SessionSummaryText session={session} /> : '—'}
            </SummaryRow>
        </dl>
    );

    const checklist = (
        <BookingChecklist
            patientName={patient?.name ?? null}
            cutoffMinutes={bookingRules.self_cancellation_cutoff_minutes}
        />
    );

    const submitBlock = (
        <div className="flex flex-col gap-2">
            {reason && (
                <p
                    id={reasonId}
                    tabIndex={-1}
                    data-test="booking-submit-reason"
                    className="rounded-sm text-sm text-muted-foreground outline-hidden focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring focus-visible:outline-solid"
                >
                    {reason}
                </p>
            )}
            <Button
                type="button"
                data-test="booking-submit"
                className="h-11 w-full md:h-10"
                disabled={reason !== null || form.processing}
                aria-describedby={reason ? reasonId : undefined}
                onClick={submit}
            >
                Daftar
            </Button>
        </div>
    );

    const picker = (
        <section
            data-test="booking-picker"
            aria-labelledby="booking-picker-title"
            className="flex min-w-0 flex-col gap-4 lg:rounded-2xl lg:border lg:border-border lg:bg-card lg:p-5"
        >
            <h2 id="booking-picker-title" className="text-lg font-semibold">
                Pilih sesi
            </h2>

            {branches.length > 0 && (
                <div className="grid grid-cols-1 gap-2 md:max-w-sm">
                    <Label htmlFor="branch">Cabang</Label>
                    <Select
                        value={
                            filters.branch_id === null
                                ? undefined
                                : String(filters.branch_id)
                        }
                        onValueChange={(value) =>
                            changeFilters({ branch_id: Number(value) })
                        }
                    >
                        <SelectTrigger id="branch" className={SELECT_TRIGGER}>
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {branches.map((branch) => (
                                <SelectItem
                                    key={branch.id}
                                    value={String(branch.id)}
                                    className={SELECT_ITEM}
                                >
                                    {branch.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
            )}

            <SessionPicker
                dates={dates}
                bookingWindow={bookingWindow}
                date={filters.date}
                onDateChange={(date) =>
                    changeFilters({ ...selection(filters), date })
                }
                doctors={doctors}
                branchName={branchName}
                doctorId={filters.doctor_id}
                onDoctorChange={(doctorId) =>
                    changeFilters({
                        ...selection(filters),
                        doctor_id: doctorId,
                    })
                }
                sessions={sessions}
                selectedSessionId={form.data.appointment_session_id}
                onSelectSession={selectSession}
                registeredPatientName={(sessionId) =>
                    patient !== null && activeAppointmentOf(sessionId)
                        ? patient.name
                        : null
                }
            />
        </section>
    );

    const detailTitle = (
        <h2 id="booking-detail-title" className="text-lg font-semibold">
            Detail pendaftaran
        </h2>
    );

    const header = (
        <header className="flex flex-col gap-1">
            {/* Ponsel/tablet: h1 ada di top bar pasien (D-46); h1 ini hanya ≥1024px. */}
            <h1 className="hidden text-2xl font-semibold lg:block">
                Daftar ke dokter
            </h1>
            <p className="text-base text-muted-foreground">
                Pilih pasien, dokter, dan sesi. Pendaftaran dikirim ke petugas
                untuk disetujui.
            </p>
        </header>
    );

    const successSheet = sentAppointment && (
        <BookingSummarySheet
            open={summaryOpen}
            onOpenChange={changeSummaryOpen}
            onCloseAutoFocus={focusSubmitArea}
            appointment={sentAppointment}
        />
    );

    if (isMobile) {
        // design/05 §7: pasien → dokter → tanggal → sesi → (alert tepat di bawah kartu sesi) detail → tombol menempel.
        return (
            <>
                <Head title="Daftar ke dokter" />

                <div className="flex flex-1 flex-col gap-6">
                    {header}
                    {patientField}
                    {picker}

                    <section
                        data-test="booking-detail"
                        aria-labelledby="booking-detail-title"
                        className="flex flex-col gap-4"
                    >
                        {problemAlert}
                        {detailTitle}
                        {summary}
                        {checklist}
                    </section>

                    <div
                        data-test="booking-submit-bar"
                        className="sticky bottom-[calc(--spacing(14)+env(safe-area-inset-bottom))] z-10 -mx-4 mt-auto -mb-4 flex flex-col gap-2 border-t border-border bg-card px-4 py-3 md:-mx-6 md:-mb-6 md:px-6"
                    >
                        {session && (
                            <p
                                data-test="booking-selection-summary"
                                className="text-xs text-muted-foreground"
                            >
                                {mobileSelectionText(session)}
                            </p>
                        )}
                        {submitBlock}
                    </div>
                </div>

                {successSheet}
            </>
        );
    }

    return (
        <>
            <Head title="Daftar ke dokter" />

            <div className="flex flex-col gap-6">
                {header}

                <div className="grid grid-cols-[minmax(0,1fr)_calc(var(--spacing)*95)] items-start gap-4">
                    {picker}

                    <section
                        data-test="booking-detail"
                        aria-labelledby="booking-detail-title"
                        className="sticky top-20 flex flex-col gap-4 rounded-2xl border border-border bg-card p-5"
                    >
                        {detailTitle}
                        {patientField}
                        {summary}
                        {problemAlert}
                        {checklist}
                        {submitBlock}
                    </section>
                </div>
            </div>

            {successSheet}
        </>
    );
}

function SummaryRow({
    label,
    testId,
    children,
}: {
    label: string;
    testId?: string;
    children: ReactNode;
}) {
    return (
        <>
            <dt className="text-muted-foreground">{label}</dt>
            <dd data-test={testId} className="font-medium">
                {children}
            </dd>
        </>
    );
}

BookingCreate.layout = {
    breadcrumbs: [
        {
            title: 'Daftar ke dokter',
            href: create(),
        },
    ],
};
