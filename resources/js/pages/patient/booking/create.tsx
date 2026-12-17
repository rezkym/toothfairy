import { Head, Link, router, setLayoutProps, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { useEffect, useId, useState } from 'react';
import { toast } from 'sonner';

import { SessionPicker } from '@/components/appointments/session-picker';
import type { SessionPickerSession } from '@/components/appointments/session-picker';
import { BookingChecklist } from '@/components/booking/booking-checklist';
import { BookingSummarySheet } from '@/components/booking/booking-summary-sheet';
import type { BookingSummary } from '@/components/booking/booking-summary-sheet';
import {
    focusSubmitArea,
    mobileSelectionText,
    SessionSummaryText,
    SummaryRow,
} from '@/components/booking/booking-selection';
import type {
    BookingWindow,
    DateStripDate,
} from '@/components/booking/date-strip';
import type { DoctorChipDoctor } from '@/components/booking/doctor-chip';
import {
    SelectedSessionLive,
    useSessionSummary,
} from '@/components/booking/live-session-card';
import { RescheduleCurrentCard } from '@/components/booking/reschedule-current-card';
import type { RescheduleAppointment } from '@/components/booking/reschedule-current-card';
import { RescheduleNotice } from '@/components/booking/reschedule-notice';
import { withSummary } from '@/components/booking/session-summary';
import {
    SELECT_ITEM,
    SELECT_TRIGGER,
} from '@/components/schedules/practice-fields';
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
import { dashboard } from '@/routes';
import {
    reschedule as rescheduleRoute,
    show as showAppointment,
    store,
} from '@/routes/patient/appointments';
import { create } from '@/routes/patient/booking';
import { Card } from '@/components/ui/card';

type Filters = {
    branch_id: number | null;
    doctor_id: number | null;
    date: string;
};

type Query = Partial<
    Record<keyof Filters | 'reschedule_appointment_id', number | string>
>;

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

/** Props `patient/booking/create` (domains/04-booking/backend.md §5, kontrak D-105 + D-117 + D-131 `rescheduleAppointment`). */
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
    /** Mode ubah jadwal (query `reschedule_appointment_id`, D-131): pendaftaran lama; null = mode normal. */
    rescheduleAppointment: RescheduleAppointment | null;
};

type BookingForm = {
    patient_id: number | null;
    appointment_session_id: number | null;
};

type Problem = { variant: 'danger' | 'warning'; message: string };

/** Teks D-118 butir 5 (pola design/05-ux-writing.md §8 "Gagal teknis"). */
const SUBMIT_FAILED =
    'Gagal mengirim pendaftaran. Periksa koneksi lalu coba lagi.';

/** Kunjungan GET filter seperti `public/schedule` (D-107 butir 4): state halaman (pasien terpilih) dipertahankan. */
function visit(query: Query): void {
    router.get(
        create({ query }).url,
        {},
        { preserveScroll: true, preserveState: true, replace: true },
    );
}

/** Filter efektif yang dikirim ulang saat dokter/tanggal berganti. */
function selection(filters: Filters): Query {
    return {
        ...(filters.branch_id !== null && { branch_id: filters.branch_id }),
        ...(filters.doctor_id !== null && { doctor_id: filters.doctor_id }),
        date: filters.date,
    };
}

/** "Siti Aminah (Diri sendiri) · RM-2026-00012" (domains/04-booking/ui.md §4.1). */
function patientOptionLabel(member: FamilyMember): string {
    const relationship = member.relationship_label
        ? ` (${member.relationship_label})`
        : '';

    return `${member.name}${relationship} · ${member.medical_record_number}`;
}

/**
 * `patient/booking/create` (domains/04-booking/ui.md §2.1 (varian pasien), BOOK-01/11/14/19, D-15, DL-50, D-118):
 * ≥1024px dua panel "Pilih sesi" + "Detail pendaftaran" (§2), <1024px satu kolom dengan tombol menempel di atas
 * bottom nav (§7). Masalah 422 server tampil di tempat yang sama (§4, DL-35); gagal jaringan = toast error.
 * Sukses = flash `booking` (D-117) → sheet `booking-summary-sheet` tanpa toast (domains/04-booking/ui.md §3.4); sisa kuota kartu mengikuti
 * props hasil redirect (LIVE-04). Menutup sheet mengosongkan sesi terpilih (D-119). Sisa kuota kartu terpilih ter-poll
 * 2 dtk (domains/04-booking/ui.md §2.1, §3.1, MT-T5.5-02, D-158): kartu, alert "Kuota tinggal 1", dan tombol Daftar memakai sesi + summary;
 * indikator + pengumuman "Sisa kuota sekarang N" tepat di bawah kartu terpilih.
 * Mode ubah jadwal (domains/04-booking/ui.md §2.1, D-131, teks D-143): judul "Ubah jadwal", kartu "Jadwal saat ini", pasien terkunci, alert
 * info + "Aturan sementara" [DL-45, OQ-05 TERBUKA], tombol "Ubah jadwal" → POST `patient.appointments.reschedule`; query
 * `reschedule_appointment_id` ikut di setiap kunjungan filter agar mode bertahan.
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
    rescheduleAppointment,
}: Props) {
    const isMobile = useIsMobile();
    const reasonId = useId();
    const reschedule = rescheduleAppointment;
    const form = useForm<BookingForm>({
        patient_id: reschedule?.patient_id ?? defaultPatientId,
        appointment_session_id: null,
    });
    const [sentAppointment, setSentAppointment] =
        useState<BookingSummary | null>(null);
    const [summaryOpen, setSummaryOpen] = useState(false);
    const title = reschedule ? 'Ubah jadwal' : 'Daftar ke dokter';

    // Breadcrumb dihitung setiap render: kunjungan preserveState tidak mengatur ulang props layout (D-46: judul top bar
    // ponsel = breadcrumb terakhir). Mode ubah jadwal: "Pendaftaran BK-… › Ubah jadwal" + Kembali ke pendaftaran lama.
    setLayoutProps({
        breadcrumbs: reschedule
            ? [
                  {
                      title: `Pendaftaran ${reschedule.reference_number}`,
                      href: showAppointment(reschedule.id),
                  },
                  {
                      title,
                      href: create({
                          query: { reschedule_appointment_id: reschedule.id },
                      }),
                  },
              ]
            : [{ title, href: create() }],
        backHref: reschedule ? showAppointment(reschedule.id) : undefined,
    });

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
    const summaryPolling = useSessionSummary(form.data.appointment_session_id);
    const liveSessions = sessions.map((item) =>
        item.id === form.data.appointment_session_id
            ? withSummary(item, summaryPolling.data)
            : item,
    );
    const session =
        liveSessions.find(
            (item) => item.id === form.data.appointment_session_id,
        ) ?? null;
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

    /** Urutan domains/04-booking/ui.md §4.1, domains/04-booking/backend.md §3: pesan server lebih dulu (server yang memutuskan, DL-35), lalu deteksi dini klien. */
    function currentProblem(): Problem | null {
        // `status` = galat bisnis ubah jadwal (D-131), bukan isian form, jadi dibaca sebagai kunci bebas.
        const errors: Partial<Record<string, string>> = form.errors;
        const serverMessage =
            form.errors.patient_id ??
            form.errors.appointment_session_id ??
            errors.status;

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
    function changeFilters(query: Query): void {
        form.setData('appointment_session_id', null);
        form.clearErrors();
        visit({
            ...query,
            ...(reschedule && { reschedule_appointment_id: reschedule.id }),
        });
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
        // Ubah jadwal: body hanya `appointment_session_id` (D-131); pasien = pasien pendaftaran lama.
        form.transform((data) =>
            reschedule
                ? { appointment_session_id: data.appointment_session_id }
                : data,
        );
        form.post(
            reschedule ? rescheduleRoute(reschedule.id).url : store().url,
            {
                preserveScroll: true,
                preserveState: true,
                onNetworkError: submitFailed,
                onHttpException: submitFailed,
            },
        );
    }

    const lockedPatient = familyMembers.find(
        (member) => member.id === reschedule?.patient_id,
    );

    // Mode ubah jadwal: pasien terkunci (domains/04-booking/ui.md §2.1, D-143 butir 4), teks hanya-baca.
    const patientField = reschedule ? (
        <div className="grid grid-cols-1 gap-2">
            <p className="text-sm font-medium">Pasien</p>
            <p
                data-test="booking-patient-locked"
                className="rounded-lg bg-muted px-4 py-3 text-sm font-medium break-words"
            >
                {lockedPatient
                    ? patientOptionLabel(lockedPatient)
                    : reschedule.patient_name}
            </p>
        </div>
    ) : (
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
            className="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-2 rounded-lg bg-muted p-4 text-sm"
        >
            <SummaryRow label="Dokter">{doctorName || '—'}</SummaryRow>
            <SummaryRow label="Cabang">{branchName || '—'}</SummaryRow>
            <SummaryRow label="Sesi" testId="booking-summary-session">
                {session ? <SessionSummaryText session={session} /> : '—'}
            </SummaryRow>
        </dl>
    );

    const rescheduleNotice = reschedule?.reschedule_deadline_at && (
        <RescheduleNotice
            deadlineAt={reschedule.reschedule_deadline_at}
            timezone={reschedule.branch_timezone}
            cutoffMinutes={bookingRules.self_cancellation_cutoff_minutes}
        />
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
                {reschedule ? 'Ubah jadwal' : 'Daftar'}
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
                sessions={liveSessions}
                showDelay
                selectedSessionId={form.data.appointment_session_id}
                selectedFooter={
                    session && (
                        <SelectedSessionLive
                            remainingCapacity={session.remaining_capacity}
                            timeZone={session.branch_timezone}
                            polling={summaryPolling}
                        />
                    )
                }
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
        <header className="flex items-start justify-between gap-4">
            <div className="flex flex-col gap-1">
                {/* Ponsel/tablet: h1 ada di top bar pasien (D-46); h1 ini hanya ≥1024px. */}
                <h1 className="hidden text-2xl font-semibold lg:block">
                    {title}
                </h1>
                <p className="text-base text-muted-foreground">
                    {reschedule
                        ? `Pilih sesi baru untuk ${reschedule.patient_name}. Permintaan dikirim ke petugas untuk disetujui.`
                        : 'Pilih pasien, dokter, dan sesi. Pendaftaran dikirim ke petugas untuk disetujui.'}
                </p>
            </div>
            {/* domains/04-booking/ui.md §2.1 (tata letak desktop), D-118 butir 1, D-137: tombol Kembali ke Beranda; ponsel memakai bottom nav. */}
            {!isMobile && (
                <Button asChild variant="outline" className="h-10 shrink-0">
                    <Link
                        href={
                            reschedule
                                ? showAppointment(reschedule.id)
                                : dashboard()
                        }
                        data-test="booking-back"
                    >
                        <ArrowLeft aria-hidden />
                        Kembali
                    </Link>
                </Button>
            )}
        </header>
    );

    const currentCard = reschedule && (
        <RescheduleCurrentCard appointment={reschedule} />
    );

    const successSheet = sentAppointment && (
        <BookingSummarySheet
            open={summaryOpen}
            onOpenChange={changeSummaryOpen}
            onCloseAutoFocus={focusSubmitArea}
            appointment={sentAppointment}
            rescheduleAppointmentId={reschedule?.id ?? null}
        />
    );

    if (isMobile) {
        // domains/04-booking/ui.md §2.1: pasien → dokter → tanggal → sesi → (alert tepat di bawah kartu sesi) detail → tombol menempel.
        return (
            <>
                <Head title={title} />

                <div className="flex flex-1 flex-col gap-6">
                    {header}
                    {currentCard}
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
                        {rescheduleNotice}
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
            <Head title={title} />

            <div className="flex flex-col gap-6">
                {header}
                {currentCard}

                <div className="grid grid-cols-[minmax(0,1fr)_calc(var(--spacing)*95)] items-start gap-4">
                    {picker}

                    <Card
                        role="region"
                        data-test="booking-detail"
                        aria-labelledby="booking-detail-title"
                        className="sticky top-20"
                    >
                        {detailTitle}
                        {patientField}
                        {summary}
                        {problemAlert}
                        {rescheduleNotice}
                        {checklist}
                        {submitBlock}
                    </Card>
                </div>
            </div>

            {successSheet}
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
