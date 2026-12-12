import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { AppointmentInfoCards } from '@/components/appointments/appointment-info-cards';
import type { PatientAppointmentDetail } from '@/components/appointments/appointment-detail';

// Harapan dari design/04-components/02-cards-alerts-badges.md §4 Kartu info (kotak ikon 40px + judul 16/600 + deskripsi 14px abu; 2 kolom desktop,
// 1 kolom ponsel), domains/04-booking/ui.md §2.3 (kartu info: pasien, dokter, cabang, sesi), design/05-ux-writing.md §15.1 (tanggal lengkap + rentang
// jam + singkatan zona cabang) dan jawaban orchestrator D-139 butir 2 (label dan urutan).
afterEach(() => cleanup());

const appointment: PatientAppointmentDetail = {
    id: 7,
    reference_number: 'BK-20261110-0001',
    patient_name: 'Dodi Pemilik',
    doctor_name: 'drg. Rina Wijaya',
    branch_name: 'Cabang Utama',
    branch_timezone: 'Asia/Jakarta',
    starts_at: '2026-11-10T01:00:00.000000Z',
    ends_at: '2026-11-10T05:00:00.000000Z',
    status: 'registered',
    status_label: 'Terdaftar',
    queue_number: 7,
    rejection_reason: null,
    cancellation_reason: null,
    can_cancel: false,
    can_reschedule: false,
    cancellation_cutoff_passed: false,
    has_pending_reschedule: false,
};

describe('AppointmentInfoCards (design/04-components/02-cards-alerts-badges.md §4, D-139)', () => {
    it('empat kartu berurutan: Pasien, Dokter, Cabang, Jadwal', () => {
        render(<AppointmentInfoCards appointment={appointment} />);

        const items = screen.getAllByRole('listitem');

        expect(items.map((item) => item.dataset.test)).toEqual([
            'appointment-info-patient',
            'appointment-info-doctor',
            'appointment-info-branch',
            'appointment-info-session',
        ]);
        expect(
            screen
                .getAllByRole('heading', { level: 3 })
                .map((h) => h.textContent),
        ).toEqual(['Pasien', 'Dokter', 'Cabang', 'Jadwal']);
    });

    it('nilai kartu: nama pasien, dokter, cabang', () => {
        render(<AppointmentInfoCards appointment={appointment} />);

        const value = (key: string) =>
            document.querySelector(
                `[data-test="appointment-info-value-${key}"]`,
            )?.textContent;

        expect(value('patient')).toBe('Dodi Pemilik');
        expect(value('doctor')).toBe('drg. Rina Wijaya');
        expect(value('branch')).toBe('Cabang Utama');
    });

    it('varian kartu data: nilai 14px berwarna teks utama (bukan abu), judul 16px/600 [keputusan USER 11 Nov 2026, D-144]', () => {
        render(<AppointmentInfoCards appointment={appointment} />);

        for (const key of ['patient', 'doctor', 'branch', 'session']) {
            const value = document.querySelector(
                `[data-test="appointment-info-value-${key}"]`,
            );

            expect(value?.className).toContain('text-sm');
            expect(value?.className).toContain('text-foreground');
            expect(value?.className).not.toContain('text-muted-foreground');
        }

        expect(
            screen.getAllByRole('heading', { level: 3 })[0].className,
        ).toContain('font-semibold');
    });

    it('Jadwal: tanggal lengkap baris 1, rentang jam + zona cabang baris 2 (design/05-ux-writing.md §15.1)', () => {
        render(<AppointmentInfoCards appointment={appointment} />);

        expect(screen.getByText('Selasa, 10 November 2026')).toBeTruthy();
        expect(screen.getByText('08.00–12.00 WIB')).toBeTruthy();
    });

    it('zona cabang dipakai, bukan zona peramban (WITA = +08:00)', () => {
        render(
            <AppointmentInfoCards
                appointment={{
                    ...appointment,
                    branch_timezone: 'Asia/Makassar',
                }}
            />,
        );

        expect(screen.getByText('09.00–13.00 WITA')).toBeTruthy();
    });

    it('grid 2 kolom ≥768px dan 1 kolom ponsel; kartu tanpa bayangan (design/04-components/02-cards-alerts-badges.md §4)', () => {
        render(<AppointmentInfoCards appointment={appointment} />);

        const list = screen.getByRole('list');

        expect(list.className).toContain('md:grid-cols-2');
        expect(list.className).not.toContain('shadow');
        expect(
            screen
                .getAllByRole('listitem')[0]
                .querySelector('[data-slot="card"]'),
        ).not.toBeNull();
    });
});
