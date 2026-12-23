import { Head, router, setLayoutProps, useForm } from '@inertiajs/react';
import { useEffect, useId, useState } from 'react';
import { toast } from 'sonner';

import { SessionPicker } from '@/components/appointments/session-picker';
import type { SessionPickerSession } from '@/components/appointments/session-picker';
import { BookingChecklist } from '@/components/booking/booking-checklist';
import {
    focusSubmitArea,
    mobileSelectionText,
    SessionSummaryText,
    SummaryRow,
} from '@/components/booking/booking-selection';
import { BookingSummarySheet } from '@/components/booking/booking-summary-sheet';
import type {
    WalkInBookingSummary,
    WalkInQueueEntry,
} from '@/components/booking/booking-summary-sheet';
import type {
    BookingWindow,
    DateStripDate,
} from '@/components/booking/date-strip';
import type { DoctorChipDoctor } from '@/components/booking/doctor-chip';
import { RescheduleConfirmDialog } from '@/components/booking/reschedule-confirm-dialog';
import { RescheduleCurrentCard } from '@/components/booking/reschedule-current-card';
import type { RescheduleAppointment } from '@/components/booking/reschedule-current-card';
import { SimilarPatientsDialog } from '@/components/booking/similar-patients-dialog';
import type { SimilarPatients } from '@/components/booking/similar-patients-dialog';
import {
    EMPTY_NEW_PATIENT,
    NEW_PATIENT_FIELDS,
    WalkInPatientField,
} from '@/components/booking/walk-in-patient-field';
import type {
    WalkInNewPatient,
    WalkInPatient,
    WalkInPatientMode,
} from '@/components/booking/walk-in-patient-field';
import {
    SELECT_ITEM,
    SELECT_TRIGGER,
} from '@/components/schedules/practice-fields';
import {
    formatSessionTime,
    sessionLocalDate,
} from '@/components/sessions/session-options';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { whatsappError } from '@/components/whatsapp/whatsapp-send-choice';
import { useIsMobile } from '@/hooks/use-mobile';
import { formatWeekdayDayMonth } from '@/lib/format-date';
import {
    reschedule as rescheduleRoute,
    show as showAppointment,
} from '@/routes/staff/appointments';
import { create, store } from '@/routes/staff/walk-in';
import { Card } from '@/components/ui/card';

type Filters = {
    branch_id: number | null;
    doctor_id: number | null;
    date: string;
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

/** `WalkInAlternativeSessionResource` (D-128): sesi sesudah sesi diminta, dokter & cabang sama, maks 5. */
type AlternativeSession = {
    id: number;
    doctor_id: number;
    branch_id: number;
    starts_at: string;
    ends_at: string;
    remaining_capacity: number;
    branch_timezone: string;
};

/** `flash.walkInBooking` (D-128). */
type WalkInBooking = {
    appointment: WalkInBookingSummary;
    queue: WalkInQueueEntry[];
    temporary_account_message: string | null;
};

/** Props `staff/walk-in/create` (domains/04-booking/backend.md §5, kontrak D-128 + D-129 butir 2d + D-131 `rescheduleAppointment`). */
type Props = {
    branches: { id: number; name: string; timezone: string }[];
    doctors: DoctorChipDoctor[];
    filters: Filters;
    bookingWindow: BookingWindow;
    dates: DateStripDate[];
    sessions: BookingSession[];
    server_time: string;
    selectedPatient: WalkInPatient | null;
    activeAppointments: ActiveAppointment[];
    bookingRules: { self_cancellation_cutoff_minutes: number };
    familyRelationships: { value: string; label: string }[];
    /** Mode ubah jadwal (query `reschedule_appointment_id`, D-131): pendaftaran lama; null = mode normal. */
    rescheduleAppointment: RescheduleAppointment | null;
};

type WalkInForm = WalkInNewPatient & {
    patient_mode: WalkInPatientMode;
    appointment_session_id: number | null;
    identity_verified: boolean;
};

type Query = Partial<
    Record<
        keyof Filters | 'patient_id' | 'reschedule_appointment_id',
        number | string
    >
>;

type Problem = { variant: 'danger' | 'warning'; message: string };

/** Teks D-118 butir 5 (pola design/05-ux-writing.md §8 "Gagal teknis"), dipakai juga varian petugas [D-129 butir 2h]. */
const SUBMIT_FAILED =
    'Gagal mengirim pendaftaran. Periksa koneksi lalu coba lagi.';

const NO_ALTERNATIVES =
    'Belum ada sesi lain dengan kuota untuk dokter ini. Coba pilih dokter atau tanggal lain.';

/** Kunjungan GET filter (pola D-107/D-118): state halaman (isian pasien baru) dipertahankan. */
function visit(query: Query, onSuccess?: () => void): void {
    router.get(
        create({ query }).url,
        {},
        {
            preserveScroll: true,
            preserveState: true,
            replace: true,
            onSuccess,
        },
    );
}

/** Body POST sesuai mode (D-128): field mode lain dilarang server (`prohibited`), jadi tidak dikirim. */
function payload(
    data: WalkInForm,
    patientId: number | null,
    isNewConfirmed: boolean,
) {
    const shared = {
        appointment_session_id: data.appointment_session_id,
        patient_mode: data.patient_mode,
        identity_verified: data.identity_verified,
    };
    const identity = {
        nik: data.nik,
        birth_date: data.birth_date,
        ...(isNewConfirmed && { confirm_new_patient: true }),
    };

    switch (data.patient_mode) {
        case 'existing':
            return { ...shared, patient_id: patientId };
        case 'family_member':
            return {
                ...shared,
                name: data.name,
                account_user_id: data.account_user_id,
                relationship_to_account: data.relationship_to_account,
                ...identity,
            };
        case 'offline':
            return {
                ...shared,
                name: data.name,
                phone: data.phone,
                ...identity,
            };
        default:
            return { ...shared, name: data.name, phone: data.phone };
    }
}

/**
 * `staff/walk-in/create` (domains/04-booking/ui.md §2.1, §2.6 (varian petugas), BOOK-18, domains/04-booking/spec.md §4.8, domains/04-booking/ui.md §1, D-15, D-128, D-129):
 * ≥1024px dua panel "Pilih sesi" + "Detail pendaftaran" (§2), <1024px satu kolom dengan pilih pasien paling atas dan
 * tombol menempel di bawah (§7). Pasien: cari seluruh pasien klinik atau "Pasien baru" (tiga mode); checkbox wajib
 * "Identitas pasien sudah dicek". Kuota penuh = alert + sesi alternatif dari flash `walkInAlternatives`; sukses =
 * flash `walkInBooking` → sheet varian petugas tanpa toast (domains/04-booking/ui.md §3.4).
 * Mode ubah jadwal (domains/04-booking/ui.md §2.1, D-131, teks D-143): judul "Ubah jadwal", kartu "Jadwal saat ini", pasien terkunci, tombol
 * "Ubah jadwal" → dialog konfirmasi pindah [D-35] → POST `staff.appointments.reschedule`; galat 422 (termasuk kuota penuh +
 * sesi alternatif) di panel; query `reschedule_appointment_id` ikut di setiap kunjungan filter agar mode bertahan.
 */
export default function WalkInCreate({
    branches,
    doctors,
    filters,
    bookingWindow,
    dates,
    sessions,
    selectedPatient,
    activeAppointments,
    bookingRules,
    familyRelationships,
    rescheduleAppointment,
}: Props) {
    const isMobile = useIsMobile();
    const reasonId = useId();
    const reschedule = rescheduleAppointment;
    const title = reschedule ? 'Ubah jadwal' : 'Daftar walk-in';
    const [confirmOpen, setConfirmOpen] = useState(false);

    // Breadcrumb dihitung setiap render: kunjungan preserveState tidak mengatur ulang props layout (D-46: judul top bar
    // <1024px = breadcrumb terakhir). Mode ubah jadwal: "Pendaftaran › Ubah jadwal" (pola D-142 butir 3).
    setLayoutProps({
        breadcrumbs: reschedule
            ? [
                  {
                      title: 'Pendaftaran',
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
    });
    const form = useForm<WalkInForm>({
        ...EMPTY_NEW_PATIENT,
        patient_mode: 'existing',
        appointment_session_id: null,
        identity_verified: false,
    });
    const { setData } = form;
    const [booking, setBooking] = useState<WalkInBooking | null>(null);
    const [summaryOpen, setSummaryOpen] = useState(false);
    const [alternatives, setAlternatives] = useState<
        AlternativeSession[] | null
    >(null);

    const [similar, setSimilar] = useState<SimilarPatients | null>(null);

    // Flash satu respons (D-128): sukses → sheet tanpa toast; kuota penuh → daftar sesi alternatif; pasien mirip → dialog (D-663).
    useEffect(() => {
        return router.on('flash', (event) => {
            const flash = (event as CustomEvent).detail?.flash ?? {};
            const success = flash.walkInBooking as WalkInBooking | undefined;
            const offered = flash.walkInAlternatives as
                | AlternativeSession[]
                | undefined;

            if (success) {
                // Redirect sukses membawa patient_id pasien itu: kembali ke mode "existing", isian baru dikosongkan.
                setData({
                    ...EMPTY_NEW_PATIENT,
                    patient_mode: 'existing',
                    appointment_session_id: null,
                    identity_verified: false,
                });
                setAlternatives(null);
                setBooking(success);
                setSummaryOpen(true);
            }

            if (offered) {
                setAlternatives(offered);
            }

            if (flash.similar_patients) {
                setSimilar(flash as SimilarPatients);
            }
        });
    }, [setData]);

    const mode = form.data.patient_mode;
    const existingPatient = mode === 'existing' ? selectedPatient : null;
    const patientName =
        mode === 'existing'
            ? (selectedPatient?.name ?? null)
            : form.data.name.trim() || null;
    const newPatientComplete =
        form.data.name.trim() !== '' &&
        (mode === 'family_member'
            ? form.data.account_user_id !== null
            : form.data.phone.trim() !== '');
    const session =
        sessions.find((item) => item.id === form.data.appointment_session_id) ??
        null;
    const branchName =
        branches.find((branch) => branch.id === filters.branch_id)?.name ?? '';
    const doctorName =
        doctors.find((doctor) => doctor.id === filters.doctor_id)
            ?.display_name ?? '';

    function activeAppointmentOf(sessionId: number): ActiveAppointment | null {
        if (existingPatient === null) {
            return null;
        }

        return (
            activeAppointments.find(
                (appointment) =>
                    appointment.patient_id === existingPatient.id &&
                    appointment.appointment_session_id === sessionId,
            ) ?? null
        );
    }

    /** Urutan domains/04-booking/ui.md §4.1, domains/04-booking/backend.md §3: pesan server lebih dulu (DL-35), lalu deteksi dini klien. */
    function currentProblem(): Problem | null {
        // `patient_id` bukan isian form (dikirim lewat transform), jadi galatnya dibaca sebagai kunci bebas.
        const errors: Partial<Record<string, string>> = form.errors;
        // `status` = galat bisnis ubah jadwal (D-131).
        const serverMessage =
            errors.appointment_session_id ??
            errors.patient_id ??
            errors.status ??
            form.errors.patient_mode ??
            form.errors.identity_verified;

        if (serverMessage) {
            return { variant: 'danger', message: serverMessage };
        }

        if (session === null) {
            return null;
        }

        const active = activeAppointmentOf(session.id);

        if (existingPatient !== null && active !== null) {
            return {
                variant: 'danger',
                message: `${existingPatient.name} sudah terdaftar di sesi ini (${active.status_label})`,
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

    const problem = currentProblem();
    // Urutan alasan nonaktif D-129 butir 2e.
    const reason =
        mode === 'existing' && existingPatient === null
            ? 'Pilih pasien dulu'
            : mode !== 'existing' && !newPatientComplete
              ? 'Lengkapi data pasien baru dulu'
              : session === null
                ? 'Pilih sesi dulu'
                : problem?.variant === 'danger' || !session.can_book
                  ? 'Pilih sesi lain atau ganti pasien dulu'
                  : !form.data.identity_verified
                    ? 'Centang "Identitas pasien sudah dicek" dulu'
                    : null;

    /** Filter efektif + pasien terpilih (+ mode ubah jadwal) yang dikirim ulang saat dokter/tanggal berganti. */
    function selection(
        patientId: number | null = existingPatient?.id ?? null,
        keepReschedule = true,
    ): Query {
        return {
            ...(filters.branch_id !== null && { branch_id: filters.branch_id }),
            ...(filters.doctor_id !== null && { doctor_id: filters.doctor_id }),
            date: filters.date,
            ...(patientId !== null && { patient_id: patientId }),
            ...(keepReschedule &&
                reschedule && { reschedule_appointment_id: reschedule.id }),
        };
    }

    /** Ganti tanggal/dokter/cabang: sesi lama tidak lagi tampil, jadi pilihan sesi dan masalahnya dihapus. */
    function changeFilters(query: Query, onSuccess?: () => void): void {
        form.setData('appointment_session_id', null);
        form.clearErrors();
        setAlternatives(null);
        visit(query, onSuccess);
    }

    /** Ganti pasien: props `selectedPatient`/`activeAppointments` dari server; cek identitas diulang [domains/04-booking/spec.md §4.8]. */
    function changePatient(patientId: number | null): void {
        form.setData('identity_verified', false);
        form.clearErrors();
        setAlternatives(null);
        visit(selection(patientId));
    }

    function changeMode(next: WalkInPatientMode): void {
        form.setData({
            ...form.data,
            ...EMPTY_NEW_PATIENT,
            patient_mode: next,
            identity_verified: false,
        });
        form.clearErrors();
    }

    function selectSession(id: number): void {
        form.setData('appointment_session_id', id);
        form.clearErrors();
        setAlternatives(null);
    }

    /** Klik sesi alternatif: pindah ke tanggalnya lalu sesi itu terpilih; POST ulang memeriksa ulang (D-128). */
    function selectAlternative(alternative: AlternativeSession): void {
        changeFilters(
            {
                ...selection(),
                branch_id: alternative.branch_id,
                doctor_id: alternative.doctor_id,
                date: sessionLocalDate(
                    alternative.starts_at,
                    alternative.branch_timezone,
                ),
            },
            () => form.setData('appointment_session_id', alternative.id),
        );
    }

    /** × dan Esc: sesi yang baru didaftarkan tidak lagi terpilih; pasien dan filter tetap (pola D-119 butir 2). */
    function changeSummaryOpen(open: boolean): void {
        setSummaryOpen(open);
    }

    /**
     * "Daftarkan pasien lain": semua pilihan pasien dibersihkan (domains/04-booking/ui.md §2.6, D-129 butir 2h); dari mode ubah
     * jadwal kembali ke mode walk-in biasa.
     */
    function registerAnother(): void {
        setSummaryOpen(false);
        form.setData({
            ...EMPTY_NEW_PATIENT,
            patient_mode: 'existing',
            appointment_session_id: null,
            identity_verified: false,
        });
        form.clearErrors();
        visit(selection(null, false));
    }

    function submitFailed(): false {
        toast.error(SUBMIT_FAILED, { duration: Infinity });

        return false;
    }

    /** Dialog pasien mirip tetap terbuka selama penegasan dikirim, lalu tertutup kecuali server menahan lagi. */
    function submit(isNewConfirmed = false): void {
        form.transform((data) =>
            payload(data, existingPatient?.id ?? null, isNewConfirmed),
        );
        form.post(store().url, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => setSimilar(null),
            onError: (errors) => {
                if (!('similar_patient' in errors)) {
                    setSimilar(null);
                }
            },
            onNetworkError: () => {
                setSimilar(null);

                return submitFailed();
            },
            onHttpException: () => {
                setSimilar(null);

                return submitFailed();
            },
        });
    }

    /** "Pakai data ini": kandidat menjadi pasien terpilih lewat jalur pasien lama; petugas mengecek identitas lalu menyimpan. */
    function selectSimilar(patient: WalkInPatient): void {
        setSimilar(null);
        changeMode('existing');
        visit(selection(patient.id));
    }

    function clearNik(): void {
        setSimilar(null);
        form.setData('nik', '');
    }

    /** Galat `reason` lama tidak ikut terbawa saat dialog dibuka lagi. */
    function openConfirm(): void {
        form.clearErrors();
        setConfirmOpen(true);
    }

    /**
     * Konfirmasi dialog pindah (D-35, D-434): body `appointment_session_id` + `reason` (D-131) + field pop-up Kirim WhatsApp (D-847,
     * D-856); jadwal lama dibatalkan server. Dialog tetap terbuka selama kirim agar galat `reason` dan `whatsapp_*` tampil di dalam
     * dialog; galat lain tampil di panel, jadi dialog ditutup.
     */
    function submitReschedule(
        reason: string,
        whatsappFields: Record<string, unknown>,
    ): void {
        if (reschedule === null) {
            return;
        }

        form.transform((data) => ({
            appointment_session_id: data.appointment_session_id,
            reason,
            ...whatsappFields,
        }));
        form.post(rescheduleRoute(reschedule.id).url, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => setConfirmOpen(false),
            onError: (errors) => {
                if (
                    errors.reason === undefined &&
                    whatsappError(errors) === undefined
                ) {
                    setConfirmOpen(false);
                }
            },
            onNetworkError: () => {
                setConfirmOpen(false);

                return submitFailed();
            },
            onHttpException: () => {
                setConfirmOpen(false);

                return submitFailed();
            },
        });
    }

    const patientField = (
        <WalkInPatientField
            selectedPatient={existingPatient}
            locked={reschedule !== null}
            mode={mode}
            newPatient={form.data}
            errors={Object.fromEntries(
                NEW_PATIENT_FIELDS.map((field) => [field, form.errors[field]]),
            )}
            familyRelationships={familyRelationships}
            onSelectPatient={(patient) => changePatient(patient.id)}
            onChangePatient={() => changePatient(null)}
            onModeChange={changeMode}
            onNewPatientChange={(data) => {
                form.setData({ ...form.data, ...data });
                form.clearErrors(
                    ...(Object.keys(data) as (keyof WalkInForm)[]),
                );
            }}
        />
    );

    const problemAlert = problem && (
        <Alert variant={problem.variant} data-test="booking-alert">
            <AlertTitle>{problem.message}</AlertTitle>
            {problem.variant === 'danger' && alternatives !== null && (
                <AlertDescription className="flex flex-col gap-2">
                    {alternatives.length === 0 ? (
                        <p>{NO_ALTERNATIVES}</p>
                    ) : (
                        <div
                            data-test="walk-in-alternatives"
                            className="flex flex-col gap-2"
                        >
                            <p className="font-medium">
                                Sesi lain yang masih tersedia
                            </p>
                            <ul className="flex flex-col gap-2">
                                {alternatives.map((alternative) => (
                                    <li key={alternative.id}>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            data-test={`walk-in-alternative-${alternative.id}`}
                                            className="h-auto min-h-11 w-full flex-col items-start gap-0.5 bg-card py-2 text-left md:min-h-10"
                                            onClick={() =>
                                                selectAlternative(alternative)
                                            }
                                        >
                                            <span className="text-sm font-medium tabular-nums">
                                                {formatWeekdayDayMonth(
                                                    alternative.starts_at,
                                                    alternative.branch_timezone,
                                                )}{' '}
                                                ·{' '}
                                                {formatSessionTime(alternative)}
                                            </span>
                                            <span className="text-xs text-muted-foreground tabular-nums">
                                                {alternative.remaining_capacity}{' '}
                                                sisa
                                            </span>
                                        </Button>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}
                </AlertDescription>
            )}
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

    const checklist = (
        <BookingChecklist
            variant="staff"
            patientName={patientName}
            cutoffMinutes={bookingRules.self_cancellation_cutoff_minutes}
            identityChecked={form.data.identity_verified}
            onIdentityCheckedChange={(checked) =>
                form.setData('identity_verified', checked)
            }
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
                onClick={reschedule ? openConfirm : () => submit()}
            >
                {reschedule ? 'Ubah jadwal' : 'Daftarkan pasien'}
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
                            changeFilters({
                                branch_id: Number(value),
                                ...(existingPatient && {
                                    patient_id: existingPatient.id,
                                }),
                                ...(reschedule && {
                                    reschedule_appointment_id: reschedule.id,
                                }),
                            })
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
                onDateChange={(date) => changeFilters({ ...selection(), date })}
                doctors={doctors}
                branchName={branchName}
                doctorId={filters.doctor_id}
                onDoctorChange={(doctorId) =>
                    changeFilters({ ...selection(), doctor_id: doctorId })
                }
                sessions={sessions}
                selectedSessionId={form.data.appointment_session_id}
                onSelectSession={selectSession}
                registeredPatientName={(sessionId) =>
                    existingPatient !== null && activeAppointmentOf(sessionId)
                        ? existingPatient.name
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
            {/* <1024px h1 ada di top bar (D-46); h1 ini hanya ≥1024px [D-129 butir 2a]. */}
            <h1 className="hidden text-2xl font-semibold lg:block">{title}</h1>
            <p className="text-base text-muted-foreground">
                {reschedule
                    ? `Pilih sesi baru untuk ${reschedule.patient_name}. Jadwal lama langsung dibatalkan setelah dipindahkan.`
                    : 'Cari atau buat pasien, lalu pilih dokter dan sesi. Pasien langsung terdaftar dan mendapat nomor antrean.'}
            </p>
        </header>
    );

    const successSheet = booking && (
        <BookingSummarySheet
            variant="staff"
            open={summaryOpen}
            onOpenChange={changeSummaryOpen}
            onCloseAutoFocus={focusSubmitArea}
            onRegisterAnother={registerAnother}
            appointment={booking.appointment}
            queue={booking.queue}
            temporaryAccountMessage={booking.temporary_account_message}
            rescheduleAppointmentId={reschedule?.id ?? null}
        />
    );

    const currentCard = reschedule && (
        <RescheduleCurrentCard appointment={reschedule} />
    );

    // `reason` bukan field form walk-in; galatnya hanya ada pada POST ubah jadwal.
    const reasonError = (form.errors as Partial<Record<string, string>>).reason;
    const confirmWhatsappError = whatsappError(form.errors);

    const confirmDialog = reschedule && session && (
        <RescheduleConfirmDialog
            open={confirmOpen}
            onOpenChange={setConfirmOpen}
            onConfirm={submitReschedule}
            onCloseAutoFocus={focusSubmitArea}
            reasonError={reasonError}
            whatsappError={confirmWhatsappError}
            processing={form.processing}
            appointmentId={reschedule.id}
            patientName={reschedule.patient_name}
            referenceNumber={reschedule.reference_number}
            session={session}
        />
    );

    const similarDialog = (
        <SimilarPatientsDialog
            similar={similar}
            processing={form.processing}
            onClose={() => setSimilar(null)}
            onUsePatient={selectSimilar}
            onConfirmNew={() => submit(true)}
            onClearNik={clearNik}
            onCloseAutoFocus={focusSubmitArea}
        />
    );

    if (isMobile) {
        // domains/04-booking/ui.md §2.1: pasien → dokter → tanggal → sesi → (alert) detail → tombol menempel di bawah layar.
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
                        {checklist}
                    </section>

                    <div
                        data-test="booking-submit-bar"
                        className="sticky bottom-0 z-10 -mx-4 mt-auto -mb-4 flex flex-col gap-2 border-t border-border bg-card px-4 pt-3 pb-[calc(--spacing(3)+env(safe-area-inset-bottom))] md:-mx-6 md:-mb-6 md:px-6"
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
                {confirmDialog}
                {similarDialog}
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
                        {checklist}
                        {submitBlock}
                    </Card>
                </div>
            </div>

            {successSheet}
            {confirmDialog}
            {similarDialog}
        </>
    );
}

WalkInCreate.layout = {
    breadcrumbs: [
        {
            title: 'Daftar walk-in',
            href: create(),
        },
    ],
};
