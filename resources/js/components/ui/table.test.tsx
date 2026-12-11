import { cleanup, render, screen, within } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import {
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { TableLayoutProvider } from '@/components/ui/table-layout';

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

describe('Table semantik (design/04-components/03-tables-lists.md §Tabel dan bingkai gulir, design/06-accessibility.md §Tabel, kontrol, dan pemilih tanggal kriteria 1.3.1)', () => {
    it('D-255: memakai elemen table, thead, tbody, th, dan td asli', () => {
        const { container } = renderTable();

        expect(container.querySelector('table > thead > tr > th')).not.toBeNull();
        expect(container.querySelector('table > tbody > tr > td')).not.toBeNull();
        expect(screen.getByRole('table')).toBeTruthy();
    });

    it('design/04-components/03-tables-lists.md §Tabel dan bingkai gulir: kepala kolom berperan columnheader dengan scope="col"', () => {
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
            'table-frame',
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

describe('Table responsif satu varian (DESIGN aturan 10, design/03-layout-navigation.md §6)', () => {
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

// Harapan: D-273 (bingkai bersudut membulat, judul berlatar halus, garis antar baris, tanpa garis tegak; satu sumber gaya)
// dan keputusan orchestrator K1 (token garis `--table-border`; bingkai menjadi kontainer gulir supaya tabel laporan
// D-210 a tetap bergulir di bingkainya). Menggantikan D-255 "tanpa pembungkus overflow".
describe('Table bergaris dan berbingkai (D-273, design/04-components/03-tables-lists.md §Tabel dan bingkai gulir)', () => {
    it('tabel dibungkus bingkai bersudut membulat berborder token garis tabel', () => {
        const { container } = renderTable();
        const frame = container.firstElementChild;

        expect(frame?.getAttribute('data-slot')).toBe('table-frame');
        expect(frame?.querySelector(':scope > table')).not.toBeNull();
        for (const token of ['rounded-lg', 'border', 'border-table-border']) {
            expect(frame?.classList.contains(token)).toBe(true);
        }
    });

    it('bingkai bergulir sendiri (bukan halaman) dan tidak memotong dengan overflow-hidden', () => {
        const { container } = renderTable();
        const frame = container.firstElementChild;

        expect(frame?.classList.contains('overflow-x-auto')).toBe(true);
        expect(
            allClassTokens(container).filter((token) =>
                /(^|:)overflow(-x|-y)?-(hidden|scroll)$/.test(token),
            ),
        ).toEqual([]);
    });

    it('baris judul berlatar halus (token --muted) dan bergaris bawah mulai 768px', () => {
        const { container } = renderTable();
        const header = container.querySelector('thead');
        const headRow = container.querySelector('thead tr');

        expect(header?.classList.contains('md:bg-muted')).toBe(true);
        expect(headRow?.classList.contains('md:border-b')).toBe(true);
        expect(headRow?.classList.contains('md:border-table-border')).toBe(true);
    });

    it('garis antar baris memakai token garis tabel; baris terakhir tanpa garis (bingkai sudah menutup)', () => {
        const { container } = renderTable();

        expect(
            container.querySelector('tbody tr')?.classList.contains('border-table-border'),
        ).toBe(true);
        expect(
            container.querySelector('tbody')?.classList.contains('[&>tr:last-child]:border-b-0'),
        ).toBe(true);
    });

    it('tanpa garis tegak antar kolom: tidak ada border kiri/kanan pada sel atau judul', () => {
        const { container } = renderTable();

        expect(
            allClassTokens(container).filter((token) =>
                /(^|:)(border-x|border-l|border-r|divide-x)(-|$)/.test(token),
            ),
        ).toEqual([]);
    });

    it('ponsel: isi baris tidak menempel bingkai (px-2, ≥ jangkauan cincin fokus 4px), mulai 768px sel memakai padding sendiri', () => {
        const { container } = renderTable();
        const row = container.querySelector('tbody tr');

        expect(row?.classList.contains('px-2')).toBe(true);
        expect(row?.classList.contains('md:px-0')).toBe(true);
    });
});

describe('Cincin fokus tidak terpotong bingkai (D-114, design/06-accessibility.md §Fokus keyboard (kriteria 2.4.7))', () => {
    it('kolom pertama (judul dan sel) bernapas 12px dari tepi bingkai mulai 768px: tombol urut -ml-2 + cincin 4px muat', () => {
        const { container } = renderTable();

        expect(
            container.querySelector('th')?.classList.contains('md:first:pl-3'),
        ).toBe(true);
        expect(
            container.querySelector('td')?.classList.contains('md:first:pl-3'),
        ).toBe(true);
    });
});

describe('TableEmpty — baris kosong yang tetap berbentuk tabel (D-273)', () => {
    function renderEmpty(columnCount = 3) {
        return render(
            <Table data-test="empty-table">
                <TableHeader>
                    <TableRow variant="head">
                        <TableHead>Pasien</TableHead>
                        <TableHead>Status</TableHead>
                        <TableHead>Aksi</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableEmpty columnCount={columnCount}>
                        <p data-test="sample-empty">Belum ada pasien.</p>
                    </TableEmpty>
                </TableBody>
            </Table>,
        );
    }

    it('judul kolom tetap ada dan satu baris isi berisi pesan halaman', () => {
        const { container } = renderEmpty();

        expect(screen.getAllByRole('columnheader')).toHaveLength(3);
        expect(container.querySelectorAll('tbody tr')).toHaveLength(1);
        expect(
            container.querySelector('tbody td [data-test="sample-empty"]')?.textContent,
        ).toBe('Belum ada pasien.');
    });

    it('sel menjangkau semua kolom: colSpan = jumlah kolom dan col-span-full untuk grid ponsel', () => {
        const { container } = renderEmpty(4);
        const cell = container.querySelector('td');

        expect(cell?.getAttribute('colspan')).toBe('4');
        expect(cell?.classList.contains('col-span-full')).toBe(true);
        expect(cell?.getAttribute('data-slot')).toBe('table-empty');
    });

    it('pesan rata tengah berwarna --muted-foreground dengan jarak token', () => {
        const { container } = renderEmpty();
        const classes = container.querySelector('td')?.classList;

        for (const token of ['text-center', 'text-muted-foreground', 'px-3', 'py-8']) {
            expect(classes?.contains(token)).toBe(true);
        }
    });

    it('baris kosong bukan baris interaktif: tanpa hover dan tanpa grid dua kolom', () => {
        const { container } = renderEmpty();
        const classes = container.querySelector('tbody tr')?.classList;

        expect(classes?.contains('hover:bg-accent')).toBe(false);
        expect(classes?.contains('grid')).toBe(false);
        expect(classes?.contains('block')).toBe(true);
        expect(classes?.contains('md:table-row')).toBe(true);
    });

    it('className pemanggil diteruskan ke sel', () => {
        const { container } = render(
            <Table>
                <TableBody>
                    <TableEmpty columnCount={1} className="py-4">
                        x
                    </TableEmpty>
                </TableBody>
            </Table>,
        );

        expect(container.querySelector('td')?.classList.contains('py-4')).toBe(true);
    });
});

describe('Table ukuran sesuai design/04-components/03-tables-lists.md §Tabel dan bingkai gulir dan target sentuh', () => {
    it('kepala 14px/500 abu, tinggi 40px (h-10)', () => {
        renderTable();
        const classes = screen.getByRole('columnheader', { name: 'Pasien' })
            .classList;

        for (const token of ['h-10', 'font-medium', 'text-muted-foreground']) {
            expect(classes.contains(token)).toBe(true);
        }
    });

    it('baris desktop 48px (md:h-12), pemisah --table-border, hover --accent, tanpa zebra', () => {
        const { container } = renderTable();
        const row = container.querySelector('tbody tr');
        const cell = container.querySelector('td');

        expect(cell?.classList.contains('md:h-12')).toBe(true);
        expect(row?.classList.contains('border-b')).toBe(true);
        expect(row?.classList.contains('border-table-border')).toBe(true);
        expect(row?.classList.contains('hover:bg-accent')).toBe(true);
        expect(
            allClassTokens(container).filter((token) =>
                /(^|:)(odd|even):/.test(token),
            ),
        ).toEqual([]);
    });

    it('design/02-design-tokens-ukuran.md §7.2: baris ponsel min-h-16 (64px) ≥ target sentuh 44px', () => {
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

describe('Table fokus keyboard dan token (design/06-accessibility.md §Fokus keyboard, 05-code-style-react.md §4.3)', () => {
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

// Harapan: D-330 (bentuk ringkas mengikuti lebar kolom, opt-in). Tabel tanpa opsi tetap memakai kelas `md:` yang sama;
// mode `container` memakai varian container query `@table:` (token `--container-table`) tanpa satu pun `md:`/`lg:`.
describe('Table opt-in bentuk ringkas mengikuti lebar kolom (D-330)', () => {
    function renderLayout(layout?: 'viewport' | 'container') {
        const table = (
            <Table data-test="sample-table">
                <TableHeader>
                    <TableRow variant="head">
                        <TableHead>Pasien</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableEmpty columnCount={1}>kosong</TableEmpty>
                    <TableRow data-test="sample-row">
                        <TableCell>Siti Aminah</TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        );

        return render(
            layout === undefined ? (
                table
            ) : (
                <TableLayoutProvider value={layout}>{table}</TableLayoutProvider>
            ),
        );
    }

    it('tanpa opsi (dan layout "viewport"): tetap `md:`/`lg:`, tidak ada satu pun kelas container', () => {
        for (const layout of [undefined, 'viewport' as const]) {
            const { container, unmount } = renderLayout(layout);
            const tokens = allClassTokens(container);

            expect(tokens.filter((token) => token.startsWith('@'))).toEqual([]);
            for (const token of [
                'md:table',
                'md:table-row',
                'md:table-row-group',
                'md:table-header-group',
                'md:not-sr-only',
                'md:table-cell',
                'md:h-12',
                'md:first:pl-3',
                'lg:px-3',
                'max-md:block',
            ]) {
                expect(tokens).toContain(token);
            }
            unmount();
        }
    });

    it('layout "container": semua perilaku `md:` diganti varian `@table:`; tanpa `md:`, `lg:`, atau `max-md:`', () => {
        const { container } = renderLayout('container');
        const tokens = allClassTokens(container);

        expect(
            tokens.filter((token) => /^(md|lg|max-md):/.test(token)),
        ).toEqual([]);
        for (const token of [
            '@table:table',
            '@table:table-row',
            '@table:table-row-group',
            '@table:table-header-group',
            '@table:not-sr-only',
            '@table:bg-muted',
            '@table:table-cell',
            '@table:h-12',
            '@table:px-0',
            '@table:first:pl-3',
            '@max-table:block',
        ]) {
            expect(tokens).toContain(token);
        }
    });

    it('layout "container": kepala tetap sr-only di bawah ambang dan baris tetap grid dua kolom', () => {
        const { container } = renderLayout('container');

        expect(container.querySelector('thead')?.classList.contains('sr-only')).toBe(true);
        expect(
            container.querySelector('[data-test="sample-row"]')?.classList.contains('grid'),
        ).toBe(true);
        expect(
            container.querySelector('table')?.classList.contains('block'),
        ).toBe(true);
    });
});
