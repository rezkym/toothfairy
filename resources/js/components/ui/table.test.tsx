import { cleanup, render, screen, within } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

afterEach(() => {
    cleanup();
});

function renderTable(rowProps: { interactive?: boolean } = {}) {
    return render(
        <Table data-test="sample-table">
            <TableHeader>
                <TableRow variant="head">
                    <TableHead>Pasien</TableHead>
                    <TableHead>Status</TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                <TableRow data-test="sample-row" {...rowProps}>
                    <TableCell>Siti Aminah</TableCell>
                    <TableCell>Terdaftar</TableCell>
                </TableRow>
            </TableBody>
        </Table>,
    );
}

function allClassTokens(root: Element): string[] {
    return [root, ...Array.from(root.querySelectorAll('*'))].flatMap(
        (element) => Array.from(element.classList),
    );
}

describe('Table semantik (design/04 §7.1, design/07 §5 kriteria 1.3.1)', () => {
    it('D-255: memakai elemen table, thead, tbody, th, dan td asli', () => {
        const { container } = renderTable();

        expect(container.querySelector('table > thead > tr > th')).not.toBeNull();
        expect(container.querySelector('table > tbody > tr > td')).not.toBeNull();
        expect(screen.getByRole('table')).toBeTruthy();
    });

    it('design/07 §5: kepala kolom berperan columnheader dengan scope="col"', () => {
        renderTable();
        const headers = screen.getAllByRole('columnheader');

        expect(headers.map((header) => header.textContent)).toEqual([
            'Pasien',
            'Status',
        ]);
        for (const header of headers) {
            expect(header.getAttribute('scope')).toBe('col');
        }
    });

    it('baris dan sel mudah dibaca pembaca layar: dua baris, sel terisi', () => {
        renderTable();
        const rows = screen.getAllByRole('row');

        expect(rows).toHaveLength(2);
        expect(within(rows[1]).getAllByRole('cell')).toHaveLength(2);
    });

    it('data-slot dipasang per bagian mengikuti pola komponen kit', () => {
        const { container } = renderTable();

        for (const slot of [
            'table',
            'table-header',
            'table-body',
            'table-row',
            'table-head',
            'table-cell',
        ]) {
            expect(container.querySelector(`[data-slot="${slot}"]`)).not.toBeNull();
        }
    });

    it('atribut dan className pemanggil diteruskan ke elemennya', () => {
        const { container } = renderTable();

        expect(container.querySelector('[data-test="sample-table"]')?.tagName).toBe(
            'TABLE',
        );
        expect(container.querySelector('[data-test="sample-row"]')?.tagName).toBe(
            'TR',
        );
    });
});

describe('Table responsif satu varian (DESIGN aturan 10, design/03 §6)', () => {
    it('tabel ≥768px, blok di ponsel', () => {
        renderTable();
        const classes = screen.getByRole('table').classList;

        expect(classes.contains('block')).toBe(true);
        expect(classes.contains('md:table')).toBe(true);
        expect(classes.contains('w-full')).toBe(true);
        expect(classes.contains('text-sm')).toBe(true);
    });

    it('kepala hanya untuk pembaca layar di ponsel, tampil mulai 768px', () => {
        const { container } = renderTable();
        const classes = container.querySelector('thead')?.classList;

        expect(classes?.contains('sr-only')).toBe(true);
        expect(classes?.contains('md:not-sr-only')).toBe(true);
        expect(classes?.contains('md:table-header-group')).toBe(true);
    });

    it('isi tabel blok di ponsel dan row-group mulai 768px', () => {
        const { container } = renderTable();
        const classes = container.querySelector('tbody')?.classList;

        expect(classes?.contains('block')).toBe(true);
        expect(classes?.contains('md:table-row-group')).toBe(true);
    });

    it('baris ponsel = grid dua kolom (daftar dua baris), baris tabel mulai 768px', () => {
        const { container } = renderTable();
        const classes = container.querySelector('tbody tr')?.classList;

        expect(classes?.contains('grid')).toBe(true);
        expect(classes?.contains('grid-cols-[minmax(0,1fr)_auto]')).toBe(true);
        expect(classes?.contains('md:table-row')).toBe(true);
    });

    it('sel menjadi table-cell mulai 768px', () => {
        const { container } = renderTable();

        expect(
            container.querySelector('td')?.classList.contains('md:table-cell'),
        ).toBe(true);
    });

    it('pemanggil bisa mengganti kolom grid tanpa menyalin konstanta (satu nilai kolom saja)', () => {
        const { container } = render(
            <Table>
                <TableBody>
                    <TableRow className="grid-cols-[3rem_minmax(0,1fr)_auto]">
                        <TableCell>1</TableCell>
                    </TableRow>
                </TableBody>
            </Table>,
        );
        const tokens = Array.from(container.querySelector('tr')?.classList ?? []);

        expect(tokens.filter((token) => token.startsWith('grid-cols-'))).toEqual([
            'grid-cols-[3rem_minmax(0,1fr)_auto]',
        ]);
    });
});

describe('Table tanpa scroll horizontal halaman (D-255, design/07 §5 kriteria 1.4.10)', () => {
    it('tabel tidak dibungkus pembungkus overflow dan tidak ada kelas overflow-x', () => {
        const { container } = renderTable();

        expect(container.firstElementChild?.tagName).toBe('TABLE');
        expect(
            allClassTokens(container).filter((token) =>
                /^(md:|lg:)?overflow(-x)?-(auto|scroll)$/.test(token),
            ),
        ).toEqual([]);
    });
});

describe('Table ukuran sesuai design/04 §7.1 dan target sentuh', () => {
    it('kepala 14px/500 abu, tinggi 40px (h-10)', () => {
        renderTable();
        const classes = screen.getByRole('columnheader', { name: 'Pasien' })
            .classList;

        for (const token of ['h-10', 'font-medium', 'text-muted-foreground']) {
            expect(classes.contains(token)).toBe(true);
        }
    });

    it('baris desktop 48px (md:h-12), pemisah --rule, hover --accent, tanpa zebra', () => {
        const { container } = renderTable();
        const row = container.querySelector('tbody tr');
        const cell = container.querySelector('td');

        expect(cell?.classList.contains('md:h-12')).toBe(true);
        expect(row?.classList.contains('border-b')).toBe(true);
        expect(row?.classList.contains('border-rule')).toBe(true);
        expect(row?.classList.contains('hover:bg-accent')).toBe(true);
        expect(
            allClassTokens(container).filter((token) =>
                /(^|:)(odd|even):/.test(token),
            ),
        ).toEqual([]);
    });

    it('design/02 §7.2: baris ponsel min-h-16 (64px) ≥ target sentuh 44px', () => {
        const { container } = renderTable({ interactive: true });

        expect(
            container.querySelector('tbody tr')?.classList.contains('min-h-16'),
        ).toBe(true);
    });

    it('baris interactive menandai bisa diklik (cursor-pointer); baris biasa tidak', () => {
        const { container } = render(
            <Table>
                <TableBody>
                    <TableRow interactive data-test="open">
                        <TableCell>a</TableCell>
                    </TableRow>
                    <TableRow data-test="plain">
                        <TableCell>b</TableCell>
                    </TableRow>
                </TableBody>
            </Table>,
        );

        expect(
            container
                .querySelector('[data-test="open"]')
                ?.classList.contains('cursor-pointer'),
        ).toBe(true);
        expect(
            container
                .querySelector('[data-test="plain"]')
                ?.classList.contains('cursor-pointer'),
        ).toBe(false);
    });
});

describe('Table fokus keyboard dan token (design/07 §5, 06-code-style C6)', () => {
    it('tidak ada kelas yang menghilangkan outline fokus', () => {
        const { container } = renderTable({ interactive: true });

        expect(
            allClassTokens(container).filter((token) =>
                /(^|:)outline-(none|hidden)$/.test(token),
            ),
        ).toEqual([]);
    });

    it('hanya kelas token: tanpa warna mentah, hex, atau ukuran piksel arbitrer', () => {
        const { container } = renderTable({ interactive: true });
        const rawColor =
            /(^|:)(text|bg|border|ring|outline|fill|stroke|decoration)-(white|black|(slate|gray|zinc|neutral|stone|red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose)-\d+)/;

        expect(
            allClassTokens(container).filter(
                (token) =>
                    rawColor.test(token) ||
                    /#[0-9a-fA-F]{3,8}/.test(token) ||
                    /\[\d+px\]/.test(token),
            ),
        ).toEqual([]);
    });
});
