import { describe, expect, it } from 'vite-plus/test';

import {
    DAY_NAMES,
    formatExceptionDate,
    lateToleranceChangeText,
    lateToleranceCurrentText,
    scheduleTab,
    sortExceptions,
    sortSchedules,
} from '@/components/schedules/schedule-options';

// D-91 (6): nama hari ISO 1–7 (schema §4.1 `day_of_week`) dalam bahasa Indonesia.
describe('DAY_NAMES (D-91: ISO 1–7 → Senin..Minggu)', () => {
    it('memetakan ISO 1 sampai 7 berurutan', () => {
        expect([1, 2, 3, 4, 5, 6, 7].map((day) => DAY_NAMES[day])).toEqual([
            'Senin',
            'Selasa',
            'Rabu',
            'Kamis',
            'Jumat',
            'Sabtu',
            'Minggu',
        ]);
    });
});

// D-91 (4), design/03 §7: tab dibaca dari query `?tab=`; bawaan dan nilai tak dikenal = routine.
describe('scheduleTab (D-91: tab ber-URL)', () => {
    it('membaca tab exceptions dari URL halaman', () => {
        expect(scheduleTab('/staff/schedules?tab=exceptions')).toBe(
            'exceptions',
        );
    });

    it('membaca tab late-tolerance dari URL halaman (D-96)', () => {
        expect(scheduleTab('/staff/schedules?tab=late-tolerance')).toBe(
            'late-tolerance',
        );
    });

    it('tanpa query atau nilai tak dikenal → routine', () => {
        expect(scheduleTab('/staff/schedules')).toBe('routine');
        expect(scheduleTab('/staff/schedules?tab=routine')).toBe('routine');
        expect(scheduleTab('/staff/schedules?tab=lain')).toBe('routine');
    });
});

const schedule = (id: number, day_of_week: number, start_time: string) => ({
    id,
    doctor_id: 1,
    branch_id: 1,
    day_of_week,
    start_time,
    end_time: '23:00',
    session_duration_minutes: 30,
    default_capacity: 5,
    is_active: true,
});

// D-91 (6): urut tampil hari → jam mulai → id, tanpa mengubah array props.
describe('sortSchedules (D-91: hari, jam mulai, id)', () => {
    it('mengurutkan hari lalu jam mulai lalu id', () => {
        const items = [
            schedule(1, 7, '08:00'),
            schedule(2, 1, '13:00'),
            schedule(4, 1, '08:00'),
            schedule(3, 1, '08:00'),
        ];

        expect(sortSchedules(items).map((item) => item.id)).toEqual([
            3, 4, 2, 1,
        ]);
        expect(items.map((item) => item.id)).toEqual([1, 2, 4, 3]);
    });
});

// D-91 (7): urut tanggal naik (lalu id), tanpa mengubah array props.
describe('sortExceptions (D-91: tanggal naik)', () => {
    it('mengurutkan tanggal naik lalu id', () => {
        const items = [
            {
                id: 1,
                doctor_id: 1,
                branch_id: 1,
                date: '2036-12-01',
                reason: null,
            },
            {
                id: 3,
                doctor_id: 1,
                branch_id: 2,
                date: '2036-11-10',
                reason: null,
            },
            {
                id: 2,
                doctor_id: 1,
                branch_id: 1,
                date: '2036-11-10',
                reason: 'Cuti',
            },
        ];

        expect(sortExceptions(items).map((item) => item.id)).toEqual([2, 3, 1]);
        expect(items.map((item) => item.id)).toEqual([1, 3, 2]);
    });
});

// D-91 (7), design/07 §3: tanggal lengkap dari tanggal kalender Y-m-d lokal cabang, tanpa bergeser hari.
describe('formatExceptionDate (design/07 §3 tanggal lengkap)', () => {
    it('memformat Y-m-d menjadi tanggal lengkap tanpa geser hari', () => {
        expect(formatExceptionDate('2036-11-10')).toBe(
            'Senin, 10 November 2036',
        );
        expect(formatExceptionDate('2036-12-31')).toBe(
            'Rabu, 31 Desember 2036',
        );
    });
});

// D-96 (4, 5): teks pengubah terakhir (R-03) memakai zona klinik + singkatan zona; nama null tanpa "oleh".
describe('lateToleranceChangeText (D-96)', () => {
    it('dengan nama akun: "Terakhir diubah oleh {nama} pada {tanggal} {zona}"', () => {
        expect(
            lateToleranceChangeText(
                {
                    causer_name: 'Siti Asisten',
                    changed_at: '2036-11-15T12:00:00.000000Z',
                },
                'Asia/Jakarta',
            ),
        ).toBe('Terakhir diubah oleh Siti Asisten pada 15 Nov 2036, 19.00 WIB');
    });

    it('nama null: "Terakhir diubah pada {tanggal} {zona}" tanpa nama maupun penjelasan', () => {
        expect(
            lateToleranceChangeText(
                {
                    causer_name: null,
                    changed_at: '2036-11-15T12:00:00.000000Z',
                },
                'Asia/Makassar',
            ),
        ).toBe('Terakhir diubah pada 15 Nov 2036, 20.00 WITA');
    });
});

// D-96 (3): sama dengan D-94 C5.
describe('lateToleranceCurrentText (D-96)', () => {
    it('menampilkan menit atau "Belum diatur"', () => {
        expect(lateToleranceCurrentText(20)).toBe(
            'Toleransi saat ini: 20 menit',
        );
        expect(lateToleranceCurrentText(null)).toBe(
            'Toleransi saat ini: Belum diatur',
        );
    });
});
