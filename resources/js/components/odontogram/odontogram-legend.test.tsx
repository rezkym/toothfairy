import { cleanup, render } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { toothConditions } from '@/components/odontogram/odontogram-fixture';
import { OdontogramLegend } from '@/components/odontogram/odontogram-legend';

// Harapan: design/04 §12 legenda "Keterangan" (singkatan + label, "(tidak tersedia)"), D-220 (7) + D-228 (e): kotak warna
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
});
