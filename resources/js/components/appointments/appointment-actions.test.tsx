import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { createRef } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { AppointmentActions } from '@/components/appointments/appointment-actions';
import type { PatientAppointmentDetail } from '@/components/appointments/appointment-detail';

// Link asli dipakai tombol "Ubah jadwal" (MT-T4.7-02); hanya router.post yang dipalsukan.
vi.mock('@inertiajs/react', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/react')>()),
    router: { post: vi.fn() },
}));

// Harapan dari domains/04-booking/ui.md §2.3 `patient/appointments/show` (aksi sekunder "Batalkan pendaftaran"/"Tarik
// pendaftaran" = outline merah + dialog; lewat cutoff tombol TIDAK tampil, diganti teks persis), domains/04-booking/ui.md §3.3
// (`destructive` hanya di dalam dialog; pemicu di halaman = outline bertuliskan merah), design/05-ux-writing.md §4 (kata baku
// tombol), domains/04-booking/backend.md §5 D-138 (boolean `can_cancel`, `cancellation_cutoff_passed`; menit cutoff dari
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

describe('AppointmentActions (domains/04-booking/ui.md §2.3, D-138, D-140)', () => {
    it('registered + can_cancel → tombol "Batalkan pendaftaran" berupa outline bertuliskan merah, bukan destructive', () => {
        renderActions(appointment());

        const button = screen.getByRole('button', {
            name: 'Batalkan pendaftaran',
        });
        expect(button.getAttribute('data-variant')).toBe('outline');
        // Warna teks merah terhitung: Browser PatientAppointmentShowTest (it "BOOK-07, D-130 … tombol outline merah").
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

    // MT-T4.7-02, D-143 butir 1: "Ubah jadwal" = tombol UTAMA (domains/04-booking/ui.md §3.3: aksi lain sekunder), tautan GET ke
    // halaman booking mode ubah jadwal (domains/04-booking/backend.md §5 D-138/D-131), tampil bila `can_reschedule`.
    it('registered + can_reschedule → tautan utama "Ubah jadwal" ke /booking?reschedule_appointment_id, sebelum tombol batal', () => {
        renderActions(appointment({ can_reschedule: true }));

        const link = screen.getByRole('link', { name: 'Ubah jadwal' });
        const cancel = screen.getByRole('button', {
            name: 'Batalkan pendaftaran',
        });

        expect(link.getAttribute('href')).toBe(
            '/booking?reschedule_appointment_id=7',
        );
        expect(link.getAttribute('data-test')).toBe(
            'reschedule-appointment-link',
        );
        expect(link.getAttribute('data-variant')).toBe('default');
        expect(
            link.compareDocumentPosition(cancel) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
    });

    it('can_reschedule false (mis. ada permintaan ubah jadwal menunggu) → tanpa "Ubah jadwal", tombol batal tetap', () => {
        renderActions(
            appointment({
                can_reschedule: false,
                has_pending_reschedule: true,
            }),
        );

        expect(screen.queryByRole('link', { name: 'Ubah jadwal' })).toBeNull();
        expect(
            screen.getByRole('button', { name: 'Batalkan pendaftaran' }),
        ).not.toBeNull();
    });

    it('ponsel: dua tombol bertumpuk penuh lebar; ≥768px satu baris selebar isinya', () => {
        renderActions(appointment({ can_reschedule: true }));

        const block = document.querySelector(
            '[data-test="appointment-actions"]',
        ) as HTMLElement;
        const link = screen.getByRole('link', { name: 'Ubah jadwal' });

        expect(block.className).toContain('flex-col');
        expect(block.className).toContain('md:flex-row');
        expect(link.className).toContain('w-full');
        expect(link.className).toContain('md:w-auto');
    });
});
