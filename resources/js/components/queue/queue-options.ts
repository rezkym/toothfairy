import { formatSessionTime } from '@/components/sessions/session-options';
import { formatTimeWithZone } from '@/lib/format-date';

/** Aksi baris antrean = kunci `actions` dari server (domains/05-queue/backend.md §5, D-148). */
export type QueueAction = 'check_in' | 'call' | 'complete';

/** Baris `appointments` props `staff/queue/show` (D-148, whitelist DL-32). */
export type QueueAppointment = {
    id: number;
    queue_number: number;
    sort_order: number;
    patient_name: string;
    medical_record_number: string;
    status: string;
    status_label: string;
    approved_at: string | null;
    checked_in_at: string | null;
    /** URL relatif halaman kunjungan dari server; null bila belum ada kunjungan atau tanpa hak membuka (OQ-25). */
    visit_url: string | null;
    /** `mark_no_show`/`restore` (D-152) membuka dialog, bukan tombol aksi baris. */
    actions: Record<QueueAction | 'mark_no_show' | 'restore', boolean>;
};

type SessionBase = {
    id: number;
    doctor_name: string;
    branch_name: string;
    branch_timezone: string;
    starts_at: string;
    ends_at: string;
    state: string;
    state_label: string;
};

/** Alasan jadwal mundur: nilai kirim dan label (domains/03-schedule-sessions/spec.md §Jadwal mundur); urutan tampil di dialog. */
export const SESSION_DELAY_REASONS = [
    { value: 'doctor_late', label: 'Dokter terlambat datang' },
    { value: 'previous_patient_long', label: 'Pasien sebelumnya lama' },
    { value: 'other', label: 'Lainnya' },
] as const;

export type SessionDelayReason =
    (typeof SESSION_DELAY_REASONS)[number]['value'];

/**
 * `session.delay` (domains/05-queue/backend.md §5): jadwal mundur aktif, hanya untuk petugas. Kelima kolomnya diisi dan dikosongkan bersama, jadi
 * alasan dan nama pemasang tidak pernah kosong selama tanda aktif (domains/03-schedule-sessions/data.md §appointment_sessions).
 */
export type QueueSessionDelay = {
    minutes: number;
    reason_label: string;
    set_by_name: string;
    set_at: string;
} &
    // Aturan server (`SaveSessionDelayRequest`): catatan wajib untuk "Lainnya" dan dibuang untuk alasan lain.
    (
        | { reason: 'other'; note: string }
        | { reason: Exclude<SessionDelayReason, 'other'>; note: null }
    );

/** Prop `session` (sesi terpilih, D-148). */
export type QueueSession = SessionBase & {
    queue_version: number;
    now_serving_number: number | null;
    delay: QueueSessionDelay | null;
    can_manage_delay: boolean;
    /** Teks server bila jadwal mundur tidak dapat dipasang (sesi Dibatalkan, di luar hari sesi, tanpa pasien); `null` bila boleh. */
    delay_blocked_reason: string | null;
    /** Pasien Terdaftar, Terlambat, atau Menunggu mulai `ends_at` sampai hari sesi berakhir; `null` di luar itu atau bila tidak ada (D-781). */
    past_hours_unserved_count: number | null;
};

/** Prop `delayForm` (domains/05-queue/backend.md §5): batas dan tawaran sesi berikutnya untuk dialog; `null` bila tidak boleh mengelola. Tidak ikut polling. */
export type QueueDelayForm = {
    max_minutes: number;
    has_following_sessions: boolean;
};

/** Butir `sessions` (opsi pemilih sesi, D-148). */
export type QueueSessionOption = SessionBase & { is_running: boolean };

export type QueueCounts = {
    registered: number;
    waiting: number;
    late: number;
    completed: number;
};

export type QueueCallNext = { enabled: boolean; reason: string | null };

/** Prop `reorder` (D-153): mode "Atur urutan" aktif bila ≥ 2 ID; `appointment_ids` = baris yang boleh dipindah. */
export type QueueReorder = { enabled: boolean; appointment_ids: number[] };

/** Status baris yang sah menjadi acuan posisi Pulihkan (domains/05-queue/backend.md §3, D-152). */
const RESTORE_ANCHOR_STATUSES = ['registered', 'waiting', 'in_service', 'late'];

/**
 * Opsi "Posisi di antrean" dialog Pulihkan (D-152, teks D-154 butir 3): "Paling akhir" (`last` → `null`), lalu
 * "Setelah nomor N · nama" untuk baris lain berstatus acuan sah, urut tampilan tabel.
 */
export function restorePositionOptions(
    appointments: QueueAppointment[],
    targetId: number,
): { value: string; label: string }[] {
    return [
        { value: 'last', label: 'Paling akhir' },
        ...appointments
            .filter(
                (row) =>
                    row.id !== targetId &&
                    RESTORE_ANCHOR_STATUSES.includes(row.status),
            )
            .map((row) => ({
                value: String(row.id),
                label: `Setelah nomor ${row.queue_number} · ${row.patient_name}`,
            })),
    ];
}

/** Label tombol aksi baris (design/05-ux-writing.md §4) dan `aria-label` bernama pasien (D-149 butir 7). */
export const QUEUE_ACTIONS: {
    key: QueueAction;
    label: string;
    ariaLabel: (name: string) => string;
}[] = [
    { key: 'check_in', label: 'Check-in', ariaLabel: (n) => `Check-in ${n}` },
    { key: 'call', label: 'Panggil', ariaLabel: (n) => `Panggil ${n}` },
    {
        key: 'complete',
        label: 'Selesai',
        ariaLabel: (n) => `Selesaikan pemeriksaan ${n}`,
    },
];

/** Kartu angka kecil (domains/05-queue/ui.md §2) berurutan Terdaftar, Menunggu, Terlambat, Selesai. */
export const QUEUE_COUNT_CARDS: { key: keyof QueueCounts; label: string }[] = [
    { key: 'registered', label: 'Terdaftar' },
    { key: 'waiting', label: 'Menunggu' },
    { key: 'late', label: 'Terlambat' },
    { key: 'completed', label: 'Selesai' },
];

/** Kolom "Waktu" (D-149 butir 6): check-in bila ada, selain itu waktu disetujui, keduanya kosong "—". */
export function queueTimeText(
    appointment: Pick<QueueAppointment, 'approved_at' | 'checked_in_at'>,
    timeZone: string,
): string {
    if (appointment.checked_in_at !== null) {
        return `Check-in ${formatTimeWithZone(appointment.checked_in_at, timeZone)}`;
    }

    if (appointment.approved_at !== null) {
        return `Disetujui ${formatTimeWithZone(appointment.approved_at, timeZone)}`;
    }

    return '—';
}

/** Opsi pemilih sesi (D-149 butir 4): `{jam} · {dokter} · {cabang}` + " (sedang berjalan)". */
export function sessionOptionText(session: QueueSessionOption): string {
    const text = `${formatSessionTime(session)} · ${session.doctor_name} · ${session.branch_name}`;

    return session.is_running ? `${text} (sedang berjalan)` : text;
}

/**
 * Data antrean yang tampil (LIVE-04/05, D-158 butir 3): hasil polling bila untuk sesi yang sama dan versinya tidak lebih
 * kecil dari props; selain itu props (respons Inertia setelah aksi sendiri langsung tampil tanpa menunggu polling).
 */
export function newerQueueData<
    T extends { session: Pick<QueueSession, 'id' | 'queue_version'> },
>(polled: T | null, fromProps: T): T {
    return polled !== null &&
        polled.session.id === fromProps.session.id &&
        polled.session.queue_version >= fromProps.session.queue_version
        ? polled
        : fromProps;
}
