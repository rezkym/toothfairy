import { describe, expect, it } from 'vite-plus/test';

import {
    isQueueToday,
    patientDelayText,
} from '@/components/appointments/queue-today';

// Harapan dari domains/05-queue/ui.md §3 (kartu "Antrean hari ini" bila ada pendaftaran hari ini; blok antrean detail "bila hari
// ini"), design/05-ux-writing.md §15.1 (tanggal di zona cabang) dan D-158 butir 1: hanya penyaring tampilan, status yang punya nomor
// antrean aktif (registered/waiting/in_service/late).
const TODAY_WIB = {
    // 01.00Z = 08.00 WIB, 11 Nov 2026.
    starts_at: '2026-11-11T01:00:00.000000Z',
    branch_timezone: 'Asia/Jakarta',
    status: 'registered',
};
// 03.00Z = 10.00 WIB pada 11 Nov 2026.
const NOW = new Date('2026-11-11T03:00:00Z');

describe('isQueueToday (domains/05-queue/ui.md §3, D-158 butir 1)', () => {
    it('sesi hari ini di zona cabang dengan status bernomor aktif → true', () => {
        for (const status of ['registered', 'waiting', 'in_service', 'late']) {
            expect(isQueueToday({ ...TODAY_WIB, status }, NOW)).toBe(true);
        }
    });

    it('status tanpa nomor aktif (menunggu persetujuan, selesai, tidak hadir, batal, ditolak) → false', () => {
        for (const status of [
            'pending_approval',
            'completed',
            'no_show',
            'cancelled',
            'rejected',
        ]) {
            expect(isQueueToday({ ...TODAY_WIB, status }, NOW)).toBe(false);
        }
    });

    it('sesi besok atau kemarin di zona cabang → false', () => {
        expect(
            isQueueToday(
                { ...TODAY_WIB, starts_at: '2026-11-12T01:00:00.000000Z' },
                NOW,
            ),
        ).toBe(false);
        expect(
            isQueueToday(
                { ...TODAY_WIB, starts_at: '2026-11-10T01:00:00.000000Z' },
                NOW,
            ),
        ).toBe(false);
    });

    it('tanggal dibandingkan di zona cabang, bukan UTC: 23.30 WIB 10 Nov (16.30Z) bukan hari ini pada 00.30 WIB 11 Nov', () => {
        const justAfterMidnight = new Date('2026-11-10T17:30:00Z');

        expect(
            isQueueToday(
                { ...TODAY_WIB, starts_at: '2026-11-10T16:30:00.000000Z' },
                justAfterMidnight,
            ),
        ).toBe(false);
        // Zona Jayapura (UTC+9): 16.30Z 10 Nov = 01.30 WIT 11 Nov → hari ini pada 02.30 WIT.
        expect(
            isQueueToday(
                {
                    ...TODAY_WIB,
                    branch_timezone: 'Asia/Jayapura',
                    starts_at: '2026-11-10T16:30:00.000000Z',
                },
                justAfterMidnight,
            ),
        ).toBe(true);
    });
});

// Kalimat baku jadwal mundur untuk pasien: domains/05-queue/ui.md §4 (dipakai persis, tanpa alasan) dan D-703.
describe('patientDelayText (domains/05-queue/ui.md §4, D-703)', () => {
    it('kalimat baku dengan menit dari isian petugas', () => {
        expect(patientDelayText(40)).toBe(
            'Pelayanan diperkirakan mundur sekitar 40 menit. Terima kasih atas kesabaran Anda.',
        );
        expect(patientDelayText(5)).toBe(
            'Pelayanan diperkirakan mundur sekitar 5 menit. Terima kasih atas kesabaran Anda.',
        );
        expect(patientDelayText(180)).toBe(
            'Pelayanan diperkirakan mundur sekitar 180 menit. Terima kasih atas kesabaran Anda.',
        );
    });
});
