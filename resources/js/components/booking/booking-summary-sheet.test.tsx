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
import type { BookingSummary } from '@/components/booking/booking-summary-sheet';

// Harapan dari design/05 §5 (isi sheet varian pasien), §9 (fokus ke judul saat terbuka), design/04 §8.2 (sheet),
// design/04 §5.1 (badge `pending_approval` = warning, label dari server), design/07 §1/§3 (teks, format jam),
// kontrak flash D-117 (03-system-design §2.2) dan D-119 (footer satu tombol, tutup = onOpenChange(false)).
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

describe('BookingSummarySheet (design/05 §5, varian pasien)', () => {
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
        expect(badge.getAttribute('class')).toContain('bg-warning-soft');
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

    it('saat terbuka fokus pindah ke judul sheet (design/05 §9), bukan ke tombol', () => {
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
