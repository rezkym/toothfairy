import { formatShortDateInZone, formatTimeRange } from '@/lib/format-date';

/** Bentuk AffectedAppointmentResource (domains/03-schedule-sessions/backend.md §5, D-103, D-568): whitelist booking terdampak; HP apa adanya dari server, tanpa data klinis. */
export type AffectedAppointment = {
    id: number;
    reference_number: string;
    patient_id: number;
    patient_name: string;
    contact_phone: string | null;
    has_account: boolean;
    status: string;
    status_label: string;
};

/** Bentuk SessionResource (domains/03-schedule-sessions/backend.md §5, D-100/D-103); waktu ISO-8601 UTC, diformat di `branch_timezone`. */
export type Session = {
    id: number;
    doctor_id: number;
    branch_id: number;
    starts_at: string;
    ends_at: string;
    branch_timezone: string;
    capacity: number;
    filled_capacity: number;
    remaining_capacity: number;
    state: string;
    state_label: string;
    affected_appointments: AffectedAppointment[];
};

export type SessionBranch = { id: number; name: string; timezone: string };

/** Bentuk SessionDoctorResource + ScheduleBranchResource (D-100): pilihan praktik berscope. */
export type SessionDoctor = {
    id: number;
    display_name: string;
    branches: SessionBranch[];
    /** Toleransi dokter (PK-24, D-648); hanya dikirim halaman Sesi, dipakai form Buat sesi manual. Halaman lain tidak memuatnya. */
    late_after_minutes?: number | null;
};

export type SessionFilters = {
    date: string;
    doctor_id: number | null;
    branch_id: number | null;
    q: string | null;
};

/** EnumOptionResource SessionState (D-100). */
export type SessionStateOption = { value: string; label: string };

/** design/04-components/02-cards-alerts-badges.md §8.2: SessionState → tone badge. */
export const SESSION_STATE_TONE: Record<
    string,
    'success' | 'neutral' | 'danger'
> = {
    open: 'success',
    closed: 'neutral',
    cancelled: 'danger',
};

/** design/04-components/02-cards-alerts-badges.md §8.1: AppointmentStatus → tone badge (daftar terdampak, D-104). */
export const APPOINTMENT_STATUS_TONE: Record<
    string,
    | 'warning'
    | 'danger'
    | 'info'
    | 'brand'
    | 'brand-solid'
    | 'success'
    | 'neutral'
> = {
    pending_approval: 'warning',
    rejected: 'danger',
    registered: 'info',
    waiting: 'brand',
    in_service: 'brand-solid',
    completed: 'success',
    late: 'warning',
    no_show: 'danger',
    cancelled: 'neutral',
};

/** Garis kiri baris Ringkasan pasien [D-342], dengan `border-l-input` untuk tone lain. */
export const APPOINTMENT_TONE_BORDER: Partial<
    Record<(typeof APPOINTMENT_STATUS_TONE)[string], string>
> = {
    warning: 'border-l-warning-solid',
    info: 'border-l-info-solid',
    brand: 'border-l-primary',
    'brand-solid': 'border-l-primary',
};

export function appointmentStatusTone(
    status: string,
): (typeof APPOINTMENT_STATUS_TONE)[string] {
    return APPOINTMENT_STATUS_TONE[status] ?? 'neutral';
}

/** Badge warning "Terdampak" diturunkan dari daftar terdampak yang tidak kosong (D-103, D-104). */
export function isAffected(
    session: Pick<Session, 'affected_appointments'>,
): boolean {
    return session.affected_appointments.length > 0;
}

function localParts(iso: string, timeZone: string): Record<string, string> {
    return Object.fromEntries(
        new Intl.DateTimeFormat('en-CA', {
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
            hour: '2-digit',
            minute: '2-digit',
            hourCycle: 'h23',
            timeZone,
        })
            .formatToParts(new Date(iso))
            .map((part) => [part.type, part.value]),
    );
}

/** Tanggal `Y-m-d` lokal cabang (nilai awal field Tanggal sheet Ubah, D-102). */
export function sessionLocalDate(iso: string, timeZone: string): string {
    const parts = localParts(iso, timeZone);

    return `${parts.year}-${parts.month}-${parts.day}`;
}

/** Jam `HH:mm` lokal cabang (nilai awal field jam sheet Ubah, D-102). */
export function sessionLocalTime(iso: string, timeZone: string): string {
    const parts = localParts(iso, timeZone);

    return `${parts.hour}:${parts.minute}`;
}

/** Tanggal ringkas tabel `d MMM yyyy` di zona cabang (design/05-ux-writing.md §15.1, D-102 butir 5). */
export function formatSessionDate(iso: string, timeZone: string): string {
    return formatShortDateInZone(iso, timeZone);
}

/** Rentang `HH.mm–HH.mm` + singkatan zona cabang (design/05-ux-writing.md §15.1), memakai ulang `formatTimeRange`. */
export function formatSessionTime(
    session: Pick<Session, 'starts_at' | 'ends_at' | 'branch_timezone'>,
): string {
    const zone = session.branch_timezone;

    return formatTimeRange(
        sessionLocalTime(session.starts_at, zone),
        sessionLocalTime(session.ends_at, zone),
        zone,
    );
}

/** Nama sesi untuk pembaca layar dan label baris: `sesi {tanggal} {jam}` (aksi "Ubah"). */
export function sessionLabel(
    session: Pick<Session, 'starts_at' | 'ends_at' | 'branch_timezone'>,
): string {
    return `sesi ${formatSessionDate(session.starts_at, session.branch_timezone)} ${formatSessionTime(session)}`;
}

/**
 * Kalimat tanda "Melewati jam praktik" (domains/05-queue/ui.md §2, D-523, D-781): angka pasien yang belum dilayani datang dari server; satu-satunya tempat
 * kalimat ini ditulis, supaya antrean dan kalender memakai kata yang sama.
 */
export function pastPracticeHoursText(count: number): string {
    return `Melewati jam praktik, ${count} pasien belum dilayani`;
}

/** Kolom "Terisi": `{terisi}/{kapasitas}` (D-102 butir 5). */
export function filledText(
    session: Pick<Session, 'filled_capacity' | 'capacity'>,
): string {
    return `${session.filled_capacity}/${session.capacity}`;
}

/**
 * Opsi filter Cabang (D-102 butir 3): cabang dokter terpilih, atau gabungan cabang semua dokter tanpa duplikat
 * (urut ID) bila "Semua dokter".
 */
export function branchOptions(
    doctors: SessionDoctor[],
    doctorId: number | null,
): SessionBranch[] {
    if (doctorId !== null) {
        return doctors.find((doctor) => doctor.id === doctorId)?.branches ?? [];
    }

    const branches = new Map<number, SessionBranch>();

    for (const branch of doctors.flatMap((doctor) => doctor.branches)) {
        branches.set(branch.id, branch);
    }

    return [...branches.values()].sort((a, b) => a.id - b.id);
}
