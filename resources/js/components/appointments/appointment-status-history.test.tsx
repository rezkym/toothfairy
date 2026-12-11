import { cleanup, render, screen, within } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { AppointmentStatusHistory } from '@/components/appointments/appointment-status-history';
import type { PatientAppointmentEvent } from '@/components/appointments/appointment-detail';

// Harapan dari domains/04-booking/ui.md §2.3 ("riwayat status (daftar baris dari appointment_events)"), design/04-components/03-tables-lists.md §Daftar baris dan ringkasan (daftar
// baris), design/04-components/02-cards-alerts-badges.md §7 (badge teks label server + tone), design/04-components/05-overlays-feedback.md §8 (kosong: bingkai + judul tetap + satu kalimat), design/05-ux-writing.md §15.1
// (tanggal ringkas + jam titik + zona cabang) dan jawaban orchestrator D-139 butir 4 (teks persis).
afterEach(() => cleanup());

const events: PatientAppointmentEvent[] = [
    {
        id: 1,
        to_status: 'pending_approval',
        to_status_label: 'Menunggu Persetujuan',
        reason: null,
        occurred_at: '2026-11-09T03:15:00.000000Z',
    },
    {
        id: 2,
        to_status: 'rejected',
        to_status_label: 'Ditolak',
        reason: 'Jadwal dokter berubah.',
        occurred_at: '2026-11-09T05:30:00.000000Z',
    },
];

describe('AppointmentStatusHistory (domains/04-booking/ui.md §2.3, D-139)', () => {
    it('seksi bertajuk h2 "Riwayat status" dalam bingkai kartu', () => {
        render(
            <AppointmentStatusHistory
                events={events}
                timezone="Asia/Jakarta"
            />,
        );

        const section = document.querySelector(
            '[data-test="appointment-history"]',
        );

        expect(
            screen.getByRole('heading', { level: 2, name: 'Riwayat status' }),
        ).toBeTruthy();
        expect(section?.getAttribute('data-slot')).toBe('card');
        expect(section?.className).toContain('shadow-none');
    });

    it('daftar berurutan <ol> mengikuti urutan server, satu baris per kejadian', () => {
        render(
            <AppointmentStatusHistory
                events={events}
                timezone="Asia/Jakarta"
            />,
        );

        expect(screen.getByRole('list').tagName).toBe('OL');
        expect(
            screen.getAllByRole('listitem').map((item) => item.dataset.test),
        ).toEqual(['appointment-event-1', 'appointment-event-2']);
    });

    it('baris: badge label server + tone, waktu zona cabang dengan singkatan, alasan bila ada', () => {
        render(
            <AppointmentStatusHistory
                events={events}
                timezone="Asia/Jakarta"
            />,
        );

        const first = screen.getAllByRole('listitem')[0];
        const second = screen.getAllByRole('listitem')[1];

        expect(first.querySelector('[data-slot="badge"]')?.textContent).toBe(
            'Menunggu Persetujuan',
        );
        expect(
            first
                .querySelector('[data-slot="badge"]')
                ?.getAttribute('data-tone'),
        ).toBe('warning');
        expect(within(first).getByText('9 Nov 2026, 10.15 WIB')).toBeTruthy();
        expect(
            first.querySelector('[data-test="appointment-event-reason"]'),
        ).toBeNull();

        expect(second.querySelector('[data-slot="badge"]')?.textContent).toBe(
            'Ditolak',
        );
        expect(
            second
                .querySelector('[data-slot="badge"]')
                ?.getAttribute('data-tone'),
        ).toBe('danger');
        expect(within(second).getByText('9 Nov 2026, 12.30 WIB')).toBeTruthy();
        expect(
            second.querySelector('[data-test="appointment-event-reason"]')
                ?.textContent,
        ).toBe('Jadwal dokter berubah.');
    });

    it('waktu tabular-nums dan memakai zona cabang yang diberikan (WIT = +09:00)', () => {
        render(
            <AppointmentStatusHistory
                events={[events[0]]}
                timezone="Asia/Jayapura"
            />,
        );

        const time = screen.getByText('9 Nov 2026, 12.15 WIT');

        expect(time.className).toContain('tabular-nums');
    });

    it('kosong: bingkai dan judul tetap, kalimat persis, tanpa daftar', () => {
        render(
            <AppointmentStatusHistory events={[]} timezone="Asia/Jakarta" />,
        );

        expect(
            screen.getByRole('heading', { level: 2, name: 'Riwayat status' }),
        ).toBeTruthy();
        expect(screen.getByText('Belum ada riwayat status.')).toBeTruthy();
        expect(screen.queryByRole('list')).toBeNull();
    });
});
