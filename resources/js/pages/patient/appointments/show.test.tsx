import { cleanup, render } from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import type {
    PatientAppointmentDetail,
    PatientAppointmentEvent,
} from '@/components/appointments/appointment-detail';
import AppointmentShow from '@/pages/patient/appointments/show';

const { setLayoutProps } = vi.hoisted(() => ({ setLayoutProps: vi.fn() }));

// Link asli dipakai tombol "Ubah jadwal"; Head dirender sebagai <title>, router dipalsukan (dialog batal tidak dibuka di sini).
vi.mock('@inertiajs/react', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/react')>()),
    setLayoutProps,
    router: { post: vi.fn() },
    Head: ({ title }: { title?: string }) => <title>{title}</title>,
}));

beforeEach(() => setLayoutProps.mockReset());
afterEach(cleanup);

/**
 * Isi halaman `patient/appointments/show` dibuktikan di sini, bukan di Browser [D-402]. Harapan dari domains/04-booking/ui.md §2.3, design/03-layout-navigation.md §3,
 * teks D-139 (judul, breadcrumb, urutan blok) dan D-144 (judul breadcrumb terakhir "Pendaftaran"), design/05-ux-writing.md §15.1 (tanggal dan
 * jam zona cabang). Sesi 10 November 2036 (Senin) pukul 08.00–12.00 WIB; bukan hari ini, jadi blok antrean ter-poll tidak muncul.
 */
function appointment(
    overrides: Partial<PatientAppointmentDetail> = {},
): PatientAppointmentDetail {
    return {
        id: 7,
        reference_number: 'BK-20361110-0042',
        patient_name: 'Dodi Pemilik',
        doctor_name: 'drg. Rina Wijaya',
        branch_name: 'Cabang Utama',
        branch_timezone: 'Asia/Jakarta',
        starts_at: '2036-11-10T01:00:00.000000Z',
        ends_at: '2036-11-10T05:00:00.000000Z',
        status: 'registered',
        status_label: 'Terdaftar',
        queue_number: 7,
        rejection_reason: null,
        cancellation_reason: null,
        can_cancel: true,
        can_reschedule: true,
        cancellation_cutoff_passed: false,
        has_pending_reschedule: false,
        ...overrides,
    };
}

const EVENTS: PatientAppointmentEvent[] = [
    {
        id: 1,
        to_status: 'pending_approval',
        to_status_label: 'Menunggu Persetujuan',
        reason: null,
        occurred_at: '2036-11-09T03:15:00.000000Z',
    },
    {
        id: 2,
        to_status: 'registered',
        to_status_label: 'Terdaftar',
        reason: null,
        occurred_at: '2036-11-09T05:30:00.000000Z',
    },
];

function renderPage(
    value: PatientAppointmentDetail,
    events: PatientAppointmentEvent[] = [],
) {
    return render(
        <AppointmentShow
            appointment={value}
            events={events}
            bookingRules={{ self_cancellation_cutoff_minutes: 60 }}
        />,
    );
}

const text = (selector: string) =>
    document.querySelector(selector)!.textContent;

describe('patient/appointments/show (domains/04-booking/ui.md §2.3, D-139, D-144)', () => {
    it('BOOK-06, domains/04-booking/ui.md §2.3 [D-139, D-144]: judul, h1, breadcrumb "Beranda › Pendaftaran" + Kembali ke Beranda, badge, nomor antrean, kartu info zona cabang, riwayat berurutan, tanpa alert', () => {
        renderPage(appointment(), EVENTS);

        expect(text('title')).toBe('Pendaftaran BK-20361110-0042');
        expect(text('h1')).toBe('Pendaftaran BK-20361110-0042');
        expect(document.querySelectorAll('h1')).toHaveLength(1);
        expect(setLayoutProps).toHaveBeenCalledWith({
            breadcrumbs: [
                {
                    title: 'Beranda',
                    href: expect.objectContaining({ url: '/dashboard' }),
                },
                {
                    title: 'Pendaftaran',
                    href: expect.objectContaining({
                        url: '/appointments/7',
                    }),
                },
            ],
            backHref: expect.objectContaining({ url: '/dashboard' }),
        });

        const header = '[data-test="appointment-detail-header"]';
        expect(text(`${header} [data-slot="badge"]`)).toBe('Terdaftar');
        expect(text('[data-test="appointment-meta"]')).toContain(
            'Dodi Pemilik',
        );
        expect(text('[data-test="queue-number"]')).toContain('Nomor antrean');
        expect(text('[data-test="queue-number-value"]')).toBe('7');

        expect(text('[data-test="appointment-info-value-patient"]')).toBe(
            'Dodi Pemilik',
        );
        expect(text('[data-test="appointment-info-value-doctor"]')).toBe(
            'drg. Rina Wijaya',
        );
        expect(text('[data-test="appointment-info-value-branch"]')).toBe(
            'Cabang Utama',
        );
        const session = text('[data-test="appointment-info-value-session"]')!;
        expect(session).toContain('Senin, 10 November 2036');
        expect(session).toContain('08.00–12.00 WIB');

        expect(text('[data-test="appointment-history"] h2')).toBe(
            'Riwayat status',
        );
        expect(
            [
                ...document.querySelectorAll(
                    '[data-test="appointment-history"] li',
                ),
            ].map((li) => (li as HTMLElement).dataset.test),
        ).toEqual(['appointment-event-1', 'appointment-event-2']);
        expect(text('[data-test="appointment-event-1"]')).toContain(
            'Menunggu Persetujuan',
        );
        expect(text('[data-test="appointment-event-1"]')).toContain(
            '9 Nov 2036, 10.15 WIB',
        );
        expect(text('[data-test="appointment-event-2"]')).toContain(
            'Terdaftar',
        );
        expect(text('[data-test="appointment-event-2"]')).toContain(
            '9 Nov 2036, 12.30 WIB',
        );

        // Alasan kosong → tak ada alert.
        expect(document.querySelectorAll('[data-slot="alert"]')).toHaveLength(
            0,
        );
    });

    it('BOOK-06, domains/04-booking/ui.md §2.3, design/04-components/05-overlays-feedback.md §8 [D-139]: menunggu persetujuan → nomor antrean "—"; tanpa riwayat → kalimat kosong, bingkai tetap', () => {
        renderPage(
            appointment({
                status: 'pending_approval',
                status_label: 'Menunggu Persetujuan',
                queue_number: null,
            }),
        );

        expect(text('[data-test="queue-number"]')).toContain('Nomor antrean');
        expect(text('[data-test="queue-number-value"]')).toBe('—');
        expect(
            text('[data-test="appointment-detail-header"] [data-slot="badge"]'),
        ).toBe('Menunggu Persetujuan');
        expect(text('[data-test="appointment-history"] h2')).toBe(
            'Riwayat status',
        );
        expect(text('[data-test="appointment-history"]')).toContain(
            'Belum ada riwayat status.',
        );
        expect(
            document.querySelector('[data-test="appointment-history"] ol'),
        ).toBeNull();
    });

    it('BOOK-06, design/04-components/02-cards-alerts-badges.md §3 [D-139]: alasan ditolak (danger, role alert), alasan dibatalkan (info, role status), permintaan ubah jadwal menunggu (info) tampil di halaman dengan teks lengkap', () => {
        const rejected = renderPage(
            appointment({
                status: 'rejected',
                status_label: 'Ditolak',
                queue_number: null,
                rejection_reason: 'Jadwal dokter berubah.',
                can_cancel: false,
                can_reschedule: false,
            }),
        );
        const rejectedNotice = document.querySelector(
            '[data-test="appointment-notice-rejected"]',
        )!;
        expect(rejectedNotice.textContent).toContain('Pendaftaran ditolak');
        expect(rejectedNotice.textContent).toContain('Jadwal dokter berubah.');
        expect(rejectedNotice.getAttribute('role')).toBe('alert');
        expect(text('[data-test="queue-number-value"]')).toBe('—');
        rejected.unmount();

        const cancelled = renderPage(
            appointment({
                status: 'cancelled',
                status_label: 'Dibatalkan',
                cancellation_reason: 'Sesi dibatalkan klinik.',
                can_cancel: false,
                can_reschedule: false,
            }),
        );
        const cancelledNotice = document.querySelector(
            '[data-test="appointment-notice-cancelled"]',
        )!;
        expect(cancelledNotice.textContent).toContain('Pendaftaran dibatalkan');
        expect(cancelledNotice.textContent).toContain(
            'Sesi dibatalkan klinik.',
        );
        expect(cancelledNotice.getAttribute('role')).toBe('status');
        cancelled.unmount();

        renderPage(appointment({ has_pending_reschedule: true }));
        const pending = document.querySelector(
            '[data-test="appointment-notice-pending-reschedule"]',
        )!;
        expect(pending.textContent).toContain(
            'Permintaan ubah jadwal menunggu persetujuan',
        );
        expect(pending.textContent).toContain(
            'Petugas akan menyetujui atau menolak permintaan Anda. Jadwal saat ini tetap berlaku sampai ada keputusan.',
        );
    });
});
