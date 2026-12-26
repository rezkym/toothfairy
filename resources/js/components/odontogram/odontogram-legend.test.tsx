import { cleanup, render } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { toothConditions } from '@/test-support/odontogram/odontogram-fixture';
import { OdontogramLegend } from '@/components/odontogram/odontogram-legend';

// Harapan: domains/07-odontogram/ui.md §3.5 legenda "Keterangan" (singkatan + label, "(tidak tersedia)"), D-220 (7) + D-228 (e): kotak warna
// klinik (`ToothConditionSwatch`, D-215) di depan singkatan untuk kondisi bewarna sah; slot hanya bila ada warna sah; tanpa
// teks "Belum diatur"; kondisi tidak tersedia tanpa kotak.
afterEach(cleanup);

const rows = () => [
    ...document.querySelectorAll<HTMLElement>(
        '[data-test="odontogram-legend"] li',
    ),
];
const swatch = (row: HTMLElement) =>
    row.querySelector<HTMLElement>('[data-test="tooth-condition-swatch"]');

describe('OdontogramLegend warna kondisi (D-220 7, D-228 e)', () => {
    it('kondisi bewarna sah: kotak warna data di depan singkatan; tanpa warna/tidak sah: slot kosong aria-hidden', () => {
        render(
            <OdontogramLegend
                conditions={toothConditions.map((condition) => ({
                    ...condition,
                    color:
                        condition.id === 2
                            ? '#D97706'
                            : condition.id === 3
                              ? 'merah'
                              : null,
                }))}
                inactiveLabels={['Abrasi']}
            />,
        );

        const [healthy, caries, filling] = rows();
        expect(
            swatch(caries)?.style.getPropertyValue('--condition-color'),
        ).toBe('#D97706');
        expect(caries.textContent).toBe('CARKaries (berlubang)');
        expect(swatch(healthy)).toBeNull();
        expect(swatch(filling)).toBeNull();
        expect(healthy.firstElementChild?.getAttribute('aria-hidden')).toBe(
            'true',
        );
        expect(healthy.firstElementChild?.className).toContain('size-4');

        const inactive = rows().at(-1)!;
        expect(inactive.textContent).toBe('ABRAbrasi (tidak tersedia)');
        expect(swatch(inactive)).toBeNull();
        expect(document.body.textContent).not.toContain('Belum diatur');
    });

    it('tanpa warna sah sama sekali: legenda tanpa kotak dan tanpa slot', () => {
        render(
            <OdontogramLegend
                conditions={toothConditions}
                inactiveLabels={[]}
            />,
        );

        expect(rows()).toHaveLength(15);
        expect(
            document.querySelector('[data-test="tooth-condition-swatch"]'),
        ).toBeNull();
        expect(rows()[1].children).toHaveLength(2);
    });

    it('D-230 (2), D-227: kolom singkatan semua baris selebar w-12 (bukan w-9) agar simbol 4 karakter tidak menempel ke label', () => {
        render(
            <OdontogramLegend
                conditions={toothConditions.map((condition) => ({
                    ...condition,
                    symbol: condition.id === 2 ? 'ABCD' : null,
                }))}
                inactiveLabels={['Abrasi']}
            />,
        );

        const columns = rows().map((row) =>
            row.querySelector('span.font-semibold')!,
        );
        expect(columns).toHaveLength(16);
        expect(columns[1].textContent).toBe('ABCD');
        for (const column of columns) {
            expect(column.classList.contains('w-12')).toBe(true);
            expect(column.classList.contains('w-9')).toBe(false);
            expect(column.classList.contains('shrink-0')).toBe(true);
        }
    });
});
