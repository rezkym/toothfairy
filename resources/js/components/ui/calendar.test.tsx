import { cleanup, render } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { Calendar } from '@/components/ui/calendar';

afterEach(() => {
    cleanup();
});

// Harapan: D-292 (4), D-299 (i1, i3), design/04-components/04-data-table.md §Pemilih tanggal, design/02-design-tokens-ukuran.md §7.2: sel 44px di ponsel dan 36px mulai 768px
// (`--cell-size: --spacing(11)` / `md:--cell-size: --spacing(9)`); penanda hari ini isian `--brand-pink-soft` bertuliskan
// teks gelap `--foreground` (bukan teks pink); ujung rentang `--primary` + `--primary-foreground`, tengah rentang
// `--primary-soft` + `--foreground`; hanya token, tanpa warna mentah.
describe('Calendar (D-292 (4), D-299 i1/i3)', () => {
    it('ukuran sel: 44px di ponsel dan 36px mulai 768px', () => {
        render(<Calendar mode="single" defaultMonth={new Date(2026, 10, 1)} />);

        const root = document.querySelector('[data-slot="calendar"]')!;

        expect(root.className).toContain('[--cell-size:--spacing(11)]');
        expect(root.className).toContain('md:[--cell-size:--spacing(9)]');
    });

    it('penanda hari ini: latar --brand-pink-soft dengan teks --foreground, bukan teks pink', () => {
        render(
            <Calendar
                mode="single"
                defaultMonth={new Date(2026, 10, 1)}
                today={new Date(2026, 10, 12)}
            />,
        );

        const cell = document.querySelector('td[data-today="true"]')!;

        expect(cell.getAttribute('data-day')).toBe('2026-11-12');
        expect(cell.className).toContain('bg-brand-pink-soft');
        expect(cell.className).toContain('text-foreground');
        expect(cell.className).not.toContain('text-brand-pink');
    });

    it('rentang: ujung bg-primary + text-primary-foreground, tengah bg-primary-soft + text-foreground', () => {
        render(
            <Calendar
                mode="range"
                defaultMonth={new Date(2026, 10, 1)}
                selected={{
                    from: new Date(2026, 10, 10),
                    to: new Date(2026, 10, 12),
                }}
            />,
        );

        const button = (date: string) =>
            document.querySelector<HTMLButtonElement>(
                `td[data-day="${date}"] button`,
            )!;

        for (const edge of ['2026-11-10', '2026-11-12']) {
            expect(button(edge).className).toContain(
                'data-[range-start=true]:bg-primary',
            );
            expect(button(edge).className).toContain(
                'data-[range-end=true]:text-primary-foreground',
            );
        }

        expect(button('2026-11-11').getAttribute('data-range-middle')).toBe(
            'true',
        );
        expect(button('2026-11-11').className).toContain(
            'data-[range-middle=true]:bg-primary-soft',
        );
        expect(button('2026-11-11').className).toContain(
            'data-[range-middle=true]:text-foreground',
        );
    });

    it('tanpa warna mentah (hex, rgb, nama warna Tailwind) di kelas kalender', () => {
        render(<Calendar mode="range" defaultMonth={new Date(2026, 10, 1)} />);

        const classes = [
            ...document.querySelectorAll<HTMLElement>(
                '[data-slot="calendar"], [data-slot="calendar"] *',
            ),
        ].map((element) => element.getAttribute('class') ?? '');

        expect(classes.join(' ')).not.toMatch(
            /#[0-9a-f]{3,8}\b|rgb\(|\b(?:bg|text|border)-(?:white|black|(?:red|pink|gray|slate)-\d+)\b/i,
        );
    });
});
