import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import {
    isValidConditionColor,
    ToothConditionColor,
} from '@/components/admin/tooth-condition-color';

// Harapan: D-215 (d) — warna kondisi = nilai data klinik `#RRGGBB` (domains/07-odontogram/data.md §1.1); kotak 16px hanya bila nilai sah,
// nilai hex selalu tertulis di sampingnya (WCAG 1.4.1, design/06-accessibility.md §Kontras dan penanda status), kosong = teks "Belum diatur" (domains/07-odontogram/ui.md §3.9).
afterEach(cleanup);

function swatch(): HTMLElement | null {
    return document.querySelector<HTMLElement>(
        '[data-test="tooth-condition-swatch"]',
    );
}

describe('isValidConditionColor', () => {
    it.each(['#D97706', '#d97706', '#000000', '#FFFFFF'])(
        'menerima %s',
        (value) => {
            expect(isValidConditionColor(value)).toBe(true);
        },
    );

    it.each([
        '',
        'merah',
        '#FFF',
        'FF0000',
        '#GGGGGG',
        '#FF00001',
        '#FF0000;background:red',
        ' #FF0000',
    ])('menolak "%s"', (value) => {
        expect(isValidConditionColor(value)).toBe(false);
    });
});

describe('ToothConditionColor', () => {
    it('warna sah: kotak membawa nilai lewat variabel CSS dan nilai hex tertulis', () => {
        render(<ToothConditionColor color="#D97706" />);

        expect(swatch()?.style.getPropertyValue('--condition-color')).toBe(
            '#D97706',
        );
        expect(swatch()?.getAttribute('aria-hidden')).toBe('true');
        expect(screen.getByText('#D97706')).not.toBeNull();
        expect(screen.queryByText('Belum diatur')).toBeNull();
    });

    it('kosong: teks "Belum diatur" tanpa kotak', () => {
        render(<ToothConditionColor color={null} />);

        expect(screen.getByText('Belum diatur')).not.toBeNull();
        expect(swatch()).toBeNull();
    });

    it('nilai tidak sah: hanya teks nilai, tanpa kotak dan tanpa style', () => {
        render(<ToothConditionColor color="red;background:blue" />);

        expect(swatch()).toBeNull();
        expect(screen.getByText('red;background:blue')).not.toBeNull();
        expect(document.querySelector('[style]')).toBeNull();
    });
});
