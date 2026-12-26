import { cleanup, render, screen, within } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { patientFollowUp } from '@/test-support/follow-ups/follow-up-fixture';
import { NextFollowUpCard } from '@/components/follow-ups/next-follow-up-card';

vi.mock('@inertiajs/react', () => ({
    Link: ({
        href,
        children,
        ...props
    }: {
        href: string | { url: string };
        children: ReactNode;
    }) => (
        <a href={typeof href === 'string' ? href : href.url} {...props}>
            {children}
        </a>
    ),
}));

// Harapan: domains/06-clinical-records/ui.md §2.7 (`patient/dashboard`) kartu "Kontrol berikutnya", design/03-layout-navigation.md §3 (Kontrol dicapai dari kartu
// pengingat Beranda), kontrak D-189 (`nextFollowUp` atau null), keputusan D-190 (a)(c): kartu selalu tampil, h2 "Kontrol
// berikutnya", satu baris (nama pasien, tanggal lengkap, dokter · cabang, saran, badge), tautan "Lihat jadwal kontrol" ke
// `/follow-ups`; null → "Belum ada jadwal kontrol berikutnya."; tanpa tombol utama kedua.
afterEach(() => cleanup());

function card(): HTMLElement {
    return document.querySelector<HTMLElement>('[data-test="next-follow-up"]')!;
}

describe('NextFollowUpCard (domains/06-clinical-records/ui.md §2.7, D-189, D-190)', () => {
    it('ada kontrol: judul, satu baris lengkap, badge, tautan ke halaman Kontrol', () => {
        render(<NextFollowUpCard followUp={patientFollowUp()} />);

        const scope = within(card());
        expect(
            scope.getByRole('heading', {
                level: 2,
                name: 'Kontrol berikutnya',
            }),
        ).not.toBeNull();
        expect(scope.getByText('Siti Aminah')).not.toBeNull();
        expect(
            scope.getByText('Kontrol Selasa, 18 November 2036'),
        ).not.toBeNull();
        expect(scope.getByText('drg. Rina · Cabang Utama')).not.toBeNull();
        expect(
            scope.getByText('Kontrol tambalan gigi geraham kiri.'),
        ).not.toBeNull();
        expect(scope.getByText('Terjadwal')).not.toBeNull();

        const link = scope.getByRole('link', { name: 'Lihat jadwal kontrol' });
        expect(link.getAttribute('href')).toBe('/follow-ups');
        // Satu tombol utama per layar: kartu hanya punya tautan ghost (bukan bg-primary).
        expect(link.getAttribute('data-variant')).toBe('ghost');
        expect(card().querySelectorAll('a')).toHaveLength(1);
    });

    it('null: kartu tetap tampil dengan kalimat kosong dan tautan yang sama', () => {
        render(<NextFollowUpCard followUp={null} />);

        expect(
            screen.getByText('Belum ada jadwal kontrol berikutnya.'),
        ).not.toBeNull();
        expect(
            screen
                .getByRole('link', { name: 'Lihat jadwal kontrol' })
                .getAttribute('href'),
        ).toBe('/follow-ups');
        expect(card().querySelector('li')).toBeNull();
    });
});
