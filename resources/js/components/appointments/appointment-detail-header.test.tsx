import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { AppointmentDetailHeader } from '@/components/appointments/appointment-detail-header';
import type { PatientAppointmentDetail } from '@/components/appointments/appointment-detail';

// Harapan dari domains/04-booking/ui.md §2.3 patient/appointments/show (header objek: "Pendaftaran BK-…" + badge status +
// angka kanan "Nomor antrean" atau "—"), design/03-layout-navigation.md §5 (h1 hanya ≥1024px di halaman pasien, D-46), design/04-components/02-cards-alerts-badges.md §8.1
// (badge teks label server + tone) dan jawaban orchestrator D-139 butir 1.
afterEach(() => cleanup());

function appointment(
    overrides: Partial<PatientAppointmentDetail> = {},
): PatientAppointmentDetail {
    return {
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
        ...overrides,
    };
}

describe('AppointmentDetailHeader (domains/04-booking/ui.md §2.3, D-139)', () => {
    it('h1 "Pendaftaran {nomor BK}" hanya tampil ≥1024px (ponsel/tablet h1 ada di top bar)', () => {
        render(<AppointmentDetailHeader appointment={appointment()} />);

        const heading = screen.getByRole('heading', { level: 1 });

        expect(heading.textContent).toBe('Pendaftaran BK-20261110-0001');
        expect(heading.className).toContain('hidden');
        expect(heading.className).toContain('lg:block');
        expect(heading.className).toContain('text-2xl');
        expect(heading.className).toContain('font-semibold');
    });

    it('nomor BK lengkap tampil sebagai paragraf (bukan heading) di bawah 1024px dan tidak dipotong [keputusan USER 11 Nov 2026, D-144]', () => {
        render(<AppointmentDetailHeader appointment={appointment()} />);

        const reference = screen.getByText('BK-20261110-0001', {
            selector: '[data-test="appointment-reference"]',
        });

        expect(reference.tagName).toBe('P');
        expect(reference.className).toContain('lg:hidden');
        expect(reference.className).toContain('break-all');
        expect(reference.className).not.toContain('truncate');
    });

    it('badge memakai teks status_label dari server dan tone dari status (design/04-components/02-cards-alerts-badges.md §8.1)', () => {
        render(
            <AppointmentDetailHeader
                appointment={appointment({
                    status: 'pending_approval',
                    status_label: 'Menunggu Persetujuan',
                    queue_number: null,
                })}
            />,
        );

        const badge = document.querySelector('[data-slot="badge"]');

        expect(badge?.textContent).toBe('Menunggu Persetujuan');
        expect(badge?.getAttribute('data-tone')).toBe('warning');
    });

    it('baris meta menyebut nama pasien', () => {
        render(<AppointmentDetailHeader appointment={appointment()} />);

        expect(screen.getByText('Dodi Pemilik').dataset.test).toBe(
            'appointment-meta',
        );
    });

    it('angka kanan: label "Nomor antrean" + nomor tabular-nums tanpa nol di depan', () => {
        render(<AppointmentDetailHeader appointment={appointment()} />);

        expect(screen.getByText('Nomor antrean')).toBeTruthy();
        const value = screen.getByText('7');

        expect(value.dataset.test).toBe('queue-number-value');
        expect(value.className).toContain('tabular-nums');
        expect(value.className).toContain('font-bold');
    });

    it('menunggu persetujuan (queue_number null) → "—", bukan "0" atau kosong', () => {
        render(
            <AppointmentDetailHeader
                appointment={appointment({ queue_number: null })}
            />,
        );

        expect(screen.getByText('Nomor antrean')).toBeTruthy();
        expect(screen.getByText('—').dataset.test).toBe('queue-number-value');
    });
});
