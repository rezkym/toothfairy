import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { createRef } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { AppointmentActions } from '@/components/appointments/appointment-actions';
import type { PatientAppointmentDetail } from '@/components/appointments/appointment-detail';

vi.mock('@inertiajs/react', () => ({ router: { post: vi.fn() } }));

// Harapan dari design/06 §3 baris `patient/appointments/show` (aksi sekunder "Batalkan pendaftaran"/"Tarik
// pendaftaran" = outline merah + dialog; lewat cutoff tombol TIDAK tampil, diganti teks persis), design/04 §1
// (`destructive` hanya di dalam dialog; pemicu di halaman = outline bertuliskan merah), design/07 §2 (kata baku
// tombol), 03-system-design §2.2 D-138 (boolean `can_cancel`, `cancellation_cutoff_passed`; menit cutoff dari
// `bookingRules`, bukan angka tertulis) dan teks D-140 (jawaban orchestrator `msg_1984376d0145`).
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
        can_cancel: true,
        can_reschedule: false,
        cancellation_cutoff_passed: false,
        has_pending_reschedule: false,
        ...overrides,
    };
}

function renderActions(value: PatientAppointmentDetail, cutoffMinutes = 60) {
    return render(
        <AppointmentActions
            appointment={value}
            cutoffMinutes={cutoffMinutes}
            contentRef={createRef<HTMLDivElement>()}
        />,
    );
}

describe('AppointmentActions (design/06 §3, D-138, D-140)', () => {
    it('registered + can_cancel → tombol "Batalkan pendaftaran" berupa outline bertuliskan merah, bukan destructive', () => {
        renderActions(appointment());

        const button = screen.getByRole('button', {
            name: 'Batalkan pendaftaran',
        });
        expect(button.className).toContain('border-input');
        expect(button.className).toContain('text-danger-foreground');
        expect(button.className).not.toContain('bg-destructive');
        expect(button.getAttribute('data-test')).toBe(
            'cancel-appointment-button',
        );
        expect(screen.queryByRole('dialog')).toBeNull();
    });

    it('pending_approval + can_cancel → tombol "Tarik pendaftaran"', () => {
        renderActions(
            appointment({
                status: 'pending_approval',
                status_label: 'Menunggu Persetujuan',
                queue_number: null,
            }),
        );

        expect(
            screen.getByRole('button', { name: 'Tarik pendaftaran' }),
        ).not.toBeNull();
        expect(
            screen.queryByRole('button', { name: 'Batalkan pendaftaran' }),
        ).toBeNull();
    });

    it('klik tombol membuka dialog konfirmasi yang menyebut nama pasien', () => {
        renderActions(appointment());
        fireEvent.click(
            screen.getByRole('button', { name: 'Batalkan pendaftaran' }),
        );

        expect(screen.getByRole('dialog')).not.toBeNull();
        expect(
            screen.getByText('Batalkan pendaftaran Dodi Pemilik?'),
        ).not.toBeNull();
    });

    it('lewat cutoff → tanpa tombol, teks persis dengan menit dari bookingRules', () => {
        renderActions(
            appointment({
                can_cancel: false,
                cancellation_cutoff_passed: true,
            }),
            60,
        );

        expect(screen.queryByRole('button')).toBeNull();
        expect(
            screen.getByText(
                'Batas pembatalan sudah lewat (60 menit sebelum sesi). Hubungi petugas.',
            ),
        ).not.toBeNull();
    });

    it('menit cutoff diambil dari props, bukan angka tertulis di komponen', () => {
        renderActions(
            appointment({
                can_cancel: false,
                cancellation_cutoff_passed: true,
            }),
            90,
        );

        expect(
            screen.getByText(
                'Batas pembatalan sudah lewat (90 menit sebelum sesi). Hubungi petugas.',
            ),
        ).not.toBeNull();
    });

    it('status lain (can_cancel false, cutoff tidak lewat) → tidak merender apa pun', () => {
        const { container } = renderActions(
            appointment({
                status: 'completed',
                status_label: 'Selesai',
                can_cancel: false,
            }),
        );

        expect(container.innerHTML).toBe('');
    });

    it('teks cutoff dan tombol tidak pernah tampil bersamaan', () => {
        renderActions(appointment());

        expect(screen.queryByText(/Batas pembatalan sudah lewat/)).toBeNull();
    });
});
