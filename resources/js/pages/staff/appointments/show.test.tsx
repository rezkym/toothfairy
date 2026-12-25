import { cleanup, render } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { staffAppointment } from '@/test-support/appointments/staff-appointment-fixture';
import StaffAppointmentShow from '@/pages/staff/appointments/show';

const { setLayoutProps } = vi.hoisted(() => ({ setLayoutProps: vi.fn() }));

vi.mock('@inertiajs/react', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/react')>()),
    router: { post: vi.fn() },
    setLayoutProps,
    Head: ({ title }: { title?: string }) => <title>{title}</title>,
}));

// D-402: isi halaman `staff/appointments/show` (domains/04-booking/ui.md §2.4 [D-28, D-142]) dibuktikan di sini (dulu Browser
// `StaffAppointmentShowTest`, ID sumber sama); tiap komponen punya test sendiri (`staff-appointment-*.test.tsx`), props
// dan whitelist: Feature `Appointments/StaffAppointmentShowTest` (D-141).
afterEach(() => {
    cleanup();
    setLayoutProps.mockReset();
});

const byTest = (testId: string) =>
    document.querySelector(`[data-test="${testId}"]`);

describe('staff/appointments/show isi halaman (BOOK-10, D-142)', () => {
    it('BOOK-10, domains/04-booking/ui.md §2.4 [D-28, D-142]: judul, h1, breadcrumb, badge, nomor antrean, lima kartu info zona cabang, riwayat berurutan', () => {
        render(
            <StaffAppointmentShow
                appointment={staffAppointment({
                    reference_number: 'BK-20261110-0042',
                    source: 'online',
                    source_label: 'Online',
                    medical_record_number: 'RM-2036-00012',
                })}
                events={[
                    {
                        id: 1,
                        to_status: 'pending_approval',
                        to_status_label: 'Menunggu Persetujuan',
                        reason: null,
                        occurred_at: '2026-11-09T03:15:00.000000Z',
                    },
                    {
                        id: 2,
                        to_status: 'registered',
                        to_status_label: 'Terdaftar',
                        reason: null,
                        occurred_at: '2026-11-09T05:30:00.000000Z',
                    },
                ]}
            />,
        );

        expect(document.querySelector('title')?.textContent).toBe(
            'Pendaftaran BK-20261110-0042',
        );
        expect(document.querySelector('h1')?.textContent).toBe(
            'Pendaftaran BK-20261110-0042',
        );
        expect(setLayoutProps).toHaveBeenCalledWith({
            breadcrumbs: [
                {
                    title: 'Beranda',
                    href: expect.objectContaining({ url: '/staff/dashboard' }),
                },
                {
                    title: 'Pendaftaran',
                    href: expect.objectContaining({
                        url: '/staff/appointments/7',
                    }),
                },
            ],
        });
        expect(
            document.querySelector(
                '[data-test="appointment-detail-header"] [data-slot="badge"]',
            )?.textContent,
        ).toBe('Terdaftar');
        expect(byTest('queue-number')?.textContent).toContain('Nomor antrean');
        expect(byTest('queue-number-value')?.textContent).toBe('7');
        expect(byTest('appointment-info-value-patient')?.textContent).toContain(
            'Dodi Pemilik',
        );
        expect(byTest('appointment-info-value-patient')?.textContent).toContain(
            'No. RM RM-2036-00012',
        );
        expect(byTest('appointment-info-value-doctor')?.textContent).toContain(
            'drg. Rina Wijaya',
        );
        expect(byTest('appointment-info-value-branch')?.textContent).toContain(
            'Cabang Utama',
        );
        expect(byTest('appointment-info-value-session')?.textContent).toContain(
            'Selasa, 10 November 2026',
        );
        expect(byTest('appointment-info-value-session')?.textContent).toContain(
            '08.00–12.00 WIB',
        );
        expect(byTest('appointment-info-value-source')?.textContent).toContain(
            'Online',
        );
        expect(
            document.querySelector('[data-test="appointment-history"] h2')
                ?.textContent,
        ).toBe('Riwayat status');
        expect(byTest('appointment-event-1')?.textContent).toContain(
            'Menunggu Persetujuan',
        );
        expect(byTest('appointment-event-1')?.textContent).toContain(
            '9 Nov 2026, 10.15 WIB',
        );
        expect(byTest('appointment-event-2')?.textContent).toContain(
            'Terdaftar',
        );
        expect(byTest('appointment-event-2')?.textContent).toContain(
            '9 Nov 2026, 12.30 WIB',
        );
        expect(
            [
                ...document.querySelectorAll(
                    '[data-test="appointment-history"] li',
                ),
            ].map((item) => item.getAttribute('data-test')),
        ).toEqual(['appointment-event-1', 'appointment-event-2']);
        // Alasan kosong → tak ada alert.
        expect(document.querySelectorAll('[data-slot="alert"]')).toHaveLength(
            0,
        );
    });

    it('BOOK-10, domains/04-booking/ui.md §2.4, design/04-components/05-overlays-feedback.md §8: menunggu persetujuan → nomor antrean "—" dan tombol batal; tanpa riwayat → kalimat kosong, bingkai tetap', () => {
        render(
            <StaffAppointmentShow
                appointment={staffAppointment({
                    status: 'pending_approval',
                    status_label: 'Menunggu Persetujuan',
                    queue_number: null,
                })}
                events={[]}
            />,
        );

        expect(byTest('queue-number')?.textContent).toContain('Nomor antrean');
        expect(byTest('queue-number-value')?.textContent).toBe('—');
        expect(
            document.querySelector(
                '[data-test="appointment-detail-header"] [data-slot="badge"]',
            )?.textContent,
        ).toBe('Menunggu Persetujuan');
        expect(byTest('cancel-appointment-button')?.textContent).toContain(
            'Batalkan pendaftaran',
        );
        expect(
            document.querySelector('[data-test="appointment-history"] h2')
                ?.textContent,
        ).toBe('Riwayat status');
        expect(byTest('appointment-history')?.textContent).toContain(
            'Belum ada riwayat status.',
        );
        expect(
            document.querySelector('[data-test="appointment-history"] ol'),
        ).toBeNull();
    });

    it('BOOK-10, design/04-components/02-cards-alerts-badges.md §3 [D-142 butir 4]: alasan ditolak (danger), alasan dibatalkan (info), permintaan ubah jadwal menunggu (info) lengkap dengan teks', () => {
        render(
            <StaffAppointmentShow
                appointment={staffAppointment({
                    status: 'rejected',
                    status_label: 'Ditolak',
                    queue_number: null,
                    rejection_reason: 'Jadwal dokter berubah.',
                    can_cancel: false,
                })}
                events={[]}
            />,
        );

        const rejected = byTest('appointment-notice-rejected');

        expect(rejected?.textContent).toContain('Pendaftaran ditolak');
        expect(rejected?.textContent).toContain('Jadwal dokter berubah.');
        expect(rejected?.getAttribute('role')).toBe('alert');
        expect(byTest('queue-number-value')?.textContent).toBe('—');
        expect(byTest('cancel-appointment-button')).toBeNull();

        cleanup();
        render(
            <StaffAppointmentShow
                appointment={staffAppointment({
                    status: 'cancelled',
                    status_label: 'Dibatalkan',
                    cancellation_reason: 'Sesi dibatalkan klinik.',
                    can_cancel: false,
                })}
                events={[]}
            />,
        );

        const cancelled = byTest('appointment-notice-cancelled');

        expect(cancelled?.textContent).toContain('Pendaftaran dibatalkan');
        expect(cancelled?.textContent).toContain('Sesi dibatalkan klinik.');
        expect(cancelled?.getAttribute('role')).toBe('status');
        expect(byTest('cancel-appointment-button')).toBeNull();

        cleanup();
        render(
            <StaffAppointmentShow
                appointment={staffAppointment({
                    has_pending_reschedule: true,
                })}
                events={[]}
            />,
        );

        const pending = byTest('appointment-notice-pending-reschedule');

        expect(pending?.textContent).toContain(
            'Ada permintaan ubah jadwal yang menunggu persetujuan',
        );
        expect(pending?.textContent).toContain(
            'Ubah jadwal ditahan sampai permintaan itu disetujui atau ditolak.',
        );
    });
});
