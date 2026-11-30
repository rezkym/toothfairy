import type { CalendarView } from '@/types/assistant-calendar';

/**
 * Teks UI kalender asisten (design/07 §2d, baris toolbar sampai "Galat memuat"; teks panel ada di `panels/panel-text.ts`
 * milik worker panel). Teks server (`status_label`, `source_short_label`, `walk_in.reason`) tidak ditulis ulang di sini.
 */
export const CALENDAR_TEXT = {
    pageTitle: 'Dashboard',
    appointmentsUnit: 'janji temu',
    todayButton: 'Hari ini',
    dateLabel: 'Tanggal',
    viewGroupLabel: 'Tampilan kalender',
    viewDay: 'Hari',
    viewWeek: 'Minggu',
    doctorLabel: 'Dokter',
    allDoctors: 'Semua dokter',
    newBadge: 'Baru',
    unavailable: 'Tidak tersedia',
    noSession: 'Tidak ada sesi',
    emptyDoctors: 'Belum ada dokter yang Anda tangani.',
    emptySessions: 'Tidak ada sesi pada tanggal ini.',
    continuesBefore: 'Lanjutan dari hari sebelumnya',
    continuesAfter: 'Berlanjut ke hari berikutnya',
    full: 'Penuh',
    running: 'Sedang berjalan',
    pendingReviewButton: 'Tinjau',
    calendarLabel: 'Kalender sesi',
} as const;

export function appointmentCountText(count: number): string {
    return `${count} ${CALENDAR_TEXT.appointmentsUnit}`;
}

export function previousLabel(view: CalendarView): string {
    return view === 'week' ? 'Pekan sebelumnya' : 'Hari sebelumnya';
}

export function nextLabel(view: CalendarView): string {
    return view === 'week' ? 'Pekan berikutnya' : 'Hari berikutnya';
}

export function pendingReminderText(count: number): string {
    return `${count} pendaftaran menunggu untuk sesi hari ini`;
}

export function dayHeaderPatients(count: number): string {
    return `Pasien hari ini: ${count}`;
}

export function weekHeaderPatients(count: number): string {
    return `${count} pasien`;
}

export function capacityText(filled: number, capacity: number): string {
    return `Terisi ${filled}/${capacity}`;
}

/** `aria-label` blok sesi; `range` = `formatSessionTime` (jam + singkatan zona cabang, R0 S7). */
export function sessionLabel(
    range: string,
    doctorName: string,
    branchName: string,
    filled: number,
    capacity: number,
): string {
    return `Sesi ${range}, ${doctorName}, ${branchName}, terisi ${filled} dari ${capacity}`;
}

export function sessionPatientsLabel(range: string): string {
    return `Pasien sesi ${range}`;
}

export function appointmentLabel(
    queueNumber: number,
    patientName: string,
    statusLabel: string,
): string {
    return `No. ${queueNumber}, ${patientName}, ${statusLabel}`;
}

export function walkInButtonText(remaining: number): string {
    return `Daftarkan pasien (sisa ${remaining})`;
}

export function walkInButtonLabel(range: string, remaining: number): string {
    return `Daftarkan pasien walk-in di sesi ${range}, sisa kuota ${remaining}`;
}

export function leaveChipText(branchName: string): string {
    return `Cuti · ${branchName}`;
}

export function leaveLabel(branchName: string, reason: string | null): string {
    return reason === null || reason === ''
        ? `Cuti ${branchName}`
        : `Cuti ${branchName}: ${reason}`;
}
