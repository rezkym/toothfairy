import { cleanup, render, screen, within } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { NeedsAttentionCard } from '@/components/dashboard/needs-attention-card';
import {
    needsAttention,
    needsAttentionRow,
} from '@/components/dashboard/needs-attention-fixtures';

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

afterEach(cleanup);

// Harapan: project_doc/domains/04-booking/ui.md §2.7 (kartu "Perlu ditangani": Alert warning, subjudul, baris tanpa nama pasien,
// tombol outline "Lihat sesi" penuh lebar di ponsel, kalimat sisa) dan project_doc/domains/04-booking/spec.md §4.13 butir 6 (PK-26, D-529).
const card = () =>
    document.querySelector('[data-test="dashboard-needs-attention"]');

describe('NeedsAttentionCard (PK-26, D-529)', () => {
    it('PK-26, D-529: tanpa baris tidak merender apa pun (tanpa placeholder)', () => {
        const { container } = render(
            <NeedsAttentionCard needsAttention={needsAttention(0)} />,
        );

        expect(container.firstChild).toBeNull();
    });

    it('PK-26, D-529: Alert warning berjudul "Perlu ditangani" dengan subjudul dan daftar ul/li', () => {
        render(<NeedsAttentionCard needsAttention={needsAttention(2)} />);

        const alert = card();

        expect(alert?.getAttribute('data-slot')).toBe('alert');
        expect(alert?.getAttribute('data-variant')).toBe('warning');
        expect(alert?.getAttribute('role')).toBe('status');
        expect(
            within(alert as HTMLElement).getByText('Perlu ditangani'),
        ).toBeTruthy();
        expect(
            within(alert as HTMLElement).getByText(
                'Sesi berpasien terdampak perubahan jadwal',
            ),
        ).toBeTruthy();
        expect(alert?.querySelectorAll('ul > li')).toHaveLength(2);
    });

    it('PK-26, D-529: isi baris satu kalimat persis tanpa nama pasien', () => {
        render(<NeedsAttentionCard needsAttention={needsAttention(1)} />);

        expect(
            screen.getByText(
                'Rabu, 12 November 2036 · 09.00–10.00 WIB · drg. Sari · Padang · 2 pendaftaran · Jadwal rutin diubah',
            ),
        ).toBeTruthy();
    });

    it('PK-26, D-529: tombol outline "Lihat sesi" per baris menuju Sesi dengan saringan tanggal, dokter, dan cabang baris itu', () => {
        render(
            <NeedsAttentionCard
                needsAttention={{
                    sessions: {
                        rows: [
                            needsAttentionRow(1),
                            needsAttentionRow(2, {
                                date: '2036-11-13',
                                doctor_id: 9,
                                branch_id: 4,
                            }),
                        ],
                        total: 2,
                    },
                }}
            />,
        );

        const links = screen.getAllByRole('link', { name: 'Lihat sesi' });
        const first = new URL(
            links[0].getAttribute('href') as string,
            'http://x',
        );
        const second = new URL(
            links[1].getAttribute('href') as string,
            'http://x',
        );

        expect(first.pathname).toBe('/staff/sessions');
        expect(Object.fromEntries(first.searchParams)).toEqual({
            date: '2036-11-12',
            doctor_id: '7',
            branch_id: '3',
        });
        expect(Object.fromEntries(second.searchParams)).toEqual({
            date: '2036-11-13',
            doctor_id: '9',
            branch_id: '4',
        });
        expect(links[0].getAttribute('data-variant')).toBe('outline');
        expect(links[0].className).toContain('w-full');
        expect(links[0].className).toContain('md:w-auto');
    });

    it('PK-26, D-529: sisa baris ditulis satu kalimat bila total melebihi baris yang tampil', () => {
        render(<NeedsAttentionCard needsAttention={needsAttention(5, 8)} />);

        expect(
            screen.getByText(
                '3 lainnya tampil setelah baris di atas ditangani.',
            ),
        ).toBeTruthy();
    });

    it('PK-26, D-529: tanpa sisa tidak ada kalimat sisa', () => {
        render(<NeedsAttentionCard needsAttention={needsAttention(5, 5)} />);

        expect(card()?.textContent).not.toContain('lainnya tampil');
    });

    it('PK-26: Alert tidak memuat gaya mentah (token saja) dan tidak memuat tautan selain "Lihat sesi"', () => {
        render(<NeedsAttentionCard needsAttention={needsAttention(3)} />);

        expect(card()?.querySelectorAll('a')).toHaveLength(3);
        expect(card()?.innerHTML).not.toMatch(/#[0-9a-fA-F]{3,8}\b|style=/);
    });
});
