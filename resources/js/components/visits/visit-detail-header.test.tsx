import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { staffVisit } from '@/components/visits/staff-visit-fixture';
import { VisitDetailHeader } from '@/components/visits/visit-detail-header';

// Harapan dari design/06 §4 baris `staff/visits/show` (header objek kunjungan: pasien, dokter, tanggal), design/03 §5
// (kotak ikon netral, h1, badge netral No. RM, baris meta), design/07 §3 (tanggal lengkap zona cabang) dan D-168 butir
// (h) (pola D-142: <1024px nama pasien sebagai paragraf karena top bar berjudul "Kunjungan") serta tombol sekunder "Cetak PDF" di kanan header (design/06 §4, ODONTO-09, D-193).
afterEach(() => cleanup());

describe('VisitDetailHeader (design/06 §4, design/03 §5, D-168)', () => {
    it('h1 nama pasien hanya ≥1024px; <1024px nama pasien tampil sebagai paragraf', () => {
        render(<VisitDetailHeader visit={staffVisit()} />);

        const heading = screen.getByRole('heading', { level: 1 });

        expect(heading.textContent).toBe('Siti Aminah');
        expect(heading.className).toContain('hidden');
        expect(heading.className).toContain('lg:block');

        const name = document.querySelector('[data-test="visit-patient-name"]');

        expect(name?.tagName).toBe('P');
        expect(name?.textContent).toBe('Siti Aminah');
        expect(name?.className).toContain('lg:hidden');
    });

    it('badge netral No. RM dan meta "tanggal lengkap zona cabang · dokter · cabang"', () => {
        render(<VisitDetailHeader visit={staffVisit()} />);

        const badge = document.querySelector('[data-test="visit-rm-badge"]');

        expect(badge?.textContent).toBe('RM-2036-00001');
        expect(badge?.className).toContain('bg-muted');
        expect(
            document.querySelector('[data-test="visit-meta"]')?.textContent,
        ).toBe('Senin, 10 November 2036 · drg. Rina · Cabang Utama');
    });

    it('tanggal mengikuti zona cabang, bukan UTC', () => {
        render(
            <VisitDetailHeader
                visit={staffVisit({
                    started_at: '2036-11-10T18:30:00.000000Z',
                    branch_timezone: 'Asia/Jayapura',
                })}
            />,
        );

        expect(
            document.querySelector('[data-test="visit-meta"]')?.textContent,
        ).toContain('Selasa, 11 November 2036');
    });

    it('tombol sekunder "Cetak PDF" (ODONTO-09, D-193 f): tautan outline ke PDF ringkasan di tab baru, ikon dekoratif, bukan tombol utama', () => {
        render(<VisitDetailHeader visit={staffVisit()} />);

        const link = screen.getByRole('link', { name: 'Cetak PDF' });

        expect(link.getAttribute('href')).toBe('/staff/visits/12/summary.pdf');
        expect(link.getAttribute('target')).toBe('_blank');
        expect(link.getAttribute('rel')).toBe('noopener');
        expect(link.getAttribute('data-test')).toBe('visit-print-button');
        expect(link.className).toContain('border-input');
        expect(link.className).not.toContain('bg-primary');
        expect(link.querySelector('svg')?.getAttribute('aria-hidden')).toBe(
            'true',
        );
        expect(screen.getAllByRole('link')).toHaveLength(1);
        expect(screen.queryByRole('button')).toBeNull();
    });
});
