/**
 * Kontrak tipe kalender dashboard asisten (D-306..D-311, F0b).
 *
 * Satu-satunya sumber nama props halaman `staff/assistant-dashboard` dan respons JSON panel. Bentuk persisnya ada di
 * `project_doc/03-system-design.md` §2.2 "Kontrak kalender dashboard asisten"; tampilannya di `design/04` §14–§19.
 * Hanya tipe: tidak ada logika dan tidak ada nilai runtime. Nama kunci mengikuti Resource server (snake_case di dalam
 * objek, camelCase pada props tingkat atas seperti dashboard lama). Mengubah nama di sini wajib mengubah dokumen itu.
 *
 * Tidak diekspor lewat `types/index.ts` (tipe domain halaman): impor langsung dari `@/types/assistant-calendar`.
 */
import type { WalkInPatient } from '@/components/booking/walk-in-patient-field';
import type {
    WalkInBookingSummary,
    WalkInQueueEntry,
} from '@/components/booking/booking-summary-sheet';
import type { EnumOption } from '@/components/family-members/family-member-sheets';
import type { StaffMedicalFile } from '@/components/medical-files/medical-file';
import type { SessionDoctor } from '@/components/sessions/session-options';

// ---------------------------------------------------------------------------
// Nilai enum (nilai backed enum; label selalu dari server)
// ---------------------------------------------------------------------------

/** `App\Enums\AppointmentStatus` (11-glossary §5.1). Kalender hanya menampilkan `CalendarAppointmentStatus`. */
export type AppointmentStatusValue =
    | 'pending_approval'
    | 'rejected'
    | 'registered'
    | 'waiting'
    | 'in_service'
    | 'late'
    | 'no_show'
    | 'completed'
    | 'cancelled';

/** Status baris antrean yang tampil sebagai kartu pasien (himpunan `StaffQueueData::ROW_STATUSES`). */
export type CalendarAppointmentStatus = Extract<
    AppointmentStatusValue,
    'registered' | 'waiting' | 'in_service' | 'late' | 'completed' | 'no_show'
>;

/** `App\Enums\AppointmentSource`. */
export type AppointmentSourceValue = 'online' | 'offline';

/** `App\Enums\SessionState`; sesi `cancelled` tidak dikirim ke kalender. */
export type CalendarSessionState = 'open' | 'closed';

/** Tampilan kalender (query `view`). */
export type CalendarView = 'day' | 'week';

/** Tujuh field teks catatan yang boleh didelegasikan; `internal_note` dan `odontogram` tidak ada di wizard (D-308). */
export type MedicalRecordTextField =
    | 'complaint'
    | 'findings'
    | 'diagnosis'
    | 'treatment'
    | 'medication'
    | 'summary'
    | 'recommendation';

// ---------------------------------------------------------------------------
// Props halaman `staff/assistant-dashboard` (GET /staff/dashboard, peran asisten)
// ---------------------------------------------------------------------------

/** Nilai query yang berlaku setelah bawaan; `week` selalu punya `doctor_id` bila ada dokter. */
export type CalendarFilters = {
    /** `Y-m-d` di zona sumbu. */
    date: string;
    view: CalendarView;
    doctor_id: number | null;
};

/** Dokter di filter "Dokter" (sama bentuk `handledDoctors` dashboard lama). */
export type CalendarDoctor = SessionDoctor;

/** Pendaftaran di dalam blok sesi; whitelist tanpa NIK, HP, akun, alasan, atau data klinis. */
export type CalendarAppointment = {
    id: number;
    queue_number: number;
    patient_name: string;
    medical_record_number: string;
    status: CalendarAppointmentStatus;
    status_label: string;
    source: AppointmentSourceValue;
    source_label: string;
    /** Label pendek untuk chip kartu: "Online" / "Langsung" (`AppointmentSource::shortLabel()`, D-312 U3 (4)). */
    source_short_label: string;
};

/** Apakah ruang kosong di blok sesi bisa diklik untuk walk-in (D-309); `reason` null bila tersedia. */
export type CalendarWalkInAvailability = {
    available: boolean;
    reason: string | null;
};

/** Satu sesi pada satu kolom; `start_minute`/`end_minute` sudah dipotong ke hari kolom (0–1440) di zona sumbu. */
export type CalendarSession = {
    id: number;
    doctor_id: number;
    doctor_name: string;
    branch_id: number;
    branch_name: string;
    branch_timezone: string;
    /** Tanggal mulai sesi di zona cabangnya (`Y-m-d`), untuk form walk-in. */
    local_date: string;
    /** ISO-8601 UTC mikrodetik. */
    starts_at: string;
    ends_at: string;
    /** Menit sejak 00.00 tanggal kolom di zona sumbu. */
    start_minute: number;
    end_minute: number;
    /** Sesi dipotong pada awal/akhir hari kolom (lintas tengah malam, D-311 (1)). */
    continues_before: boolean;
    continues_after: boolean;
    state: CalendarSessionState;
    state_label: string;
    is_running: boolean;
    is_finished: boolean;
    capacity: number;
    filled_capacity: number;
    remaining_capacity: number;
    walk_in: CalendarWalkInAvailability;
    /** Urut `queue_number`, lalu `id`. */
    appointments: CalendarAppointment[];
};

/**
 * Cuti/libur (`schedule_exceptions`) dokter yang beririsan dengan hari kolom (R0 W3). `date` = tanggal lokal cabang;
 * `start_minute`/`end_minute` = irisan hari itu dengan hari kolom di zona sumbu (0–1440; zona sama = seluruh hari).
 */
export type CalendarException = {
    /** `Y-m-d`, tanggal lokal cabang. */
    date: string;
    doctor_id: number;
    branch_id: number;
    branch_name: string;
    reason: string | null;
    start_minute: number;
    end_minute: number;
};

/** `day`: satu kolom per dokter (`doctor-{id}`); `week`: satu kolom per hari (`day-{Y-m-d}`) untuk satu dokter. */
export type CalendarColumn = {
    key: string;
    /** Tanggal kolom (`Y-m-d`). */
    date: string;
    doctor: { id: number; display_name: string };
    /** Jumlah kartu pasien di kolom ("Pasien hari ini: N"). */
    patient_count: number;
    sessions: CalendarSession[];
    exceptions: CalendarException[];
};

/** Rentang jam sumbu (jam penuh 0–24; `end_hour > start_hour`). */
export type CalendarAxis = {
    start_hour: number;
    end_hour: number;
};

export type AssistantCalendar = {
    /** Zona sumbu = zona cabang pertama dalam scope. */
    timezone: string;
    /** Hari ini (`Y-m-d`) di zona sumbu. */
    today: string;
    axis: CalendarAxis;
    /** Pendaftaran berstatus baris antrean pada sesi yang tampil ("N janji temu"). */
    appointment_count: number;
    columns: CalendarColumn[];
};

/** Props Inertia `staff/assistant-dashboard` (03-system-design §2.2). */
export type AssistantDashboardProps = {
    /** BOOK-17; definisi D-123 tidak berubah. */
    pendingApprovalsReminderCount: number;
    calendarFilters: CalendarFilters;
    calendarDoctors: CalendarDoctor[];
    /** Opsi "Hubungan keluarga" untuk `WalkInPatientField` (tanpa `self`). */
    familyRelationships: EnumOption[];
    /** Bentuk persis `WalkInController::create`; batas pembatalan di checklist panel walk-in (P-Q1). */
    bookingRules: { self_cancellation_cutoff_minutes: number };
    calendar: AssistantCalendar;
};

// ---------------------------------------------------------------------------
// JSON panel detail: GET /staff/calendar/appointments/{appointment}
// ---------------------------------------------------------------------------

/** Flag aksi status; tiap flag = aturan status DAN Policy-nya (pola `QueueAppointmentResource`). */
export type CalendarAppointmentActions = {
    check_in: boolean;
    call: boolean;
    complete: boolean;
    /** Alasan dari server saat `complete` false (ditampilkan apa adanya di bawah tombol "Selesai"); null bila `complete` true. */
    complete_reason: string | null;
    mark_no_show: boolean;
    restore: boolean;
    cancel: boolean;
};

/**
 * Mode simpan wizard (D-308, D-312 U2):
 * - `direct`: delegasi berlaku; `direct_fields` disimpan langsung (PATCH), sisanya dikirim sebagai permintaan
 *   perubahan (`request_fields`) sesudah PATCH;
 * - `request_change`: tanpa delegasi dan catatan sudah ada; semua field lewat permintaan perubahan;
 * - `unavailable`: tanpa delegasi dan catatan belum ada; Simpan nonaktif (OQ-67).
 */
export type WizardMode = 'direct' | 'request_change' | 'unavailable';

/** Isi catatan saat ini (prefill); tanpa `internal_note`. */
export type CalendarMedicalRecord = Record<
    MedicalRecordTextField,
    string | null
>;

/** Visibilitas per bagian catatan (`MedicalRecordField`), tanpa `internal_note` dan `odontogram`. */
export type CalendarRecordFieldVisibility = {
    key: MedicalRecordTextField;
    label: string;
    is_visible_to_patient: boolean;
};

export type CalendarLatestChangeRequest = {
    id: number;
    status: string;
    status_label: string;
};

/** Flag dan data wizard pemeriksaan di JSON detail. Saat `active = false`: `mode` null, data kosong. */
export type CalendarWizard = {
    active: boolean;
    /** Alasan wizard tidak aktif (mis. kunjungan belum ada); null bila aktif. */
    reason: string | null;
    mode: WizardMode | null;
    /** Disimpan langsung (PATCH): gabungan `allowed_fields` delegasi berlaku ∩ `DELEGABLE_FIELDS`; kosong di luar mode `direct`. */
    direct_fields: MedicalRecordTextField[];
    /** Dikirim sebagai permintaan perubahan (POST), sesudah PATCH; field di luar kedua daftar hanya-baca. */
    request_fields: MedicalRecordTextField[];
    /** `VisitPolicy::updateVisibility`; terpisah dari `mode`. */
    can_manage_visibility: boolean;
    /** `VisitPolicy::manageMedicalFiles`; terpisah dari `mode`. */
    can_manage_files: boolean;
    has_record: boolean;
    /** Catatan ada dan minimal satu field teks berisi; dasar tombol hijau "Edit catatan pemeriksaan" (D-312 U3 (2)). */
    has_content: boolean;
    record_version: number | null;
    record: CalendarMedicalRecord | null;
    fields: CalendarRecordFieldVisibility[];
    latest_change_request: CalendarLatestChangeRequest | null;
    /** Hanya bila `can_manage_files`. */
    files: StaffMedicalFile[];
};

/** Respons detail (datar, tanpa pembungkus `data`); whitelist D-132: tanpa NIK/HP/alamat/tanggal lahir. */
export type CalendarAppointmentDetail = {
    id: number;
    reference_number: string;
    source: AppointmentSourceValue;
    source_label: string;
    status: AppointmentStatusValue;
    status_label: string;
    queue_number: number | null;
    rejection_reason: string | null;
    cancellation_reason: string | null;
    patient_name: string;
    medical_record_number: string;
    session_id: number;
    doctor_name: string;
    branch_name: string;
    branch_timezone: string;
    starts_at: string;
    ends_at: string;
    visit_id: number | null;
    /** Relatif; null bila kunjungan belum ada atau `VisitPolicy::view` menolak (OQ-25). */
    visit_url: string | null;
    /** Relatif; null bila `PatientPolicy::viewForStaff` menolak (D-132). */
    patient_url: string | null;
    actions: CalendarAppointmentActions;
    wizard: CalendarWizard;
};

// ---------------------------------------------------------------------------
// JSON panel riwayat: GET /staff/calendar/appointments/{appointment}/visit-history
// ---------------------------------------------------------------------------

export type CalendarVisitHistoryItem = {
    id: number;
    /** ISO-8601 UTC. */
    started_at: string;
    doctor_name: string;
    branch_name: string;
    branch_timezone: string;
    /** Relatif; null bila `VisitPolicy::view` menolak. */
    visit_url: string | null;
    /** Null bila kunjungan belum punya catatan; tanpa `internal_note`. */
    record: CalendarMedicalRecord | null;
};

/** Maksimal 10 kunjungan, terbaru dulu; `total` = seluruh kunjungan yang boleh dilihat. */
export type CalendarVisitHistory = {
    visits: CalendarVisitHistoryItem[];
    total: number;
};

// ---------------------------------------------------------------------------
// JSON walk-in: POST /staff/walk-in (Accept: application/json)
// ---------------------------------------------------------------------------

/** `flash.walkInBooking` / `{booking}` (D-128). */
export type CalendarWalkInBooking = {
    appointment: WalkInBookingSummary;
    queue: WalkInQueueEntry[];
    temporary_account_message: string | null;
};

/** Respons 201. */
export type CalendarWalkInStored = {
    booking: CalendarWalkInBooking;
};

/** Sesi alternatif pada 422 kapasitas penuh (DL-42, `WalkInAlternativeSessionResource`). */
export type CalendarWalkInAlternative = {
    id: number;
    doctor_id: number;
    branch_id: number;
    starts_at: string;
    ends_at: string;
    state: CalendarSessionState;
    capacity: number;
    filled_capacity: number;
    remaining_capacity: number;
    doctor_name: string;
    branch_name: string;
    branch_timezone: string;
    state_label: string;
    is_running: boolean;
    is_finished: boolean;
    is_full: boolean;
    can_book: boolean;
};

/** Respons 422 (validasi atau kapasitas penuh; `alternativeSessions` hanya pada kapasitas penuh). */
export type CalendarWalkInError = {
    message: string;
    errors: Partial<Record<string, string[]>>;
    alternativeSessions?: CalendarWalkInAlternative[];
};

/** Pasien terpilih di panel walk-in (hasil `GET staff/walk-in/patients`). */
export type CalendarWalkInPatient = WalkInPatient;

// ---------------------------------------------------------------------------
// Antarmuka komponen `CalendarPanels` (panel bertumpuk, milik worker panel)
// ---------------------------------------------------------------------------

/** Langkah wizard 1–4 (D-308). */
export type WizardStep = 1 | 2 | 3 | 4;

/**
 * Ringkasan sesi yang dibawa entri walk-in (R0 W5): sesi kalender, atau sesi alternatif dari 422 kapasitas penuh yang
 * tidak tampil di kalender. Bidang bersama dipakai ringkasan sesi (dokter, cabang, jam, kuota).
 */
export type CalendarWalkInSession = CalendarSession | CalendarWalkInAlternative;

/** Satu panel di tumpukan. `detail` selalu paling bawah bila ada; `walk-in` berdiri sendiri. */
export type CalendarPanelEntry =
    | { type: 'detail'; appointment_id: number }
    | { type: 'wizard'; appointment_id: number; start_step?: WizardStep }
    | { type: 'history'; appointment_id: number }
    | { type: 'walk-in'; session: CalendarWalkInSession };

/** Tumpukan panel terbuka, panel teratas di elemen terakhir; kosong = semua tertutup. Dimiliki halaman. */
export type CalendarPanelsState = {
    stack: CalendarPanelEntry[];
    /** Pemicu panel pertama; fokus kembali ke sini saat seluruh tumpukan tertutup. */
    trigger: HTMLElement | null;
};

/** Pemicu yang dipanggil kalender (kartu pasien, ruang kosong); diimplementasikan halaman lewat `onStateChange`. */
export type CalendarPanelsOpeners = {
    openAppointment: (id: number, trigger?: HTMLElement | null) => void;
    openWalkIn: (
        session: CalendarSession,
        trigger?: HTMLElement | null,
    ) => void;
};

export type CalendarPanelsProps = {
    state: CalendarPanelsState;
    /** Zona sumbu kalender (`calendar.timezone`). */
    timezone: string;
    familyRelationships: EnumOption[];
    /** `bookingRules.self_cancellation_cutoff_minutes` halaman, untuk `BookingChecklist` panel walk-in (P-Q1). */
    cancellationCutoffMinutes: number;
    /** Panel mengganti tumpukan (membuka wizard/riwayat di atas detail, menutup panel teratas). */
    onStateChange: (next: CalendarPanelsState) => void;
    /** Seluruh tumpukan ditutup (tombol "×", overlay, atau Esc pada panel terakhir). */
    onClose: () => void;
    /**
     * Data berubah (status, catatan, lampiran, walk-in): halaman memuat ulang kalender. Walk-in sukses mengirim `id`
     * pendaftaran baru agar kartunya disorot "Baru" (P-Q3); selain itu tanpa argumen.
     */
    onChanged: (highlightAppointmentId?: number) => void;
    /**
     * Dipanggil `true` di awal rantai simpan dan `false` di akhirnya; kalender menjeda reload periodik selama `true`
     * (03-system-design §2.2 "Penyimpanan wizard").
     */
    onSavingChange: (saving: boolean) => void;
};
