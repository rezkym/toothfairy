import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { OdontogramChart } from '@/components/odontogram/odontogram-chart';
import {
    draftEntry,
    toothConditions,
} from '@/components/odontogram/odontogram-fixture';

// Harapan: design/04 §12 (empat kuadran FDI dua baris, fokus keyboard dengan panah kiri/kanan), design/07 §5 (keyboard
// 2.1.1), ODONTO-08 (ponsel: grafik bergulir horizontal di dalam bingkainya sendiri), D-180 a (roving tabindex, urutan
// visual baris demi baris, Enter/Spasi membuka dialog).
const onOpenTooth = vi.fn();

afterEach(() => {
    cleanup();
    onOpenTooth.mockReset();
});

beforeEach(() => {
    // jsdom tidak punya ResizeObserver yang dipakai Radix Tooltip (pola link-account-dialog.test).
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe(): void {}
            unobserve(): void {}
            disconnect(): void {}
        },
    );
});

function renderChart(mode: 'permanent' | 'primary' | 'mixed' = 'permanent') {
    return render(
        <OdontogramChart
            mode={mode}
            entries={[draftEntry()]}
            conditions={toothConditions}
            onOpenTooth={onOpenTooth}
        />,
    );
}

const tooth = (number: number) =>
    screen.getByRole('button', { name: new RegExp(`^Gigi ${number},`) });

describe('OdontogramChart', () => {
    it('bingkai bergulir sendiri berlabel "Grafik odontogram" + empat kuadran berlabel', () => {
        renderChart();
        const frame = screen.getByRole('group', { name: 'Grafik odontogram' });

        expect(frame.className).toContain('overflow-x-auto');
        expect(
            screen
                .getAllByRole('group')
                .map((group) => group.getAttribute('aria-label'))
                .slice(1),
        ).toEqual([
            'Rahang atas kanan',
            'Rahang atas kiri',
            'Rahang bawah kanan',
            'Rahang bawah kiri',
        ]);
        expect(screen.getAllByRole('button')).toHaveLength(32);
        expect(tooth(36).textContent).toBe('CAR');
    });

    it('Campuran menampilkan 52 gigi; Susu 20 gigi', () => {
        renderChart('mixed');
        expect(screen.getAllByRole('button')).toHaveLength(52);
        cleanup();
        renderChart('primary');
        expect(screen.getAllByRole('button')).toHaveLength(20);
    });

    it('roving tabindex: hanya satu gigi ber-tabindex 0; panah kanan/kiri berpindah dalam urutan visual', () => {
        renderChart();
        const tabbable = screen
            .getAllByRole('button')
            .filter((button) => button.tabIndex === 0);
        expect(tabbable).toEqual([tooth(18)]);

        tooth(18).focus();
        fireEvent.keyDown(tooth(18), { key: 'ArrowLeft' });
        expect(document.activeElement).toBe(tooth(18));
        fireEvent.keyDown(tooth(18), { key: 'ArrowRight' });
        expect(document.activeElement).toBe(tooth(17));
        expect(tooth(17).tabIndex).toBe(0);
        expect(tooth(18).tabIndex).toBe(-1);

        tooth(11).focus();
        fireEvent.keyDown(tooth(11), { key: 'ArrowRight' });
        expect(document.activeElement).toBe(tooth(21));
        tooth(28).focus();
        fireEvent.keyDown(tooth(28), { key: 'ArrowRight' });
        expect(document.activeElement).toBe(tooth(48));
        fireEvent.keyDown(tooth(48), { key: 'ArrowLeft' });
        expect(document.activeElement).toBe(tooth(28));
    });

    it('klik gigi membuka dialog gigi itu', () => {
        renderChart();
        fireEvent.click(tooth(36));

        expect(onOpenTooth).toHaveBeenCalledWith(36);
    });
});
