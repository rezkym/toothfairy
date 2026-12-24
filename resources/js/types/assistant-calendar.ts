/**
 * Kontrak tipe kalender dashboard asisten (D-306..D-311, F0b; v2 D-313..D-322, G0 1 Des 2026).
 *
 * Satu-satunya sumber nama props halaman `staff/assistant-dashboard` dan respons JSON panel. Bentuk persisnya ada di
 * `domains/08-assistant-calendar/backend.md` §5 "Resource & props Inertia"; tampilannya di `domains/08-assistant-calendar/ui-calendar-grid.md` dan `ui-panels.md`.
 * Hanya tipe: tidak ada logika dan tidak ada nilai runtime. Nama kunci mengikuti Resource server (snake_case di dalam
 * objek, camelCase pada props tingkat atas seperti dashboard lama). Mengubah nama di sini wajib mengubah dokumen itu.
 *
 * Tidak diekspor lewat `types/index.ts` (tipe domain halaman): impor langsung dari `@/types/assistant-calendar`.
 *
 * Field v2 (D-313..D-323) wajib: server B2 selalu mengirimnya; tanda opsional sementara F1 dihapus pada putaran
 * integrasi (G0-LAPORAN §7 no. 7).
 */
import type {
    WalkInBookingSummary,
    WalkInQueueEntry,
} from '@/components/booking/booking-summary-sheet';
import type { EnumOption } from '@/components/family-members/family-member-sheets';
import type { StaffMedicalFile } from '@/components/medical-files/medical-file';
import type { SessionDoctor } from '@/components/sessions/session-options';
import type { TreatmentChoice } from '@/components/visits/staff-visit';
import type {
    NeedsAttention,
    NeedsAttentionSessionRow,
} from '@/types/needs-attention';

// ---------------------------------------------------------------------------
// Nilai enum (nilai backed enum; label selalu dari server)
// ---------------------------------------------------------------------------

/** `App\Enums\AppointmentStatus` (domains/04-booking/spec.md §6). Kalender hanya menampilkan `CalendarAppointmentStatus`. */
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

/** Pendaftaran berantrean di pita sesi (satu kotak, D-313); whitelist tanpa NIK, HP, akun, alasan, atau data klinis. */
export type CalendarAppointment = {
    id: number;
    /** Penanda jenis kotak (D-315): selalu `false` untuk pendaftaran berantrean. */
    is_pending: false;
    /** Nomor yang tampil; tidak pernah berubah (urut ulang hanya mengubah `sort_order`). */
    queue_number: number;
    /** Posisi antrean (D-317 (i)); kalender mengurutkan menurut ini lalu `id`, sama layar Antrean. */
    sort_order: number;
    patient_name: string;
    medical_record_number: string;
    status: CalendarAppointmentStatus;
    status_label: string;
    source: AppointmentSourceValue;
    source_label: string;
    /**
     * Label pendek "Online" / "Langsung" (`AppointmentSource::shortLabel()`, D-312 U3 (4)). Sejak D-318 tidak tampil di
     * kotak; tetap dipakai `aria-label` dan panel daftar sesi.
     */
    source_short_label: string;
    /** Boleh diurutkan ulang di sesinya (D-316 (3)): status Terdaftar/Menunggu/Terlambat **dan** `can('reorder', sesi)`. */
    can_reorder: boolean;
    /**
     * Boleh dipindah ke sesi lain (D-316 (3)): status Terdaftar/Terlambat **dan** `can('rescheduleForStaff')` **dan** tanpa
     * pengganti `pending_approval` (`RescheduleAppointment.php:34-36`).
     */
    can_reschedule: boolean;
    /** `can_reorder || can_reschedule`; kotak tanpa ini tidak bisa diambil (kursor biasa, tanpa sensor drag). */
    can_drag: boolean;
};

/**
 * Pendaftaran menunggu persetujuan di pita sesi (kotak putus-putus, D-315). Tanpa nomor antrean (BOOK-14) dan tidak
 * bisa di-drag. Dikirim terpisah (`CalendarSession.pending_appointments`) dan selalu tampil **setelah** kotak berantrean.
 */
export type CalendarPendingAppointment = {
    id: number;
    is_pending: true;
    queue_number: null;
    patient_name: string;
    medical_record_number: string;
    status: Extract<AppointmentStatusValue, 'pending_approval'>;
    status_label: string;
    source: AppointmentSourceValue;
    source_label: string;
    source_short_label: string;
    /** ISO-8601 UTC waktu daftar (`created_at`); dasar urutan pending (lalu `id`). */
    submitted_at: string;
    /** `can('approve')` **dan** sesi `open` dan belum selesai (aturan `ApproveAppointment.php:41-43`). */
    can_approve: boolean;
    /** `can('reject')` (`AppointmentPolicy.php:102`). */
    can_reject: boolean;
    can_drag: false;
    /** Permintaan ubah jadwal pasien (`rescheduled_from_appointment_id` tidak null): label "Pindah jadwal" (D-323). */
    is_reschedule_request: boolean;
};

/** Satu kotak di pita sesi: berantrean atau menunggu persetujuan; dibedakan `is_pending`. */
export type CalendarSessionBox =
    | CalendarAppointment
    | CalendarPendingAppointment;

/**
 * Apakah sesi ini bisa menerima pindahan jadwal (tujuan drag dan pilihan di dialog "Pindahkan…", D-316). Server:
 * pengguna boleh `rescheduleForStaff` (sekali per respons) **dan** `state = open` **dan** belum lewat `ends_at` **dan**
 * `remaining_capacity > 0`. `reason` null bila tersedia, selain itu satu kalimat server (urutan alasan sama walk-in:
 * forbidden → closed → finished → full). Sesi asal dan duplikat pasien diperiksa klien/422 server, bukan di sini.
 */
export type CalendarMoveTarget = {
    available: boolean;
    reason: string | null;
};

/** Apakah ruang kosong di blok sesi bisa diklik untuk walk-in (D-309); `reason` null bila tersedia. */
export type CalendarWalkInAvailability = {
    available: boolean;
    reason: string | null;
};

/** Satu sesi pada satu kolom; `start_minute`/`end_minute` sudah dipotong ke hari kolom (0–1440) di zona sumbu. */
export type CalendarSession = {
    id: number;
    doctor_name: string;
    branch_name: string;
    branch_timezone: string;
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
    capacity: number;
    filled_capacity: number;
    remaining_capacity: number;
    walk_in: CalendarWalkInAvailability;
    /** Tujuan pindah jadwal (D-316). */
    move_target: CalendarMoveTarget;
    /** `can('reorder', sesi)` (`AppointmentSessionPolicy::reorder`, sekali per respons); dasar urut ulang di pita dan panel. */
    can_reorder: boolean;
    /** Menit jadwal mundur aktif sesi; `null` bila tidak ada (domains/08-assistant-calendar/backend.md §5, D-717). */
    delay_minutes: number | null;
    /**
     * Jumlah pasien Terdaftar, Terlambat, dan Menunggu sejak `ends_at` sampai hari sesi berakhir; `null` bila sesi belum melewati jam praktik
     * atau tidak ada yang tersisa (domains/08-assistant-calendar/backend.md §5, D-523, D-783).
     */
    past_hours_unserved_count: number | null;
    /** Pendaftaran berantrean, urut `sort_order` lalu `id` (D-317 (i)); semua dikirim (tidak dipotong "+N"). */
    appointments: CalendarAppointment[];
    /** Pendaftaran `pending_approval` sesi ini, urut `submitted_at` lalu `id` (D-315); tampil setelah `appointments`. */
    pending_appointments: CalendarPendingAppointment[];
};

/**
 * Cuti/libur (`schedule_exceptions`) dokter yang beririsan dengan hari kolom (R0 W3).
 * `start_minute`/`end_minute` = irisan hari lokal cabang itu dengan hari kolom di zona sumbu (0–1440; zona sama = seluruh hari).
 */
export type CalendarException = {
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
    /** Jumlah kotak berantrean di kolom ("Pasien hari ini: N"); pending tidak dihitung (D-315). */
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
    /** Pendaftaran berstatus baris antrean pada sesi yang tampil ("N janji temu"); pending tidak dihitung (D-315). */
    appointment_count: number;
    columns: CalendarColumn[];
};

/** Props Inertia `staff/assistant-dashboard` (domains/08-assistant-calendar/backend.md §5). */
export type AssistantDashboardProps = {
    /** BOOK-17; definisi D-123 tidak berubah. Sejak D-315 tampil sebagai tombol "N menunggu" di toolbar (bukan banner). */
    pendingApprovalsReminderCount: number;
    calendarFilters: CalendarFilters;
    calendarDoctors: CalendarDoctor[];
    /** Opsi "Hubungan keluarga" untuk `WalkInPatientField` (tanpa `self`). */
    familyRelationships: EnumOption[];
    /** Bentuk persis `WalkInController::create`; batas pembatalan di checklist panel walk-in (P-Q1). */
    bookingRules: { self_cancellation_cutoff_minutes: number };
    calendar: AssistantCalendar;
    /** Kartu "perlu ditangani" (PK-26, D-529): tombol toolbar dan panel; kunci tidak ada bila pengguna tanpa izin `schedules.manage`. */
    needsAttention?: NeedsAttention;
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
    /** Pending: `can('approve')` dan sesi `open` belum selesai (D-315); kaki panel "Setujui". */
    approve: boolean;
    /** Pending: `can('reject')` (D-315); kaki panel "Tolak" → dialog alasan. */
    reject: boolean;
    /** Sama `CalendarAppointment.can_reorder` (D-316); bersama `reschedule` menentukan tombol "Pindahkan…". */
    reorder: boolean;
    /** Sama `CalendarAppointment.can_reschedule` (D-316). */
    reschedule: boolean;
};

/**
 * Mode simpan wizard (D-308, D-312 U2):
 * - `direct`: delegasi berlaku; `direct_fields` disimpan langsung (PATCH), sisanya dikirim sebagai permintaan
 *   perubahan (`request_fields`) sesudah PATCH;
 * - `request_change`: tanpa delegasi dan catatan sudah ada; semua field lewat permintaan perubahan;
 * - `unavailable`: tanpa delegasi dan catatan belum ada; Simpan nonaktif (OQ-67).
 */
export type WizardMode = 'direct' | 'request_change' | 'unavailable';

/** Isi catatan saat ini (prefill); tanpa `internal_note`. `treatment_choices` = pilihan berlaku, urut dipilih. */
export type CalendarMedicalRecord = Record<
    MedicalRecordTextField,
    string | null
> & { treatment_choices: TreatmentChoice[] };

/** Visibilitas per bagian catatan (`MedicalRecordField`), tanpa `internal_note` dan `odontogram`. */
export type CalendarRecordFieldVisibility = {
    key: MedicalRecordTextField;
    label: string;
    is_visible_to_patient: boolean;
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
    /** Catatan ada dan minimal satu field teks atau pilihan tindakan berisi; dasar tombol hijau "Edit catatan pemeriksaan" (D-312 U3 (2)). */
    has_content: boolean;
    record: CalendarMedicalRecord | null;
    /** Versi catatan, 0 bila belum ada; dikirim balik sebagai `base_version` pada `PATCH`. */
    record_version: number;
    /** Tindakan bank yang boleh dipilih; kosong bila bagian `treatment` tidak boleh diisi atau diajukan. */
    treatment_options: TreatmentChoice[];
    fields: CalendarRecordFieldVisibility[];
    /** Hanya bila `can_manage_files`. */
    files: StaffMedicalFile[];
};

/** Respons detail (datar, tanpa pembungkus `data`); whitelist D-132: tanpa NIK/HP/alamat/tanggal lahir. */
/**
 * Jadwal lama sebuah permintaan ubah jadwal pasien yang menunggu persetujuan (D-323); tanpa id asal, identitas, atau
 * data klinis. `note` = akibat persetujuan dari server (`ApproveAppointment::originalToReplace`), ditampilkan apa adanya.
 */
export type CalendarRescheduleFrom = {
    reference_number: string;
    status: AppointmentStatusValue;
    status_label: string;
    doctor_name: string;
    branch_name: string;
    branch_timezone: string;
    /** ISO-8601 UTC. */
    starts_at: string;
    ends_at: string;
    /** Null bila status asal tidak punya catatan (praktis tidak terjadi). */
    note: string | null;
};

export type CalendarAppointmentDetail = {
    id: number;
    /** Hanya ada untuk pasien tersisa setelah sesi lewat: kalimat akibat dialog Tandai Tidak Hadir (satu sumber: server, D-699). */
    no_show_notice?: string;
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
    /** Menit jadwal mundur aktif sesi pendaftaran ini; `null` bila tidak ada (domains/08-assistant-calendar/backend.md §5, D-717). */
    session_delay_minutes: number | null;
    /** Jumlah pasien belum dilayani sesi ini sesudah jam praktik; `null` bila tidak ada (domains/08-assistant-calendar/backend.md §5, D-784). */
    session_past_hours_unserved_count: number | null;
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
    /** Hanya untuk `pending_approval` hasil permintaan ubah jadwal pasien; selain itu null (D-323). */
    reschedule_from: CalendarRescheduleFrom | null;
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

// ---------------------------------------------------------------------------
// Route lama yang dipakai ulang kalender v2 (D-315, D-316); tanpa route baru
// ---------------------------------------------------------------------------

/**
 * Respons `POST staff/appointments/{appointment}/reschedule` lewat `postJson` (Accept JSON). Sukses 201 `{booking}` =
 * pendaftaran **pengganti** (id baru); penuh 422 + `alternativeSessions` (bentuk sama walk-in).
 */
export type CalendarRescheduleStored = CalendarWalkInStored;
export type CalendarRescheduleError = CalendarWalkInError;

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

/**
 * Satu panel di tumpukan (urutan bawah → atas, domains/08-assistant-calendar/ui.md §2.8; v2 D-313): `session-list` selalu paling bawah bila ada;
 * `detail` di atasnya (atau paling bawah bila dibuka dari kotak), lalu `wizard`/`history`; `walk-in` berdiri sendiri
 * atau tepat di atas `session-list` (tombol "Daftarkan pasien" panel daftar sesi).
 */
export type CalendarPanelEntry =
    | { type: 'detail'; appointment_id: number }
    | { type: 'wizard'; appointment_id: number; start_step?: WizardStep }
    | { type: 'history'; appointment_id: number }
    | { type: 'walk-in'; session: CalendarWalkInSession }
    | { type: 'needs-attention' }
    | CalendarSessionListEntry;

/**
 * Panel daftar pasien sesi (D-313, D-317 (iv)); dibuka dari chip "+N pasien"/"N pasien". Entri hanya membawa kunci;
 * isi sesi dibaca ulang dari `CalendarPanelsProps.calendar` tiap render agar ikut polling. Sudah masuk union
 * `CalendarPanelEntry` (G0 putaran 2, keputusan orchestrator atas R2a T5). `openSessionList` diimplementasikan K2 di
 * `use-calendar-panels.ts`; panel dan `PanelKind` `'session-list'` dibuat P2.
 */
export type CalendarSessionListEntry = {
    type: 'session-list';
    session_id: number;
    column_key: string;
};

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
    /** Chip "+N pasien" (D-313); membuka entri `session-list`. */
    openSessionList: (
        session: CalendarSession,
        columnKey: string,
        trigger?: HTMLElement | null,
    ) => void;
    /** Tombol toolbar "N perlu ditangani" (PK-26); membuka entri `needs-attention`. */
    openNeedsAttention: (trigger?: HTMLElement | null) => void;
};

export type CalendarPanelsProps = {
    state: CalendarPanelsState;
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
     * (domains/08-assistant-calendar/spec.md §4.13).
     */
    onSavingChange: (saving: boolean) => void;
    /** Props kalender terbaru (D-313): sumber isi panel daftar pasien sesi dan sesi tujuan dialog "Pindahkan…". */
    calendar: AssistantCalendar;
    /**
     * Tombol "Pindahkan…" di panel detail atau panel daftar sesi (D-316 (6)): halaman membuka `MoveAppointmentDialog`
     * (satu instans milik halaman, dipakai bersama drag) dengan `source = 'button'`.
     */
    onMoveRequest: (
        appointmentId: number,
        trigger?: HTMLElement | null,
    ) => void;
    /** Props kalender terbaru: sumber isi panel "Perlu ditangani" (PK-26), tanpa endpoint. */
    needsAttention?: NeedsAttention;
    /** "Buka tanggal" pada baris panel "Perlu ditangani": halaman membuka kalender di tanggal sesi dan dokter itu lalu menutup panel. */
    onOpenAttentionDate?: (row: NeedsAttentionSessionRow) => void;
};

// ---------------------------------------------------------------------------
// Antarmuka komponen bersama v2 (D-316, D-317): K2 memanggil, P2 membuat (`components/assistant-calendar/panels/`)
// ---------------------------------------------------------------------------

/** Asal dialog pindah: lepas drag (pointer atau keyboard `@dnd-kit`) atau tombol "Pindahkan…". */
export type MoveDialogSource = 'drag' | 'button';

/**
 * Niat pindah: urut ulang di sesi yang sama, atau pindah ke sesi lain (pendaftaran masuk akhir antrean sesi tujuan).
 * `ordered_appointment_ids` = urutan baru **lengkap** id `can_reorder` sesi itu (dikirim sebagai `ordered_appointment_ids` ke `POST staff/queue/{session}/reorder`).
 */
export type MoveIntent =
    | {
          kind: 'reorder';
          session_id: number;
          ordered_appointment_ids: number[];
      }
    | { kind: 'reschedule'; target_session_id: number };

/**
 * `MoveAppointmentDialog` (`panels/move-appointment-dialog.tsx`, milik P2; dirender **halaman**, satu instans): dialog
 * konfirmasi + alasan wajib untuk drag dan "Pindahkan…" (`domains/08-assistant-calendar/ui-calendar-grid.md` §3.7). Drag mengisi `initialIntent`; tombol
 * memberi `null` dan pengguna memilih posisi (sesi sama) atau sesi tujuan dari `targetSessions`. Selama `open`, halaman
 * menjeda reload kalender (D-316 (7)).
 */
export type MoveAppointmentDialogProps = {
    open: boolean;
    /** Kotak yang dipindah (hanya `can_drag`). */
    appointment: CalendarAppointment;
    /** Sesi asal (data terbaru dari props). */
    session: CalendarSession;
    source: MoveDialogSource;
    /** Tujuan/posisi dari lepas drag; null = dipilih di dialog. */
    initialIntent: MoveIntent | null;
    /**
     * Sesi tujuan yang bisa dipilih: sesi pada **tampilan yang sedang terbuka** (semua kolom), **unik per `id`** (sesi
     * lintas tengah malam muncul di dua kolom Week dengan `id` sama), tanpa sesi asal; yang
     * `move_target.available` false tampil nonaktif dengan alasannya. Kosong bila `appointment.can_reschedule` false.
     */
    targetSessions: CalendarSession[];
    /**
     * URL halaman ubah jadwal lama `staff/walk-in/create?reschedule_appointment_id=` (tautan "Pilih tanggal lain",
     * D-316 (e)); null bila `can_reschedule` false.
     */
    otherDateHref: string | null;
    /** Batal/Esc/Kembali: tanpa request; kotak hasil drag kembali ke asal. */
    onClose: () => void;
    /**
     * Sukses: halaman memuat ulang kalender lalu menutup dialog. Pindah sesi mengirim id **pendaftaran pengganti**
     * (`booking.appointment.id`) agar kotaknya disorot; urut ulang tanpa argumen.
     */
    onMoved: (
        highlightAppointmentId: number | undefined,
        result: MoveResult,
    ) => void;
};

/**
 * Hasil dialog Pindahkan (putaran perbaikan V5 B8, izin orchestrator): `reschedule` membawa respons 201 (`booking`,
 * id pendaftaran **pengganti** di `booking.appointment.id`) agar halaman bisa mengganti entri panel detail yang
 * menunjuk pendaftaran lama; `reorder` tanpa data (id tidak berubah).
 */
export type MoveResult =
    | { kind: 'reorder' }
    | { kind: 'reschedule'; booking: CalendarWalkInBooking };

/**
 * `SessionListPanel` (`panels/session-list-panel.tsx`, milik P2): daftar **penuh** kotak satu sesi (berantrean urut
 * `sort_order`, lalu pending) di tumpukan panel (`domains/08-assistant-calendar/ui-panels.md` §3.9). Mode "Atur urutan": drag `@dnd-kit/sortable` dan
 * tombol naik/turun, alasan wajib, `POST staff/queue/{session}/reorder` (D-317 (iv)).
 */
export type SessionListPanelProps = {
    /** Data sesi terbaru dari props; null = sesi tidak lagi tampil (panel menutup diri). */
    session: CalendarSession | null;
    /** Klik/Enter pada kotak: membuka panel detail di atas panel ini. */
    onOpenAppointment: (id: number, trigger?: HTMLElement | null) => void;
    /** "Pindahkan…" per baris (sama `CalendarPanelsProps.onMoveRequest`). */
    onMoveRequest: (
        appointmentId: number,
        trigger?: HTMLElement | null,
    ) => void;
    /** Setelah urut ulang/setujui/tolak sukses. */
    onChanged: () => void;
    /** `true` selama mode "Atur urutan" atau simpan berjalan: halaman menjeda reload kalender. */
    onSavingChange: (saving: boolean) => void;
    /** Tombol `>` (panel bertumpuk) atau "×" (panel pertama). */
    onClose: () => void;
};
