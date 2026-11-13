import { cleanup, render, screen, within } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import {
    ConsentTextTable,
    newVersionTarget,
} from '@/components/admin/consent-text-table';
import type { ConsentTextRow } from '@/components/admin/consent-text-table';

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ props: { clinicTimezone: 'Asia/Jakarta' } }),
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

// Harapan: design/06 §5 baris `admin/consent-texts` (daftar versi: versi, tanggal, badge "Aktif"/neutral), kontrak D-216
// (a) (props `consentTexts` urut versi terbesar dulu; `GET /admin/consent-texts/{id}`), keputusan D-217 (a) (kolom Versi,
// Judul, Dibuat, Diterbitkan, Status, sr-only "Aksi"; "Nonaktif" neutral; "—" bila belum pernah diterbitkan; "Buka"
// ber-aria-label "Buka versi {n}"; kosong "Belum ada versi teks persetujuan."; "Buat versi baru" menuju versi aktif atau
// versi pertama), design/04 §5 (badge, label teks), §7.1 (kosong "—" abu) dan design/07 §3 (tanggal zona klinik).
afterEach(cleanup);

function byTest(id: string): HTMLElement {
    const element = document.querySelector<HTMLElement>(`[data-test="${id}"]`);

    if (element === null) {
        throw new Error(`data-test ${id} tidak ditemukan`);
    }

    return element;
}

function row(overrides: Partial<ConsentTextRow> = {}): ConsentTextRow {
    return {
        id: 5,
        consent_type: 'privacy_notice',
        version: 3,
        title: 'Pemberitahuan Privasi Versi Tiga',
        is_active: false,
        published_at: null,
        created_at: '2026-11-10T03:00:00.000000Z',
        ...overrides,
    };
}

describe('ConsentTextTable (D-217 a)', () => {
    it('kepala kolom Versi, Judul, Dibuat, Diterbitkan, Status, dan "Aksi" hanya untuk pembaca layar', () => {
        render(<ConsentTextTable texts={[row()]} />);
        const head = within(screen.getByRole('table')).getAllByRole(
            'columnheader',
        );

        expect(head.map((cell) => cell.textContent)).toEqual([
            'Versi',
            'Judul',
            'Dibuat',
            'Diterbitkan',
            'Status',
            'Aksi',
        ]);
        expect(head[5].querySelector('.sr-only')?.textContent).toBe('Aksi');
    });

    it('baris versi aktif: badge "Aktif" success, tanggal diterbitkan zona klinik, tautan Buka ke detail', () => {
        render(
            <ConsentTextTable
                texts={[
                    row({
                        id: 9,
                        version: 4,
                        is_active: true,
                        published_at: '2026-11-07T09:00:00.000000Z',
                    }),
                ]}
            />,
        );
        const tableRow = byTest('consent-text-9');

        expect(tableRow.textContent).toContain('Versi 4');
        expect(tableRow.textContent).toContain('10 Nov 2026, 10.00');
        expect(tableRow.textContent).toContain('7 Nov 2026, 16.00');
        const badge = within(tableRow).getByText('Aktif');
        expect(badge.getAttribute('data-slot')).toBe('badge');
        expect(badge.className).toContain('bg-success-soft');
        const open = within(tableRow).getByRole('link', {
            name: 'Buka versi 4',
        });
        expect(open.getAttribute('href')).toBe('/admin/consent-texts/9');
        expect(open.getAttribute('data-test')).toBe('open-consent-text-9');
    });

    it('versi tidak aktif: badge "Nonaktif" neutral; belum pernah diterbitkan = "—" abu, bukan kosong', () => {
        render(<ConsentTextTable texts={[row()]} />);
        const tableRow = byTest('consent-text-5');
        const badge = within(tableRow).getByText('Nonaktif');

        expect(badge.className).toContain('bg-muted');
        expect(within(tableRow).queryByText('Aktif')).toBeNull();
        const dash = within(tableRow).getByText('—');
        expect(dash.className).toContain('text-muted-foreground');
    });

    it('urutan baris mengikuti urutan props (versi terbesar dulu)', () => {
        render(
            <ConsentTextTable
                texts={[
                    row({ id: 3, version: 3 }),
                    row({ id: 2, version: 2 }),
                    row({ id: 1, version: 1, is_active: true }),
                ]}
            />,
        );

        expect(
            [...document.querySelectorAll('tbody tr')].map((element) =>
                element.getAttribute('data-test'),
            ),
        ).toEqual(['consent-text-3', 'consent-text-2', 'consent-text-1']);
    });

    it('daftar kosong: kalimat state kosong, tanpa tabel', () => {
        render(<ConsentTextTable texts={[]} />);

        expect(
            screen.getByText('Belum ada versi teks persetujuan.'),
        ).not.toBeNull();
        expect(screen.queryByRole('table')).toBeNull();
    });
});

describe('newVersionTarget (D-216 (a), D-217 a)', () => {
    it('memilih versi aktif; bila tidak ada, versi pertama daftar; daftar kosong = null', () => {
        const rows = [
            row({ id: 3, version: 3 }),
            row({ id: 2, version: 2, is_active: true }),
            row({ id: 1, version: 1 }),
        ];

        expect(newVersionTarget(rows)?.id).toBe(2);
        expect(
            newVersionTarget(rows.map((r) => ({ ...r, is_active: false })))?.id,
        ).toBe(3);
        expect(newVersionTarget([])).toBeNull();
    });
});
