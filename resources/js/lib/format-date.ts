import { BRANCH_TIMEZONES } from '@/lib/branch-timezones';

/**
 * Tanggal lengkap `EEEE, d MMMM yyyy` locale `id` di zona klinik (design/05-ux-writing.md §15.1).
 * `timeZone` wajib diisi dari shared prop `clinicTimezone` (D-73, DL-57 b5); modul ini tidak menyimpan literal zona.
 */
export function formatLongDate(iso: string, timeZone: string): string {
    return new Intl.DateTimeFormat('id-ID', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        timeZone,
    }).format(new Date(iso));
}

/**
 * Tanggal ringkas `d MMM yyyy` locale `id` (design/05-ux-writing.md §15.1, D-71) untuk tanggal kalender `Y-m-d`
 * tanpa jam (mis. tanggal lahir). Dibaca sebagai tanggal UTC agar hari tidak bergeser oleh zona.
 */
export function formatShortDate(date: string): string {
    return new Intl.DateTimeFormat('id-ID', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(new Date(`${date}T00:00:00Z`));
}

/** Tanggal ringkas `d MMM yyyy` dari instan ISO di zona cabang (design/05-ux-writing.md §15.1, D-102). */
export function formatShortDateInZone(iso: string, timeZone: string): string {
    return new Intl.DateTimeFormat('id-ID', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        timeZone,
    }).format(new Date(iso));
}

/**
 * Tanggal lengkap `EEEE, d MMMM yyyy` locale `id` (design/05-ux-writing.md §15.1) untuk tanggal kalender `Y-m-d` yang sudah lokal cabang,
 * mis. tanggal kontrol `due_on` (D-189, D-190). Dibaca sebagai tanggal UTC agar hari tidak bergeser oleh zona.
 */
export function formatLongCalendarDate(date: string): string {
    return formatCalendarDate(date, {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });
}

/**
 * Nama hari singkat `EEE` locale `id` (design/05-ux-writing.md §15.1, strip tanggal), mis. `Sel`, untuk tanggal kalender `Y-m-d`.
 * Dibaca sebagai tanggal UTC agar hari tidak bergeser oleh zona.
 */
export function formatWeekdayShort(date: string): string {
    return formatCalendarDate(date, { weekday: 'short' });
}

/** Angka tanggal tanpa nol di depan (`d`), mis. `9`, untuk tanggal kalender `Y-m-d` (strip tanggal). */
export function formatDayOfMonth(date: string): string {
    return formatCalendarDate(date, { day: 'numeric' });
}

/** Bulan dan tahun lengkap `MMMM yyyy` locale `id`, mis. `November 2026`, untuk tanggal kalender `Y-m-d`. */
export function formatMonthYear(date: string): string {
    return formatCalendarDate(date, { month: 'long', year: 'numeric' });
}

/** Bulan singkat `MMM` locale `id` huruf awal kapital, mis. `Nov`, untuk tanggal kalender `Y-m-d` (kartu tanggal sheet sukses). */
export function formatMonthShort(date: string): string {
    return formatCalendarDate(date, { month: 'short' });
}

function formatCalendarDate(
    date: string,
    options: Intl.DateTimeFormatOptions,
): string {
    return new Intl.DateTimeFormat('id-ID', {
        ...options,
        timeZone: 'UTC',
    }).format(new Date(`${date}T00:00:00Z`));
}

/**
 * Jam `HH.mm` 24 jam berpemisah titik (design/05-ux-writing.md §15.1), mis. `14.31`, tanpa singkatan zona. Dipakai indikator kesegaran
 * data (D-157). `timeZone` dari halaman (`branch_timezone` sesi atau shared prop `clinicTimezone`, D-73).
 */
export function formatTime(iso: string, timeZone: string): string {
    return formatClock(iso, timeZone, false);
}

/** Jam `HH.mm` + singkatan zona cabang (design/05-ux-writing.md §15.1, D-149), mis. `08.10 WIB`. */
export function formatTimeWithZone(iso: string, timeZone: string): string {
    return withZoneAbbreviation(formatTime(iso, timeZone), timeZone);
}

/** Jam `HH.mm.ss` (design/05-ux-writing.md §15.1, "Diperbarui 14.32.05"), mis. `14.32.05`, tanpa zona; zona dari prop seperti `formatTime`. */
export function formatTimeWithSeconds(iso: string, timeZone: string): string {
    return formatClock(iso, timeZone, true);
}

function formatClock(
    iso: string,
    timeZone: string,
    withSeconds: boolean,
): string {
    const parts = Object.fromEntries(
        new Intl.DateTimeFormat('id-ID', {
            hour: '2-digit',
            minute: '2-digit',
            second: withSeconds ? '2-digit' : undefined,
            hourCycle: 'h23',
            timeZone,
        })
            .formatToParts(new Date(iso))
            .map((part) => [part.type, part.value]),
    );

    return withSeconds
        ? `${parts.hour}.${parts.minute}.${parts.second}`
        : `${parts.hour}.${parts.minute}`;
}

/**
 * Tanggal ringkas + jam `d MMM yyyy, HH.mm` locale `id`, jam 24 jam berpemisah titik (design/05-ux-writing.md §15.1) di zona klinik.
 * `timeZone` wajib dari shared prop `clinicTimezone` (D-73).
 */
export function formatDateTime(iso: string, timeZone: string): string {
    const parts = Object.fromEntries(
        new Intl.DateTimeFormat('id-ID', {
            day: 'numeric',
            month: 'short',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
            hourCycle: 'h23',
            timeZone,
        })
            .formatToParts(new Date(iso))
            .map((part) => [part.type, part.value]),
    );

    return `${parts.day} ${parts.month} ${parts.year}, ${parts.hour}.${parts.minute}`;
}

/**
 * Waktu relatif notifikasi (design/05-ux-writing.md §15.1, D-160): hari yang sama di zona → `Hari ini, 14.32`, sehari sebelumnya →
 * `Kemarin, 14.32`, lebih lama → `formatDateTime` (`9 Nov 2026, 14.32`). `timeZone` dari shared prop `clinicTimezone`.
 */
export function formatRelativeDateTime(
    iso: string,
    timeZone: string,
    now: Date = new Date(),
): string {
    const day = calendarDayIn(new Date(iso), timeZone);
    const today = calendarDayIn(now, timeZone);

    if (day === today) {
        return `Hari ini, ${formatTime(iso, timeZone)}`;
    }

    if (day === today - 1) {
        return `Kemarin, ${formatTime(iso, timeZone)}`;
    }

    return formatDateTime(iso, timeZone);
}

const MS_PER_DAY = 86_400_000;

/** Nomor hari kalender (hari sejak epoch) dari tanggal lokal `moment` di `timeZone`. */
function calendarDayIn(moment: Date, timeZone: string): number {
    const parts = Object.fromEntries(
        new Intl.DateTimeFormat('en-US', {
            year: 'numeric',
            month: 'numeric',
            day: 'numeric',
            timeZone,
        })
            .formatToParts(moment)
            .map((part) => [part.type, Number(part.value)]),
    );

    return Date.UTC(parts.year, parts.month - 1, parts.day) / MS_PER_DAY;
}

/**
 * Tenggat: `formatDateTime` + singkatan zona cabang (design/05-ux-writing.md §15.1, D-84), mis. `15 Nov 2026, 19.00 WIB`.
 * Singkatan diambil dari label `lib/branch-timezones` (satu sumber, D-77); zona di luar tiga zona Indonesia
 * tampil tanpa singkatan.
 */
export function formatDateTimeWithZone(iso: string, timeZone: string): string {
    return withZoneAbbreviation(formatDateTime(iso, timeZone), timeZone);
}

/**
 * Rentang jam `HH.mm–HH.mm` + singkatan zona cabang (design/05-ux-writing.md §15.1, D-91), mis. `08.00–12.00 WIB`.
 * Jam masuk sebagai `HH:mm` yang sudah lokal cabang (D-90), jadi tidak dikonversi zona.
 */
export function formatTimeRange(
    start: string,
    end: string,
    timeZone: string,
): string {
    return withZoneAbbreviation(formatPlainTimeRange(start, end), timeZone);
}

/** Rentang jam `HH.mm–HH.mm` tanpa zona (ringkasan pilihan ponsel domains/04-booking/ui.md §2.1, D-118 butir 8), jam sudah lokal. */
export function formatPlainTimeRange(start: string, end: string): string {
    return `${start.replace(':', '.')}–${end.replace(':', '.')}`;
}

/**
 * Hari singkat + tanggal + bulan singkat `EEE d MMM` locale `id` di zona yang diberikan, mis. `Sel 10 Nov`
 * (ringkasan pilihan ponsel domains/04-booking/ui.md §2.1, D-118 butir 8). `timeZone` = `branch_timezone` sesi.
 */
export function formatWeekdayDayMonth(iso: string, timeZone: string): string {
    const parts = Object.fromEntries(
        new Intl.DateTimeFormat('id-ID', {
            weekday: 'short',
            day: 'numeric',
            month: 'short',
            timeZone,
        })
            .formatToParts(new Date(iso))
            .map((part) => [part.type, part.value]),
    );

    return `${parts.weekday} ${parts.day} ${parts.month}`;
}

/**
 * Singkatan zona dari label `lib/branch-timezones` (satu sumber, D-77); zona lain `undefined`.
 * Juga dipakai teks bantuan "Waktu setempat cabang" form delegasi (D-171).
 */
export function zoneAbbreviation(timeZone: string): string | undefined {
    return BRANCH_TIMEZONES.find(
        (zone) => zone.value === timeZone,
    )?.label.split(' — ')[0];
}

function withZoneAbbreviation(text: string, timeZone: string): string {
    const abbreviation = zoneAbbreviation(timeZone);

    return abbreviation ? `${text} ${abbreviation}` : text;
}

/**
 * Kebalikan format: nilai `datetime-local` (`YYYY-MM-DDTHH:mm`) dibaca sebagai jam setempat `timeZone`, lalu dikembalikan
 * sebagai ISO-8601 ber-offset zona, mis. `2026-11-20T17:00:00+08:00` (D-171). Server mengonversi ke UTC (D-169 `valid_until`).
 */
export function zonedDateTimeToIso(local: string, timeZone: string): string {
    const [date, time] = local.split('T');
    const [year, month, day] = date.split('-').map(Number);
    const [hour, minute] = time.split(':').map(Number);
    const wallClock = Date.UTC(year, month - 1, day, hour, minute);
    // Offset dihitung ulang pada instan hasil tebakan pertama agar tetap benar di zona yang mengenal pergantian jam.
    const offset = offsetMinutes(
        wallClock - offsetMinutes(wallClock, timeZone) * 60_000,
        timeZone,
    );
    const sign = offset < 0 ? '-' : '+';
    const absolute = Math.abs(offset);

    return `${date}T${pad(hour)}:${pad(minute)}:00${sign}${pad(Math.floor(absolute / 60))}:${pad(absolute % 60)}`;
}

/**
 * Kebalikan `zonedDateTimeToIso`: instan ISO-8601 dibaca sebagai jam dinding `timeZone` dalam bentuk nilai
 * `datetime-local` (`YYYY-MM-DDTHH:mm`), mis. untuk atribut `max` (D-597).
 */
export function isoToZonedDateTimeLocal(iso: string, timeZone: string): string {
    const epochMs = new Date(iso).getTime();

    return new Date(epochMs + offsetMinutes(epochMs, timeZone) * 60_000)
        .toISOString()
        .slice(0, 16);
}

/** Selisih menit jam dinding `timeZone` terhadap UTC pada instan `epochMs`. */
function offsetMinutes(epochMs: number, timeZone: string): number {
    const parts = Object.fromEntries(
        new Intl.DateTimeFormat('en-US', {
            year: 'numeric',
            month: 'numeric',
            day: 'numeric',
            hour: 'numeric',
            minute: 'numeric',
            hourCycle: 'h23',
            timeZone,
        })
            .formatToParts(new Date(epochMs))
            .map((part) => [part.type, Number(part.value)]),
    );
    const wallClock = Date.UTC(
        parts.year,
        parts.month - 1,
        parts.day,
        parts.hour,
        parts.minute,
    );

    return Math.round((wallClock - epochMs) / 60_000);
}

function pad(value: number): string {
    return String(value).padStart(2, '0');
}

/**
 * Tanggal kalender hari ini `Y-m-d` di `timeZone` (shared prop `clinicTimezone`, D-73), disusun dari bagian tanggal `Intl`,
 * bukan `toISOString()` (yang memakai UTC), sehingga "hari ini" mengikuti klinik walau zona browser berbeda.
 */
export function todayInZone(timeZone: string, now: Date = new Date()): string {
    const parts = Object.fromEntries(
        new Intl.DateTimeFormat('en-US', {
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
            timeZone,
        })
            .formatToParts(now)
            .map((part) => [part.type, part.value]),
    );

    return `${parts.year}-${parts.month}-${parts.day}`;
}

/** Tanggal kalender `Y-m-d` digeser `days` hari (boleh negatif); hitungan kalender murni, tanpa zona. */
export function addCalendarDays(date: string, days: number): string {
    const [year, month, day] = date.split('-').map(Number);

    return new Date(Date.UTC(year, month - 1, day + days))
        .toISOString()
        .slice(0, 10);
}

/** `Y-m-d` → `Date` tengah malam waktu browser, untuk komponen kalender (`ui/calendar`) yang bekerja dengan tanggal lokal. */
export function calendarDateToLocal(date: string): Date {
    const [year, month, day] = date.split('-').map(Number);

    return new Date(year, month - 1, day);
}

/** Kebalikan `calendarDateToLocal`: tanggal pilihan kalender → `Y-m-d` dari bagian tanggal lokal (bukan `toISOString()`). */
export function localToCalendarDate(date: Date): string {
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

/**
 * Rentang tanggal kalender ringkas (design/05-ux-writing.md §15.1 `d MMM yyyy`): satu hari `12 Nov 2026`; tahun sama `1 Nov – 12 Nov 2026`;
 * tahun berbeda `28 Des 2026 – 3 Jan 2027`.
 */
export function formatCalendarRange(from: string, to: string): string {
    if (from === to) {
        return formatShortDate(from);
    }

    const start =
        from.slice(0, 4) === to.slice(0, 4)
            ? formatCalendarDate(from, { day: 'numeric', month: 'short' })
            : formatShortDate(from);

    return `${start} – ${formatShortDate(to)}`;
}
