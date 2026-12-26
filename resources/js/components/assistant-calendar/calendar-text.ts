import type { SessionChip } from '@/components/assistant-calendar/calendar-geometry';
import { pastPracticeHoursText } from '@/components/sessions/session-options';
import type { CalendarView } from '@/types/assistant-calendar';

/**
 * Teks UI kalender asisten (domains/08-assistant-calendar/ui.md §4, baris toolbar sampai "Galat memuat"; teks panel ada di `panels/panel-text.ts`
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
    calendarLabel: 'Kalender sesi',
    registerShort: 'Daftarkan',
    pendingBadge: 'Belum disetujui',
    rescheduleRequest: 'Pindah jadwal',
    dragInstructions:
        'Tekan Spasi untuk mengambil. Panah atas dan bawah mengubah urutan, panah kiri dan kanan memilih sesi lain. Tekan Enter untuk melepas atau Esc untuk membatalkan.',
    dragDropped: 'Dilepas. Konfirmasi di dialog.',
    dateTriggerSuffix: 'ubah tanggal',
} as const;

export function previousLabel(view: CalendarView): string {
    return view === 'week' ? 'Pekan sebelumnya' : 'Hari sebelumnya';
}

export function nextLabel(view: CalendarView): string {
    return view === 'week' ? 'Pekan berikutnya' : 'Hari berikutnya';
}

/** Tombol toolbar "N menunggu" (D-315, domains/08-assistant-calendar/ui.md §4). */
export function pendingButtonText(count: number): string {
    return `${count} menunggu`;
}

export function pendingButtonLabel(count: number): string {
    return `${count} pendaftaran menunggu persetujuan, buka Persetujuan`;
}

/** Tombol toolbar "N perlu ditangani" (PK-26, D-529, domains/08-assistant-calendar/ui.md §2.2); membuka panel "Perlu ditangani". */
export function attentionButtonText(count: number): string {
    return `${count} perlu ditangani`;
}

export function attentionButtonLabel(count: number): string {
    return `${count} hal perlu ditangani, buka daftar`;
}

/**
 * `aria-label` tanggal-judul toolbar (D-319 (4)). Bila teks tampak lebih pendek dari tanggal lengkap (ponsel, V5b N3),
 * nama memuat teks tampak lebih dulu lalu tanggal lengkap dalam kurung (R2c S2, WCAG 2.5.3).
 */
export function dateTriggerLabel(longDate: string, visible = longDate): string {
    const date = visible === longDate ? longDate : `${visible} (${longDate})`;

    return `Tanggal: ${date}, ${CALENDAR_TEXT.dateTriggerSuffix}`;
}

export function dayHeaderPatients(count: number): string {
    return `Pasien hari ini: ${count}`;
}

export function weekHeaderPatients(count: number): string {
    return `${count} pasien`;
}

/** Label kepala sesi "09.30–10.00 · 5/5" (domains/08-assistant-calendar/ui-calendar-grid.md §3.1, D-318 (1), D-362). */
export function sessionShortLabel(
    range: string,
    filled: number,
    capacity: number,
): string {
    return `${range} · ${filled}/${capacity}`;
}

/**
 * Label kiri sesi yang kepalanya tidak muat "16.00 · 5/5" (D-372): jam mulai + kuota; jam selesai tetap di `title`/`aria-label`
 * sesi. `start` sudah berformat "HH.MM" (+ singkatan zona bila zona cabang beda dari sumbu).
 */
export function sessionStartLabel(
    start: string,
    filled: number,
    capacity: number,
): string {
    return `${start} · ${filled}/${capacity}`;
}

/** Bentuk teks penanda jadwal mundur di pita: "Mundur 40 menit", "40 menit", atau ikon saja (D-717). */
export type DelayMarkText = 'full' | 'minutes' | 'icon';

/** Teks penanda jadwal mundur di pita (domains/08-assistant-calendar/ui-calendar-grid.md §3.1, D-717); ikon saja tidak punya teks tampak. */
export function delayMarkText(
    minutes: number,
    text: DelayMarkText,
): string | null {
    if (text === 'icon') {
        return null;
    }

    return text === 'full' ? `Mundur ${minutes} menit` : `${minutes} menit`;
}

/**
 * Bentuk teks penanda "Melewati jam praktik" di pita (D-783): kalimat penuh, "N belum dilayani", angka saja, atau ikon saja.
 */
export type PastHoursMarkText = 'full' | 'short' | 'count' | 'icon';

/**
 * Teks penanda melewati jam praktik di pita (domains/08-assistant-calendar/ui-calendar-grid.md §3.1, D-783). Kalimat penuh satu sumber dengan halaman
 * Antrean (`pastPracticeHoursText`); ikon saja tidak punya teks tampak.
 */
export function pastHoursMarkText(
    count: number,
    text: PastHoursMarkText,
): string | null {
    switch (text) {
        case 'full':
            return pastPracticeHoursText(count);
        case 'short':
            return `${count} belum dilayani`;
        case 'count':
            return String(count);
        case 'icon':
            return null;
    }
}

/** Bagian nama aksesibel pita: kalimat penanda yang sama, diawali huruf kecil karena berada di tengah daftar (D-783). */
function pastHoursLabelPart(count: number): string {
    const sentence = pastPracticeHoursText(count);

    return sentence.charAt(0).toLowerCase() + sentence.slice(1);
}

type SessionLabelParts = {
    range: string;
    doctorName: string;
    branchName: string;
    stateLabel: string;
    filled: number;
    capacity: number;
    isRunning: boolean;
    /** Menit jadwal mundur aktif; `null` bila tidak ada (D-717). */
    delayMinutes: number | null;
    /** Jumlah pasien belum dilayani sesudah jam praktik; `null` bila tidak ada (D-783). */
    pastHoursCount: number | null;
    isFull: boolean;
    continuesBefore: boolean;
    continuesAfter: boolean;
    walkInReason: string | null;
};

/** `aria-label` dan `title` pita (domains/08-assistant-calendar/ui.md §4); `range` = jam + singkatan zona cabang (R0 S7). */
export function sessionLabel(parts: SessionLabelParts): string {
    return [
        `Sesi ${parts.range}`,
        parts.doctorName,
        parts.branchName,
        parts.stateLabel,
        `terisi ${parts.filled} dari ${parts.capacity}`,
        parts.isRunning && 'sedang berjalan',
        parts.delayMinutes !== null &&
            `jadwal mundur sekitar ${parts.delayMinutes} menit`,
        parts.pastHoursCount !== null &&
            pastHoursLabelPart(parts.pastHoursCount),
        parts.isFull && 'penuh',
        parts.continuesBefore && 'berlanjut dari hari sebelumnya',
        parts.continuesAfter && 'berlanjut ke hari berikutnya',
        parts.walkInReason,
    ]
        .filter(Boolean)
        .join(', ');
}

/** `aria-label` kotak janji temu (domains/08-assistant-calendar/ui.md §4). */
export function appointmentLabel(
    queueNumber: number,
    patientName: string,
    statusLabel: string,
    sourceLabel: string,
    isNew: boolean,
): string {
    const label = `No. ${queueNumber}, ${patientName}, ${statusLabel}, ${sourceLabel}`;
    return isNew ? `${label}, ${CALENDAR_TEXT.newBadge}` : label;
}

/** `aria-label` kotak menunggu persetujuan (D-315, D-323). */
export function pendingLabel(
    patientName: string,
    range: string,
    isRescheduleRequest: boolean,
): string {
    const label = `${patientName}, menunggu persetujuan, sesi ${range}`;

    return isRescheduleRequest ? `${label}, permintaan pindah jadwal` : label;
}

export function approveLabel(patientName: string): string {
    return `Setujui ${patientName}`;
}

export function rejectLabel(patientName: string): string {
    return `Tolak ${patientName}`;
}

/** Isi sesi untuk tombol "N pasien" (D-372): kuota dan banyak pendaftaran menunggu persetujuan. */
export type SessionChipDetail = {
    filled: number;
    capacity: number;
    pending: number;
};

/**
 * Teks tombol teks sesi: "+N lainnya", "N pasien", atau "Daftarkan" (domains/08-assistant-calendar/ui-calendar-grid.md §3.2, domains/08-assistant-calendar/ui.md §4, D-366). Ringkasan "N pasien"
 * SELALU menyebut jumlah (D-377; dulu "Belum disetujui" menggantikannya, D-372); bila ada pending dan muat (`showPending`,
 * aturan muat) ditambah " · Belum disetujui" (teks domains/08-assistant-calendar/ui.md §4 yang ada); bila tidak muat, pending hanya di nama aksesibel.
 */
export function chipText(
    chip: SessionChip,
    compact = false,
    showPending = false,
): string {
    switch (chip.kind) {
        case 'more':
            // Kolom sempit (Week/lajur beririsan), ponsel, dan langkah lipat (a) D-377: "+N" saja agar kotak tetap memuat
            // nama (D-366, D-373); nama aksesibel tetap lengkap.
            return compact ? `+${chip.hidden}` : `+${chip.hidden} lainnya`;
        case 'all':
            return showPending
                ? `${chip.total} pasien · ${CALENDAR_TEXT.pendingBadge}`
                : `${chip.total} pasien`;
        case 'register':
            return CALENDAR_TEXT.registerShort;
    }
}

/** Nama aksesibel tombol teks; "N pasien" menyebut kuota dan pending bila `detail` diberikan (D-372). */
export function chipLabel(
    chip: SessionChip,
    range: string,
    detail: SessionChipDetail | null = null,
): string {
    switch (chip.kind) {
        case 'more':
            return `Lihat ${chip.hidden} pasien lain di sesi ${range}`;
        case 'all':
            return [
                `Lihat ${chip.total} pasien di sesi ${range}`,
                detail !== null &&
                    `terisi ${detail.filled} dari ${detail.capacity}`,
                detail !== null &&
                    detail.pending > 0 &&
                    `${detail.pending} belum disetujui`,
            ]
                .filter(Boolean)
                .join(', ');
        case 'register':
            return `Buka daftar pasien sesi ${range} untuk mendaftarkan pasien`;
    }
}

// Drag (domains/08-assistant-calendar/ui.md §4 "Drag: pengumuman" dan "Drag: hantu"); `range` = jam sesi.
export function dragPickedText(
    patientName: string,
    range: string,
    position: number,
): string {
    return `Diambil. ${patientName}, sesi ${range}, urutan ke-${position}.`;
}

export function dragPositionText(position: number, range: string): string {
    return `Urutan ke-${position} di sesi ${range}.`;
}

export function dragSessionText(
    range: string,
    doctorName: string,
    remaining: number,
): string {
    return `Sesi ${range}, ${doctorName}, sisa ${remaining}.`;
}

export function dragForbiddenText(range: string, reason: string): string {
    return `Tidak bisa dipindah ke sesi ${range}: ${reason}`;
}

export function dragCancelText(patientName: string, range: string): string {
    return `Batal. ${patientName} kembali ke sesi ${range}.`;
}

/** OQ-73: kotak hasil tersembunyi di chip "+N" (pengumuman aria-live). */
export function hiddenResultText(
    patientName: string,
    hidden: number,
    range: string,
): string {
    return `${patientName} ada di daftar +${hidden} sesi ${range}`;
}

export function ghostPositionText(position: number): string {
    return `Urutan ke-${position}`;
}

export function ghostSessionText(range: string, remaining: number): string {
    return `Pindah ke ${range} (sisa ${remaining})`;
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
