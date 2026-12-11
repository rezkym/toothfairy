import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { BookingSummarySheet } from '@/components/booking/booking-summary-sheet';
import type {
    BookingSummary,
    WalkInBookingSummary,
    WalkInQueueEntry,
} from '@/components/booking/booking-summary-sheet';

// Harapan dari domains/04-booking/ui.md §3.4 (isi sheet varian pasien), §2.1 (fokus saat sheet ditutup), design/04-components/05-overlays-feedback.md §2 (sheet),
// design/04-components/02-cards-alerts-badges.md §8.1 (badge `pending_approval` = warning, label dari server), design/05-ux-writing.md §2 dan §15.1 (teks, format jam),
// kontrak flash D-117 (domains/04-booking/backend.md §5) dan D-119 (footer satu tombol, tutup = onOpenChange(false)).
const BOOKING: BookingSummary = {
    id: 41,
    reference_number: 'BK-2026-000041',
    patient_id: 7,
    patient_name: 'Siti Aminah',
    doctor_name: 'drg. Rina Wijaya',
    branch_name: 'Cabang Utama',
    branch_timezone: 'Asia/Jakarta',
    starts_at: '2026-11-10T01:00:00.000000Z',
    ends_at: '2026-11-10T05:00:00.000000Z',
    created_at: '2026-11-10T07:32:00.000000Z',
    status: 'pending_approval',
    status_label: 'Menunggu Persetujuan',
};

beforeEach(() => {
    vi.stubGlobal('matchMedia', () => ({
        matches: false,
        addEventListener: () => {},
        removeEventListener: () => {},
    }));
});

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
});

function renderSheet(onOpenChange: (open: boolean) => void = () => {}) {
    return render(
        <BookingSummarySheet
            open
            onOpenChange={onOpenChange}
            appointment={BOOKING}
        />,
    );
}

describe('BookingSummarySheet (domains/04-booking/ui.md §3.4, varian pasien)', () => {
    it('dialog bernama "Pendaftaran terkirim" dengan subjudul menunggu persetujuan + jam kirim di zona cabang', () => {
        renderSheet();

        const dialog = screen.getByRole('dialog', {
            name: 'Pendaftaran terkirim',
        });

        expect(dialog).not.toBeNull();
        expect(
            screen.getByRole('heading', { name: 'Pendaftaran terkirim' }),
        ).not.toBeNull();
        expect(dialog.textContent).toContain(
            'Menunggu persetujuan petugas · dikirim 14.32',
        );
    });

    it('ikon jam di judul bernada warning dan tidak dibaca pembaca layar', () => {
        renderSheet();

        const icon = screen
            .getByRole('heading', { name: 'Pendaftaran terkirim' })
            .parentElement?.querySelector('svg');

        expect(icon?.getAttribute('aria-hidden')).toBe('true');
        expect(icon?.getAttribute('class')).toContain('text-warning-solid');
    });

    it('kartu tanggal berisi bulan singkat + tanggal pada kotak --primary dan tanggal lengkap + jam + zona', () => {
        renderSheet();

        const card = document.querySelector(
            '[data-test="booking-summary-date-card"]',
        ) as HTMLElement;

        expect(card.getAttribute('class')).toContain('bg-primary');
        expect(card.textContent).toBe('Nov10');
        expect(
            document.querySelector('[data-test="booking-summary-session"]')
                ?.textContent,
        ).toBe('Selasa, 10 November 2026 · 08.00–12.00 WIB');
    });

    it('sumur key-value: Pasien, Dokter, Cabang, No. referensi — urut dan persis', () => {
        renderSheet();

        const labels = [...document.querySelectorAll('dt')].map(
            (term) => term.textContent,
        );
        const values = [...document.querySelectorAll('dd')].map(
            (term) => term.textContent,
        );

        expect(labels).toEqual(['Pasien', 'Dokter', 'Cabang', 'No. referensi']);
        expect(values).toEqual([
            'Siti Aminah',
            'drg. Rina Wijaya',
            'Cabang Utama',
            'BK-2026-000041',
        ]);
    });

    it('badge memakai label server bertone warning dan kalimat nomor antrean diberikan setelah disetujui', () => {
        renderSheet();

        const badge = screen.getByText('Menunggu Persetujuan');

        expect(badge.getAttribute('data-slot')).toBe('badge');
        expect(badge.getAttribute('data-tone')).toBe('warning');
        expect(
            screen.getByText(
                'Nomor antrean diberikan setelah disetujui. Kami kabari lewat notifikasi di aplikasi.',
            ),
        ).not.toBeNull();
    });

    it('tanpa nomor antrean, tanpa daftar antrean sesi, tanpa data pasien lain, tanpa nomor RM', () => {
        renderSheet();

        const text = screen.getByRole('dialog').textContent ?? '';

        expect(text).not.toMatch(/Nomor antrean\s*\d/);
        expect(text).not.toContain('Antrean sesi ini');
        expect(text).not.toContain('No. RM');
    });

    it('footer hanya satu tombol "Daftar lagi" (outline) + tombol × "Tutup"; tanpa "Lihat pendaftaran" (D-119 butir 1)', () => {
        renderSheet();

        const names = screen
            .getAllByRole('button')
            .map((button) => button.textContent);

        expect(names.sort()).toEqual(['Daftar lagi', 'Tutup']);
        expect(screen.queryByText('Lihat pendaftaran')).toBeNull();
        expect(
            screen
                .getByRole('button', { name: 'Daftar lagi' })
                .getAttribute('class'),
        ).toContain('border');
    });

    it('"Daftar lagi", × Tutup dan Esc semuanya memanggil onOpenChange(false) (D-119 butir 2)', () => {
        const onOpenChange = vi.fn();
        renderSheet(onOpenChange);

        fireEvent.click(screen.getByRole('button', { name: 'Daftar lagi' }));
        fireEvent.click(screen.getByRole('button', { name: 'Tutup' }));
        fireEvent.keyDown(screen.getByRole('dialog'), { key: 'Escape' });

        expect(onOpenChange).toHaveBeenCalledTimes(3);
        expect(onOpenChange.mock.calls.map(([open]) => open)).toEqual([
            false,
            false,
            false,
        ]);
    });

    it('saat terbuka fokus pindah ke judul sheet (domains/04-booking/ui.md §3.4), bukan ke tombol', () => {
        renderSheet();

        const title = screen.getByRole('heading', {
            name: 'Pendaftaran terkirim',
        });

        expect(document.activeElement).toBe(title);
        expect(title.getAttribute('tabindex')).toBe('-1');
    });

    it('tidak ada toast: sheet tidak memuat elemen sonner', () => {
        renderSheet();

        expect(document.querySelector('[data-sonner-toast]')).toBeNull();
    });
});

// Varian petugas (domains/04-booking/ui.md §3.4 kolom Petugas, domains/04-booking/backend.md §5 kontrak `walkInBooking` D-128, 04-security-privacy.md §Sandi awal bersama
// butir 5, D-129 butir 1B/2g): "Pasien terdaftar", No. RM, badge Terdaftar + nomor antrean, "Antrean sesi ini" dengan
// baris baru disorot + badge brand "Baru", pesan akun sementara, footer "Daftarkan pasien lain" + "Selesai".
const WALK_IN: WalkInBookingSummary = {
    ...BOOKING,
    id: 52,
    reference_number: 'BK-2026-000052',
    status: 'registered',
    status_label: 'Terdaftar',
    medical_record_number: 'RM-2026-00012',
    queue_number: 7,
    created_by_name: 'Rina',
};

const QUEUE: WalkInQueueEntry[] = [
    {
        id: 50,
        queue_number: 6,
        patient_name: 'Budi Santoso',
        status: 'cancelled',
        status_label: 'Dibatalkan',
        is_new: false,
    },
    {
        id: 52,
        queue_number: 7,
        patient_name: 'Siti Aminah',
        status: 'registered',
        status_label: 'Terdaftar',
        is_new: true,
    },
];

function renderStaffSheet(
    overrides: {
        temporaryAccountMessage?: string | null;
        onOpenChange?: (open: boolean) => void;
        onRegisterAnother?: () => void;
    } = {},
) {
    return render(
        <BookingSummarySheet
            variant="staff"
            open
            onOpenChange={overrides.onOpenChange ?? (() => {})}
            onRegisterAnother={overrides.onRegisterAnother ?? (() => {})}
            appointment={WALK_IN}
            queue={QUEUE}
            temporaryAccountMessage={overrides.temporaryAccountMessage ?? null}
        />,
    );
}

describe('BookingSummarySheet (domains/04-booking/ui.md §3.4, varian petugas, D-129)', () => {
    it('dialog "Pasien terdaftar", ikon circle-check success, subjudul pembuat + jam di zona cabang; fokus ke judul', () => {
        renderStaffSheet();

        const dialog = screen.getByRole('dialog', { name: 'Pasien terdaftar' });
        const title = screen.getByRole('heading', { name: 'Pasien terdaftar' });
        const icon = title.parentElement?.querySelector('svg');

        expect(dialog.textContent).toContain('Didaftarkan oleh Rina · 14.32');
        expect(icon?.getAttribute('class')).toContain('text-success-solid');
        expect(icon?.getAttribute('aria-hidden')).toBe('true');
        expect(document.activeElement).toBe(title);
        expect(dialog.textContent).not.toContain('Pendaftaran terkirim');
    });

    it('sumur key-value: Pasien, No. RM, Dokter, Cabang, No. referensi', () => {
        renderStaffSheet();

        const sheet = screen.getByRole('dialog');
        const labels = [...sheet.querySelectorAll('dl dt')].map(
            (term) => term.textContent,
        );
        const values = [...sheet.querySelectorAll('dl dd')].map(
            (term) => term.textContent,
        );

        expect(labels).toEqual([
            'Pasien',
            'No. RM',
            'Dokter',
            'Cabang',
            'No. referensi',
        ]);
        expect(values).toEqual([
            'Siti Aminah',
            'RM-2026-00012',
            'drg. Rina Wijaya',
            'Cabang Utama',
            'BK-2026-000052',
        ]);
    });

    it('badge Terdaftar (info, design/04-components/02-cards-alerts-badges.md §8.1) + "Nomor antrean 7" 24px/700, tanpa kalimat menunggu persetujuan', () => {
        renderStaffSheet();

        const number = document.querySelector(
            '[data-test="booking-summary-queue-number"]',
        ) as HTMLElement;
        // Badge status pendaftaran ini (blok status), bukan badge di daftar antrean.
        const badge = number
            .closest('div')
            ?.querySelector('[data-slot="badge"]') as HTMLElement;

        expect(badge.textContent).toBe('Terdaftar');

        // design/04-components/02-cards-alerts-badges.md §8.1: `registered` → tone info.
        expect(badge.getAttribute('data-tone')).toBe('info');
        expect(number.textContent).toBe('7');
        expect(number.getAttribute('class')).toContain('text-2xl');
        expect(number.getAttribute('class')).toContain('font-bold');
        expect(number.getAttribute('class')).toContain('tabular-nums');
        expect(number.parentElement?.textContent).toBe('Nomor antrean 7');
        expect(screen.getByRole('dialog').textContent).not.toContain(
            'Nomor antrean diberikan setelah disetujui',
        );
    });

    it('"Antrean sesi ini": baris nomor + nama + status; hanya baris baru disorot --primary-soft + badge "Baru" isian pink muda teks gelap [keputusan USER 11 Nov 2026, D-144]', () => {
        renderStaffSheet();

        const list = screen.getByRole('list', { name: 'Antrean sesi ini' });
        const items = [...list.querySelectorAll('li')];

        expect(items.map((item) => item.textContent)).toEqual([
            '6Budi SantosoDibatalkan',
            '7Siti AminahBaruTerdaftar',
        ]);
        expect(items[0].className).not.toContain('bg-primary-soft');
        expect(items[1].className).toContain('bg-primary-soft');
        const badge = items[1]
            .querySelector('[data-test="booking-summary-queue-new"]')
            ?.getAttribute('class');

        // Lama: badge ber-tone brand (bg-primary-soft) = sama dengan latar baris sehingga tidak terlihat.
        // Baru: isian --brand-pink-soft + teks --foreground (DESIGN.md aturan emas 3).
        expect(badge).toContain('bg-brand-pink-soft');
        expect(badge).toContain('text-foreground');
        expect(badge).not.toContain('bg-primary-soft');
        expect(
            items[0].querySelector('[data-test="booking-summary-queue-new"]'),
        ).toBeNull();
    });

    it('pesan akun sementara dari server tampil sebagai alert warning; tanpa pesan tidak ada alert', () => {
        const message =
            'Minta pasien login dan mengganti password sekarang di klinik.';
        const { unmount } = renderStaffSheet({
            temporaryAccountMessage: message,
        });

        const alert = document.querySelector(
            '[data-test="booking-summary-temporary-account"]',
        ) as HTMLElement;

        expect(alert.textContent).toBe(message);
        expect(alert.getAttribute('data-variant')).toBe('warning');
        unmount();

        renderStaffSheet();
        expect(
            document.querySelector(
                '[data-test="booking-summary-temporary-account"]',
            ),
        ).toBeNull();
    });

    it('footer "Daftarkan pasien lain" (outline, memanggil onRegisterAnother) + "Selesai" (tautan ke staff.dashboard)', () => {
        const onRegisterAnother = vi.fn();
        renderStaffSheet({ onRegisterAnother });

        const again = screen.getByRole('button', {
            name: 'Daftarkan pasien lain',
        });
        const done = screen.getByRole('link', { name: 'Selesai' });

        expect(again.getAttribute('class')).toContain('border');
        expect(done.getAttribute('href')).toBe('/staff/dashboard');
        expect(
            screen.queryByRole('button', { name: 'Daftar lagi' }),
        ).toBeNull();

        fireEvent.click(again);
        expect(onRegisterAnother).toHaveBeenCalledTimes(1);
    });

    it('× Tutup dan Esc memanggil onOpenChange(false)', () => {
        const onOpenChange = vi.fn();
        renderStaffSheet({ onOpenChange });

        fireEvent.click(screen.getByRole('button', { name: 'Tutup' }));
        fireEvent.keyDown(screen.getByRole('dialog'), { key: 'Escape' });

        expect(onOpenChange.mock.calls.map(([open]) => open)).toEqual([
            false,
            false,
        ]);
    });
});

// Mode ubah jadwal (domains/04-booking/ui.md §3.4 "mode ubah jadwal", domains/04-booking/backend.md §5 D-131, D-143 butir 7): judul per
// mode; pasien footer "Lihat pendaftaran" (utama) ke pendaftaran LAMA menggantikan "Daftar lagi"; petugas subjudul
// "Dipindahkan oleh …", footer tetap.
describe('BookingSummarySheet mode ubah jadwal (domains/04-booking/ui.md §3.4, D-143)', () => {
    it('pasien: judul "Permintaan ubah jadwal terkirim", subjudul tetap, footer tautan utama "Lihat pendaftaran" ke pendaftaran lama', () => {
        render(
            <BookingSummarySheet
                open
                onOpenChange={() => {}}
                appointment={BOOKING}
                rescheduleAppointmentId={30}
            />,
        );

        const dialog = screen.getByRole('dialog', {
            name: 'Permintaan ubah jadwal terkirim',
        });
        const title = screen.getByRole('heading', {
            name: 'Permintaan ubah jadwal terkirim',
        });
        const link = screen.getByRole('link', { name: 'Lihat pendaftaran' });

        expect(document.activeElement).toBe(title);
        expect(dialog.textContent).toContain(
            'Menunggu persetujuan petugas · dikirim 14.32',
        );
        expect(dialog.textContent).not.toContain('Pendaftaran terkirim');
        expect(link.getAttribute('href')).toBe('/appointments/30');
        expect(link.getAttribute('data-test')).toBe(
            'booking-summary-view-appointment',
        );
        expect(link.getAttribute('data-variant')).toBe('default');
        expect(
            screen.queryByRole('button', { name: 'Daftar lagi' }),
        ).toBeNull();
    });

    it('petugas: judul "Jadwal dipindahkan", subjudul "Dipindahkan oleh …", footer tetap "Daftarkan pasien lain" + "Selesai"', () => {
        render(
            <BookingSummarySheet
                variant="staff"
                open
                onOpenChange={() => {}}
                onRegisterAnother={() => {}}
                appointment={WALK_IN}
                queue={QUEUE}
                temporaryAccountMessage={null}
                rescheduleAppointmentId={30}
            />,
        );

        const dialog = screen.getByRole('dialog', {
            name: 'Jadwal dipindahkan',
        });

        expect(dialog.textContent).toContain('Dipindahkan oleh Rina · 14.32');
        expect(dialog.textContent).not.toContain('Didaftarkan oleh');
        expect(dialog.textContent).not.toContain('Pasien terdaftar');
        expect(
            screen.getByRole('button', { name: 'Daftarkan pasien lain' }),
        ).not.toBeNull();
        expect(screen.getByRole('link', { name: 'Selesai' })).not.toBeNull();
    });
});
