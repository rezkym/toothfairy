import { describe, expect, it } from 'vite-plus/test';

import {
    formatDateTime,
    formatDateTimeWithZone,
    formatDayOfMonth,
    formatLongCalendarDate,
    formatLongDate,
    formatMonthShort,
    formatMonthYear,
    formatShortDate,
    formatShortDateInZone,
    formatPlainTimeRange,
    formatRelativeDateTime,
    formatTime,
    formatTimeRange,
    formatTimeWithSeconds,
    formatTimeWithZone,
    formatWeekdayDayMonth,
    formatWeekdayShort,
    isoToZonedDateTimeLocal,
    zonedDateTimeToIso,
    zoneAbbreviation,
} from '@/lib/format-date';
import formatDateSource from '@/lib/format-date.ts?raw';

// D-240 butir 2, D-102/D-149, design/05-ux-writing.md §15.1: helper bersama menjaga tanggal dan jam tampilan di zona cabang.
describe('formatShortDateInZone (D-102, D-240)', () => {
    it.each([
        ['Asia/Jakarta', '31 Des 2026'],
        ['Asia/Makassar', '1 Jan 2027'],
        ['Asia/Jayapura', '1 Jan 2027'],
        ['UTC', '31 Des 2026'],
    ])(
        'D-102: tanggal ringkas mengikuti pergantian tahun di %s',
        (zone, expected) => {
            expect(formatShortDateInZone('2026-12-31T16:05:00Z', zone)).toBe(
                expected,
            );
        },
    );
});

describe('formatTimeWithZone (D-149, D-240)', () => {
    it.each([
        ['Asia/Jakarta', '23.05 WIB'],
        ['Asia/Makassar', '00.05 WITA'],
        ['Asia/Jayapura', '01.05 WIT'],
        ['Europe/London', '16.05'],
    ])('D-149: jam dua digit dan singkatan zona %s', (zone, expected) => {
        expect(formatTimeWithZone('2026-11-10T16:05:00Z', zone)).toBe(expected);
    });
});

// D-73/DL-57 (b5): zona klinik datang dari shared prop `clinicTimezone`; modul tidak menyimpan literal zona.
describe('formatLongDate (design/05-ux-writing.md §15.1: EEEE, d MMMM yyyy, locale id, zona klinik dari prop)', () => {
    it('memformat tanggal lengkap bahasa Indonesia di zona yang diberikan', () => {
        expect(
            formatLongDate('2026-11-07T09:00:00.000000Z', 'Asia/Jakarta'),
        ).toBe('Sabtu, 7 November 2026');
    });

    it('mengonversi UTC ke zona yang diberikan (lewat tengah malam)', () => {
        expect(
            formatLongDate('2026-11-07T20:00:00.000000Z', 'Asia/Jakarta'),
        ).toBe('Minggu, 8 November 2026');
        expect(
            formatLongDate('2026-11-07T16:30:00.000000Z', 'Asia/Jakarta'),
        ).toBe('Sabtu, 7 November 2026');
        expect(
            formatLongDate('2026-11-07T16:30:00.000000Z', 'Asia/Makassar'),
        ).toBe('Minggu, 8 November 2026');
    });

    it('menerima zona lain secara eksplisit', () => {
        expect(formatLongDate('2026-11-07T20:00:00.000000Z', 'UTC')).toBe(
            'Sabtu, 7 November 2026',
        );
    });

    it('tidak menyimpan salinan literal zona klinik di modul', () => {
        expect(formatDateSource).not.toContain('Asia/Jakarta');
        expect(formatDateSource).not.toContain('CLINIC_TIMEZONE');
    });
});

describe('formatLongCalendarDate (design/05-ux-writing.md §15.1: EEEE, d MMMM yyyy untuk tanggal kalender Y-m-d tanpa geser zona, D-190)', () => {
    it('tanggal kontrol lokal cabang tampil apa adanya, hari dan bulan bahasa Indonesia', () => {
        expect(formatLongCalendarDate('2026-11-10')).toBe(
            'Selasa, 10 November 2026',
        );
        expect(formatLongCalendarDate('2036-11-18')).toBe(
            'Selasa, 18 November 2036',
        );
        expect(formatLongCalendarDate('2026-12-31')).toBe(
            'Kamis, 31 Desember 2026',
        );
    });
});

describe('formatShortDate (design/05-ux-writing.md §15.1: tanggal ringkas d MMM yyyy, locale id, D-71)', () => {
    it('memformat tanggal kalender Y-m-d tanpa bergeser hari', () => {
        expect(formatShortDate('2010-06-08')).toBe('8 Jun 2010');
        expect(formatShortDate('2012-02-29')).toBe('29 Feb 2012');
        expect(formatShortDate('2026-12-31')).toBe('31 Des 2026');
    });
});

describe('formatDateTime (design/05-ux-writing.md §15.1: d MMM yyyy, HH.mm, locale id, zona klinik dari prop)', () => {
    it('memformat tanggal ringkas dan jam 24 jam dengan titik di zona yang diberikan', () => {
        expect(
            formatDateTime('2026-11-08T03:04:05.000000Z', 'Asia/Jakarta'),
        ).toBe('8 Nov 2026, 10.04');
    });

    it('mengonversi UTC ke zona yang diberikan (lewat tengah malam)', () => {
        expect(
            formatDateTime('2026-11-07T20:30:00.000000Z', 'Asia/Jakarta'),
        ).toBe('8 Nov 2026, 03.30');
        expect(
            formatDateTime('2026-11-07T20:30:00.000000Z', 'Asia/Makassar'),
        ).toBe('8 Nov 2026, 04.30');
    });

    it('jam sebelum pukul 10 diberi nol di depan, tengah malam tetap 00.xx', () => {
        expect(formatDateTime('2026-11-07T17:05:00.000000Z', 'UTC')).toBe(
            '7 Nov 2026, 17.05',
        );
        expect(formatDateTime('2026-11-08T00:07:00.000000Z', 'UTC')).toBe(
            '8 Nov 2026, 00.07',
        );
    });
});

// D-84, design/05-ux-writing.md §15.1: tenggat = tanggal lengkap + jam + singkatan zona; singkatan dari lib/branch-timezones (D-77).
describe('formatDateTimeWithZone (D-84: d MMM yyyy, HH.mm + singkatan zona cabang)', () => {
    it('menambah singkatan WIB/WITA/WIT sesuai zona cabang', () => {
        expect(
            formatDateTimeWithZone(
                '2026-11-15T12:00:00.000000Z',
                'Asia/Jakarta',
            ),
        ).toBe('15 Nov 2026, 19.00 WIB');
        expect(
            formatDateTimeWithZone(
                '2026-11-15T12:00:00.000000Z',
                'Asia/Makassar',
            ),
        ).toBe('15 Nov 2026, 20.00 WITA');
        expect(
            formatDateTimeWithZone(
                '2026-11-15T12:00:00.000000Z',
                'Asia/Jayapura',
            ),
        ).toBe('15 Nov 2026, 21.00 WIT');
    });

    it('zona di luar tiga zona Indonesia tampil tanpa singkatan', () => {
        expect(
            formatDateTimeWithZone(
                '2026-11-15T12:00:00.000000Z',
                'Europe/London',
            ),
        ).toBe('15 Nov 2026, 12.00');
    });

    it('tidak menyalin daftar zona: singkatan diambil dari branch-timezones', () => {
        expect(formatDateSource).not.toContain('WITA');
        expect(formatDateSource).toContain('branch-timezones');
    });
});

// design/05-ux-writing.md §15.1 (rentang sesi `HH.mm–HH.mm` + singkatan zona), D-91: jam jadwal rutin dikirim `HH:mm` lokal cabang (D-90).
describe('formatTimeRange (design/05-ux-writing.md §15.1: rentang HH.mm–HH.mm + singkatan zona cabang, D-91)', () => {
    it('mengganti pemisah jam dengan titik dan menambah singkatan zona cabang', () => {
        expect(formatTimeRange('08:00', '12:00', 'Asia/Jakarta')).toBe(
            '08.00–12.00 WIB',
        );
        expect(formatTimeRange('13:30', '15:05', 'Asia/Makassar')).toBe(
            '13.30–15.05 WITA',
        );
        expect(formatTimeRange('07:00', '09:00', 'Asia/Jayapura')).toBe(
            '07.00–09.00 WIT',
        );
    });

    it('tidak mengonversi zona: jam sudah lokal cabang', () => {
        expect(formatTimeRange('23:00', '23:30', 'Asia/Jayapura')).toBe(
            '23.00–23.30 WIT',
        );
    });

    it('zona di luar tiga zona Indonesia tampil tanpa singkatan', () => {
        expect(formatTimeRange('08:00', '10:00', 'Europe/London')).toBe(
            '08.00–10.00',
        );
    });
});

// design/05-ux-writing.md §15.1 (strip: `EEE d`) dan domains/04-booking/ui.md §3.1; tanggal kalender `Y-m-d` dibaca sebagai UTC agar hari tidak bergeser.
describe('formatWeekdayShort / formatDayOfMonth / formatMonthYear (kartu date-strip, D-106)', () => {
    it('nama hari singkat bahasa Indonesia', () => {
        expect(formatWeekdayShort('2026-11-09')).toBe('Sen');
        expect(formatWeekdayShort('2026-11-10')).toBe('Sel');
        expect(formatWeekdayShort('2026-11-15')).toBe('Min');
    });

    it('angka tanggal tanpa nol di depan', () => {
        expect(formatDayOfMonth('2026-11-09')).toBe('9');
        expect(formatDayOfMonth('2026-11-10')).toBe('10');
    });

    it('bulan dan tahun lengkap', () => {
        expect(formatMonthYear('2026-11-01')).toBe('November 2026');
        expect(formatMonthYear('2027-01-31')).toBe('Januari 2027');
    });
});

// domains/04-booking/ui.md §2.1 [D-118 butir 8]: ringkasan pilihan ponsel "Sel 10 Nov · 08.00–12.00 · drg. Rina".
describe('formatWeekdayDayMonth (domains/04-booking/ui.md §2.1: EEE d MMM, locale id, zona cabang)', () => {
    it('memformat hari singkat + tanggal + bulan singkat di zona yang diberikan', () => {
        expect(
            formatWeekdayDayMonth(
                '2026-11-10T01:00:00.000000Z',
                'Asia/Jakarta',
            ),
        ).toBe('Sel 10 Nov');
    });

    it('mengonversi UTC ke zona cabang (lewat tengah malam)', () => {
        expect(
            formatWeekdayDayMonth(
                '2026-11-09T20:00:00.000000Z',
                'Asia/Jakarta',
            ),
        ).toBe('Sel 10 Nov');
    });
});

describe('formatPlainTimeRange (domains/04-booking/ui.md §2.1: HH.mm–HH.mm tanpa zona)', () => {
    it('rentang jam lokal berpemisah titik tanpa singkatan zona', () => {
        expect(formatPlainTimeRange('08:00', '12:00')).toBe('08.00–12.00');
    });

    it('formatTimeRange tetap menambah singkatan zona di belakangnya', () => {
        expect(formatTimeRange('08:00', '12:00', 'Asia/Jakarta')).toBe(
            '08.00–12.00 WIB',
        );
    });
});

describe('formatMonthShort (domains/04-booking/ui.md §3.4 kartu tanggal sheet: bulan singkat, locale id, sentence case — D-119 butir 4)', () => {
    it('mengembalikan bulan singkat huruf awal kapital untuk tanggal Y-m-d', () => {
        expect(formatMonthShort('2026-11-10')).toBe('Nov');
        expect(formatMonthShort('2026-05-01')).toBe('Mei');
        expect(formatMonthShort('2026-12-31')).toBe('Des');
    });

    it('membaca tanggal kalender apa adanya, tidak bergeser oleh zona', () => {
        expect(formatMonthShort('2026-12-01')).toBe('Des');
        expect(formatMonthShort('2026-01-01')).toBe('Jan');
    });
});

// D-157 (MT-T5.5-01): jam saja untuk indikator kesegaran — 24 jam, titik, tanpa zona (design/05-ux-writing.md §15.1 "Diperbarui 14.32.05").
describe('formatTime dan formatTimeWithSeconds (design/05-ux-writing.md §15.1: 24 jam berpemisah titik, zona dari prop — D-157)', () => {
    it('formatTime memberi HH.mm di zona yang diberikan', () => {
        expect(formatTime('2026-11-11T07:31:09.000000Z', 'Asia/Jakarta')).toBe(
            '14.31',
        );
        expect(formatTime('2026-11-11T07:31:09.000000Z', 'Asia/Makassar')).toBe(
            '15.31',
        );
    });

    it('formatTimeWithSeconds memberi HH.mm.ss di zona yang diberikan', () => {
        expect(
            formatTimeWithSeconds(
                '2026-11-11T07:32:05.000000Z',
                'Asia/Jakarta',
            ),
        ).toBe('14.32.05');
    });

    it('jam, menit, dan detik selalu dua digit dan tengah malam = 00 (bukan 24)', () => {
        expect(formatTime('2026-11-10T17:05:00.000000Z', 'Asia/Jakarta')).toBe(
            '00.05',
        );
        expect(
            formatTimeWithSeconds(
                '2026-11-11T01:02:03.000000Z',
                'Asia/Jakarta',
            ),
        ).toBe('08.02.03');
    });
});

// design/05-ux-writing.md §15.1 baris "Waktu relatif (notifikasi …)": "Hari ini/Kemarin + jam" → "Hari ini, 14.32"; lebih lama dari kemarin
// = tanggal ringkas + jam (`formatDateTime`, D-160 butir 8). Hari dihitung di zona yang diberikan (`clinicTimezone`).
describe('formatRelativeDateTime (design/05-ux-writing.md §15.1 waktu relatif notifikasi, D-160)', () => {
    // 07.32Z = 14.32 WIB, 11 Nov 2026.
    const iso = '2026-11-11T07:32:00.000000Z';

    it('hari yang sama di zona → "Hari ini, HH.mm"', () => {
        expect(
            formatRelativeDateTime(
                iso,
                'Asia/Jakarta',
                new Date('2026-11-11T16:59:00Z'),
            ),
        ).toBe('Hari ini, 14.32');
    });

    it('sehari sebelumnya di zona → "Kemarin, HH.mm"', () => {
        expect(
            formatRelativeDateTime(
                iso,
                'Asia/Jakarta',
                new Date('2026-11-11T17:00:00Z'),
            ),
        ).toBe('Kemarin, 14.32');
    });

    it('lebih lama dari kemarin → tanggal ringkas + jam', () => {
        expect(
            formatRelativeDateTime(
                iso,
                'Asia/Jakarta',
                new Date('2026-11-13T03:00:00Z'),
            ),
        ).toBe('11 Nov 2026, 14.32');
    });

    it('batas hari mengikuti zona yang diberikan, bukan UTC', () => {
        // 16.30Z 10 Nov = 00.30 WITA 11 Nov tetapi 23.30 WIB 10 Nov.
        const nearMidnight = '2026-11-10T16:30:00.000000Z';
        const now = new Date('2026-11-11T02:00:00Z');

        expect(formatRelativeDateTime(nearMidnight, 'Asia/Makassar', now)).toBe(
            'Hari ini, 00.30',
        );
        expect(formatRelativeDateTime(nearMidnight, 'Asia/Jakarta', now)).toBe(
            'Kemarin, 23.30',
        );
    });
});

// D-171 (a): nilai `datetime-local` dibaca sebagai jam setempat zona cabang lalu dikirim sebagai ISO ber-offset
// (server mengonversi ke UTC, domains/06-clinical-records/data.md §1.5 D-169 `valid_until`).
describe('zonedDateTimeToIso (D-171)', () => {
    it.each([
        ['Asia/Jakarta', '2026-11-20T17:00:00+07:00'],
        ['Asia/Makassar', '2026-11-20T17:00:00+08:00'],
        ['Asia/Jayapura', '2026-11-20T17:00:00+09:00'],
        ['UTC', '2026-11-20T17:00:00+00:00'],
    ])('jam setempat %s → ISO dengan offset zona', (zone, expected) => {
        expect(zonedDateTimeToIso('2026-11-20T17:00', zone)).toBe(expected);
    });

    it('instan yang dihasilkan sama dengan jam itu di zona cabang', () => {
        const iso = zonedDateTimeToIso('2026-12-31T23:30', 'Asia/Makassar');

        expect(new Date(iso).toISOString()).toBe('2026-12-31T15:30:00.000Z');
        expect(formatDateTime(iso, 'Asia/Makassar')).toBe('31 Des 2026, 23.30');
    });
});

// D-597: batas atas "Berlaku sampai" dari server (ISO UTC) dibaca sebagai jam setempat cabang untuk atribut `max` datetime-local.
describe('isoToZonedDateTimeLocal (D-597)', () => {
    it.each([
        ['Asia/Jakarta', '2026-12-01T23:15'],
        ['Asia/Makassar', '2026-12-02T00:15'],
        ['Asia/Jayapura', '2026-12-02T01:15'],
        ['UTC', '2026-12-01T16:15'],
    ])('instan 16.15 UTC → jam setempat %s', (zone, expected) => {
        expect(
            isoToZonedDateTimeLocal('2026-12-01T16:15:00.000000Z', zone),
        ).toBe(expected);
    });

    it('kebalikan zonedDateTimeToIso', () => {
        const iso = zonedDateTimeToIso('2026-12-31T23:30', 'Asia/Makassar');

        expect(isoToZonedDateTimeLocal(iso, 'Asia/Makassar')).toBe(
            '2026-12-31T23:30',
        );
    });
});

// D-171 (c): teks bantuan "Waktu setempat cabang (…)." memakai singkatan dari label lib/branch-timezones (D-84).
describe('zoneAbbreviation (D-171)', () => {
    it.each([
        ['Asia/Jakarta', 'WIB'],
        ['Asia/Makassar', 'WITA'],
        ['Asia/Jayapura', 'WIT'],
        ['Europe/London', undefined],
    ])('%s → %s', (zone, expected) => {
        expect(zoneAbbreviation(zone)).toBe(expected);
    });
});
