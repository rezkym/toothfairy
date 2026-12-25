import {
    cleanup,
    fireEvent,
    render,
    screen,
    within,
} from '@testing-library/react';
import { createRef } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { StaffAppointmentActions } from '@/components/appointments/staff-appointment-actions';
import { staffAppointment } from '@/test-support/appointments/staff-appointment-fixture';
import { resetRecipientsHook } from '@/test-support/whatsapp/whatsapp-test-fixtures';

// Link asli dipakai tombol "Ubah jadwal" (MT-T4.7-02); hanya router.post yang dipalsukan.
const post = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/react')>()),
    router: { post },
}));

// Harapan dari domains/04-booking/ui.md §2.4 `staff/appointments/show` (aksi sekunder "Batalkan pendaftaran" = outline merah →
// dialog alasan wajib; hanya untuk status yang boleh dibatalkan petugas), domains/04-booking/ui.md §2.4 (`destructive` hanya di dalam
// dialog; pemicu di halaman = outline bertuliskan merah), domains/04-booking/backend.md §5 D-141 (`can_cancel`) dan D-142 butir 1
// (blok setelah kartu info, penuh lebar <768px, tidak sticky).
vi.mock(
    '@/hooks/use-whatsapp-recipients',
    async () =>
        (await import('@/test-support/whatsapp/whatsapp-test-fixtures'))
            .recipientsHookMock,
);

afterEach(() => {
    resetRecipientsHook();
    cleanup();
    post.mockReset();
});

function renderActions(overrides = {}) {
    return render(
        <StaffAppointmentActions
            appointment={staffAppointment(overrides)}
            contentRef={createRef<HTMLDivElement>()}
        />,
    );
}

describe('StaffAppointmentActions (D-141, D-142 butir 1)', () => {
    it('can_cancel → tombol "Batalkan pendaftaran" outline bertuliskan merah, bukan destructive', () => {
        renderActions();

        const button = screen.getByRole('button', {
            name: 'Batalkan pendaftaran',
        });

        expect(button.getAttribute('data-variant')).toBe('outline');
        // Warna teks merah terhitung: Browser StaffAppointmentShowTest (it "BOOK-10, D-142 butir 1 … tombol outline merah").
        expect(button.getAttribute('data-test')).toBe(
            'cancel-appointment-button',
        );
        expect(screen.queryByRole('dialog')).toBeNull();
    });

    it('blok aksi penuh lebar di ponsel dan tidak menempel (tanpa sticky)', () => {
        renderActions();

        const block = document.querySelector(
            '[data-test="appointment-actions"]',
        ) as HTMLElement;
        const button = screen.getByRole('button', {
            name: 'Batalkan pendaftaran',
        });

        expect(block.className).not.toContain('sticky');
        expect(button.className).toContain('w-full');
        expect(button.className).toContain('md:w-auto');
    });

    it('klik tombol membuka dialog yang menyebut nama pasien dan memuat field alasan', () => {
        renderActions();
        fireEvent.click(
            screen.getByRole('button', { name: 'Batalkan pendaftaran' }),
        );

        expect(screen.getByRole('dialog')).not.toBeNull();
        expect(
            screen.getByText('Batalkan pendaftaran Dodi Pemilik?'),
        ).not.toBeNull();
        expect(screen.getByLabelText('Alasan pembatalan')).not.toBeNull();
    });

    it.each(['completed', 'rejected', 'cancelled', 'no_show', 'in_service'])(
        'status %s (can_cancel false) → tidak merender apa pun',
        (status) => {
            const { container } = renderActions({
                status,
                can_cancel: false,
                can_reschedule: false,
            });

            expect(container.innerHTML).toBe('');
        },
    );

    // MT-T4.7-02, D-143 butir 1: "Ubah jadwal" sekunder (outline, domains/04-booking/ui.md §2.4) sebelum "Batalkan pendaftaran", tautan GET
    // ke walk-in mode ubah jadwal (domains/04-booking/backend.md §5 D-141/D-131), bila `can_reschedule`.
    it.each(['registered', 'late'])(
        '%s + can_reschedule → tautan outline "Ubah jadwal" ke walk-in mode ubah jadwal, sebelum tombol batal',
        (status) => {
            renderActions({ status, can_reschedule: true });

            const link = screen.getByRole('link', { name: 'Ubah jadwal' });
            const cancel = screen.getByRole('button', {
                name: 'Batalkan pendaftaran',
            });

            expect(link.getAttribute('href')).toBe(
                '/staff/walk-in/create?reschedule_appointment_id=7',
            );
            expect(link.getAttribute('data-test')).toBe(
                'reschedule-appointment-link',
            );
            expect(link.getAttribute('data-variant')).toBe('outline');
            // Teks bukan merah (terhitung): Browser StaffAppointmentShowTest (it "BOOK-10, domains/04-booking/ui.md §2.4 … tombol outline \"Ubah jadwal\"").
            expect(link.className).toContain('w-full');
            expect(link.className).toContain('md:w-auto');
            expect(
                link.compareDocumentPosition(cancel) &
                    Node.DOCUMENT_POSITION_FOLLOWING,
            ).toBeTruthy();
        },
    );

    it('can_reschedule false (ubah jadwal ditahan) → tanpa "Ubah jadwal", tombol batal tetap', () => {
        renderActions({ can_reschedule: false, has_pending_reschedule: true });

        expect(screen.queryByRole('link', { name: 'Ubah jadwal' })).toBeNull();
        expect(
            screen.getByRole('button', { name: 'Batalkan pendaftaran' }),
        ).not.toBeNull();
    });
});

describe('StaffAppointmentActions "Buka pemeriksaan" (OQ-25, D-241 butir 2)', () => {
    it('visit_url ada → tautan "Buka pemeriksaan" ke URL server, tombol utama (satu-satunya), sebelum aksi lain', () => {
        renderActions({ visit_url: '/staff/visits/9', can_reschedule: false });

        const link = screen.getByRole('link', { name: 'Buka pemeriksaan' });

        expect(link.getAttribute('href')).toBe('/staff/visits/9');
        expect(link.getAttribute('data-test')).toBe('open-visit-link');
        expect(link.getAttribute('data-variant')).toBe('default');
        expect(
            screen
                .getByRole('button', { name: 'Batalkan pendaftaran' })
                .getAttribute('data-variant'),
        ).toBe('outline');
    });

    it('visit_url null → tanpa "Buka pemeriksaan"', () => {
        renderActions({ visit_url: null });

        expect(
            screen.queryByRole('link', { name: 'Buka pemeriksaan' }),
        ).toBeNull();
    });

    it('visit_url ada walau tak ada aksi lain (tidak bisa dibatalkan) → blok aksi tetap tampil', () => {
        renderActions({
            visit_url: '/staff/visits/9',
            can_cancel: false,
            can_reschedule: false,
        });

        expect(
            screen.getByRole('link', { name: 'Buka pemeriksaan' }),
        ).not.toBeNull();
    });
});

describe('StaffAppointmentActions satu tombol utama (domains/04-booking/ui.md §2.4, OQ-25)', () => {
    it('visit_url bersama "Ubah jadwal" dan "Batalkan pendaftaran" → hanya "Buka pemeriksaan" bertombol utama, urutan pertama', () => {
        renderActions({
            visit_url: '/staff/visits/9',
            status: 'late',
            can_reschedule: true,
        });

        const container = document.querySelector(
            '[data-test="appointment-actions"]',
        ) as HTMLElement;
        const controls = [...container.querySelectorAll('a, button')];

        expect(controls.map((control) => control.textContent)).toEqual([
            'Buka pemeriksaan',
            'Ubah jadwal',
            'Batalkan pendaftaran',
        ]);
        expect(
            controls.filter(
                (control) => control.getAttribute('data-variant') === 'default',
            ),
        ).toHaveLength(1);
    });
});

// Harapan: project_doc/domains/04-booking/ui.md §2.4 (blok aksi: Buka pemeriksaan · Ubah jadwal · Tandai Tidak Hadir · Batalkan; pasien tersisa
// setelah sesi lewat hanya Tandai Tidak Hadir atau Ubah jadwal; `can_reschedule` dan `can_mark_no_show` dari server, tanpa hitungan status di klien)
// dan domains/05-queue/spec.md §Sisa pasien (D-536, D-539, D-561, D-696, D-697, D-699) (PK-38).
const REMAINING = {
    status: 'waiting',
    status_label: 'Menunggu',
    can_cancel: false,
    can_reschedule: true,
    can_mark_no_show: true,
    no_show_notice:
        'Sesi ini sudah lewat, jadi pasien tidak dapat dipulihkan ke antrean setelah ditandai tidak hadir.',
} as const;

describe('StaffAppointmentActions: pasien tersisa setelah sesi lewat (PK-38, D-696, D-697, D-699)', () => {
    it('PK-38, D-697: "Ubah jadwal" mengikuti can_reschedule dari server, termasuk bagi status Menunggu (tidak dihitung dari status di klien)', () => {
        renderActions(REMAINING);

        expect(
            screen.getByRole('link', { name: 'Ubah jadwal' }),
        ).not.toBeNull();
    });

    it('PK-38, D-697: status Terdaftar dengan can_reschedule false tidak menampilkan "Ubah jadwal" (server yang memutuskan)', () => {
        renderActions({ status: 'registered', can_reschedule: false });

        expect(screen.queryByRole('link', { name: 'Ubah jadwal' })).toBeNull();
    });

    it('PK-38, D-696: pasien tersisa tanpa "Batalkan pendaftaran"; "Tandai Tidak Hadir" outline bertuliskan merah, sesudah "Ubah jadwal"', () => {
        renderActions(REMAINING);

        expect(
            screen.queryByRole('button', { name: 'Batalkan pendaftaran' }),
        ).toBeNull();

        const noShow = screen.getByRole('button', {
            name: 'Tandai Tidak Hadir',
        });
        const reschedule = screen.getByRole('link', { name: 'Ubah jadwal' });

        expect(noShow.getAttribute('data-variant')).toBe('outline');
        expect(noShow.className).toContain('text-danger-foreground');
        expect(noShow.className).toContain('w-full');
        expect(noShow.className).toContain('md:w-auto');
        expect(
            reschedule.compareDocumentPosition(noShow) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
    });

    it('PK-38, D-699: klik membuka dialog dengan kalimat server; konfirmasi POST no-show; fokus awal "Kembali"', async () => {
        renderActions({ ...REMAINING, id: 41, patient_name: 'Siti Aminah' });

        fireEvent.click(
            screen.getByRole('button', { name: 'Tandai Tidak Hadir' }),
        );

        const dialog = await screen.findByRole('dialog', {
            name: 'Tandai Siti Aminah tidak hadir?',
        });

        expect(dialog.textContent).toContain(REMAINING.no_show_notice);
        expect(document.activeElement).toBe(
            within(dialog).getByRole('button', { name: 'Kembali' }),
        );

        fireEvent.click(
            within(dialog).getByRole('button', { name: 'Tandai Tidak Hadir' }),
        );

        expect(post.mock.calls[0][0]).toBe('/staff/appointments/41/no-show');
    });

    it('PK-38: tanpa can_mark_no_show (pasien bukan tersisa) tombol "Tandai Tidak Hadir" tidak ada dan blok aksi lama tidak berubah', () => {
        renderActions();

        expect(
            screen.queryByRole('button', { name: 'Tandai Tidak Hadir' }),
        ).toBeNull();
        expect(
            screen.getByRole('button', { name: 'Batalkan pendaftaran' }),
        ).not.toBeNull();
    });
});
