import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { FreshnessIndicator } from '@/components/live/freshness-indicator';

// Harapan dari design/04-components/02-cards-alerts-badges.md §9 (tiga keadaan + teks persis), design/04-components/02-cards-alerts-badges.md §3 (alert warning role="status"), design/04-components/05-overlays-feedback.md §8 (memuat pertama =
// balok `--muted` tanpa lompat layout), design/05-ux-writing.md §15.1 (jam 24 jam berpemisah titik, zona dari prop), design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis
// (jangan umumkan tiap 2 dtk), PRD LIVE-06 (tidak mengklaim real-time saat basi) dan D-157.
// 2026-11-11T07:32:05Z = 14.32.05 WIB.
const FRESH_AT = '2026-11-11T07:32:05.000000Z';
const STALE_SINCE = '2026-11-11T07:31:40.000000Z';
const ZONE = 'Asia/Jakarta';

afterEach(() => cleanup());

function renderIndicator(
    props: Partial<Parameters<typeof FreshnessIndicator>[0]> = {},
) {
    const onRetry = vi.fn();

    render(
        <FreshnessIndicator
            lastUpdatedAt={FRESH_AT}
            isStale={false}
            timeZone={ZONE}
            onRetry={onRetry}
            {...props}
        />,
    );

    return {
        onRetry,
        root: document.querySelector('[data-test="freshness-indicator"]'),
    };
}

describe('FreshnessIndicator — segar (design/04-components/02-cards-alerts-badges.md §9, design/05-ux-writing.md §15.1)', () => {
    it('LIVE-06: teks "Diperbarui 14.32.05" 12px muted + titik 6px success, tanpa tombol dan tanpa alert', () => {
        const { root } = renderIndicator();

        expect(root?.getAttribute('data-state')).toBe('fresh');

        const text = screen.getByText('Diperbarui 14.32.05');

        expect(text.className).toContain('text-xs');
        expect(text.className).toContain('text-muted-foreground');
        expect(text.className).toContain('tabular-nums');

        const dot = root?.querySelector('[data-test="freshness-dot"]');

        expect(dot?.className).toContain('bg-success-solid');
        expect(dot?.className).toContain('size-1.5');
        expect(dot?.getAttribute('aria-hidden')).toBe('true');
        expect(screen.queryByRole('button')).toBeNull();
        expect(screen.queryByRole('status')).toBeNull();
    });

    it('jam memakai zona dari prop timeZone', () => {
        renderIndicator({ timeZone: 'Asia/Jayapura' });

        expect(screen.getByText('Diperbarui 16.32.05')).toBeTruthy();
    });

    it('design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis: teks "Diperbarui" bukan live region (berubah tiap 2 dtk)', () => {
        const { root } = renderIndicator();

        expect(root?.closest('[aria-live]')).toBeNull();
        expect(root?.querySelector('[aria-live]')).toBeNull();
        expect(root?.getAttribute('aria-live')).toBeNull();
        expect(root?.getAttribute('role')).toBeNull();
    });
});

describe('FreshnessIndicator — basi (design/04-components/02-cards-alerts-badges.md §9, D-157)', () => {
    it('alert warning role="status" berisi teks persis dengan jam HH.mm (titik, bukan titik dua)', () => {
        const { root } = renderIndicator({
            isStale: true,
            lastUpdatedAt: STALE_SINCE,
        });

        expect(root?.getAttribute('data-state')).toBe('stale');

        const alert = screen.getByRole('status');

        expect(alert.getAttribute('data-variant')).toBe('warning');
        expect(alert.textContent).toContain(
            'Data belum diperbarui sejak 14.31. Periksa koneksi internet.',
        );
        expect(alert.textContent).not.toContain('14:31');
    });

    it('tombol ghost "Muat ulang" memanggil onRetry', () => {
        const { onRetry } = renderIndicator({
            isStale: true,
            lastUpdatedAt: STALE_SINCE,
        });

        const button = screen.getByRole('button', { name: 'Muat ulang' });

        expect(button.textContent).toBe('Muat ulang');
        expect(button.getAttribute('data-variant')).toBe('ghost');

        fireEvent.click(button);

        expect(onRetry).toHaveBeenCalledTimes(1);
    });

    it('LIVE-06: tidak mengklaim real-time/langsung dan tidak menampilkan "Diperbarui" segar', () => {
        const { root } = renderIndicator({
            isStale: true,
            lastUpdatedAt: STALE_SINCE,
        });

        expect(root?.textContent).not.toMatch(/real-?time|langsung/i);
        expect(screen.queryByText(/^Diperbarui/)).toBeNull();
        expect(root?.querySelector('[data-test="freshness-dot"]')).toBeNull();
    });

    it('basi tanpa data pernah dimuat (lastUpdatedAt null): teks tanpa jam + Muat ulang', () => {
        const { onRetry } = renderIndicator({
            isStale: true,
            lastUpdatedAt: null,
        });

        expect(screen.getByRole('status').textContent).toContain(
            'Data belum dapat dimuat. Periksa koneksi internet.',
        );

        fireEvent.click(screen.getByRole('button', { name: 'Muat ulang' }));

        expect(onRetry).toHaveBeenCalledTimes(1);
    });
});

describe('FreshnessIndicator — memuat pertama (design/04-components/02-cards-alerts-badges.md §9, design/04-components/05-overlays-feedback.md §8)', () => {
    it('lastUpdatedAt null dan tidak basi: balok skeleton muted setinggi teks, tanpa teks "Diperbarui", aria-busy', () => {
        const { root } = renderIndicator({ lastUpdatedAt: null });

        expect(root?.getAttribute('data-state')).toBe('loading');
        expect(root?.getAttribute('aria-busy')).toBe('true');

        const skeleton = root?.querySelector('[data-slot="skeleton"]');

        expect(skeleton?.className).toContain('bg-muted');
        expect(skeleton?.className).toContain('h-4');
        expect(root?.textContent).not.toContain('Diperbarui');
        expect(screen.queryByRole('button')).toBeNull();
        expect(screen.queryByRole('status')).toBeNull();
        expect(screen.getByText('Memuat data').className).toContain('sr-only');
    });
});

describe('FreshnessIndicator — className', () => {
    it('className dari halaman ikut diterapkan pada akar', () => {
        const { root } = renderIndicator({ className: 'justify-end' });

        expect(root?.className).toContain('justify-end');
    });
});

// Harapan: design/04-components/02-cards-alerts-badges.md §9 "Varian inline khusus kalender asisten" (D-319 (4)), design/05-ux-writing.md §12 (teks sebaris).
describe('FreshnessIndicator — varian bawaan tidak berubah (D-319 (4))', () => {
    it.each([
        ['segar', { isStale: false }],
        ['basi', { isStale: true }],
        ['basi tanpa data', { isStale: true, lastUpdatedAt: null }],
        ['memuat', { isStale: false, lastUpdatedAt: null }],
    ])(
        '%s: variant="default" sama persis dengan tanpa variant',
        (_name, props) => {
            renderIndicator(props);
            const withoutVariant = document.body.innerHTML;

            cleanup();
            renderIndicator({ ...props, variant: 'default' });

            expect(document.body.innerHTML).toBe(withoutVariant);
        },
    );

    it('basi bawaan tetap Alert (bukan baris inline)', () => {
        renderIndicator({ isStale: true, lastUpdatedAt: STALE_SINCE });

        expect(document.querySelector('[data-slot="alert"]')).not.toBeNull();
    });
});

describe('FreshnessIndicator — varian inline (kalender asisten, D-319 (4))', () => {
    it('segar: sama seperti bawaan (titik + "Diperbarui 14.32.05")', () => {
        const { root } = renderIndicator({ variant: 'inline' });

        expect(root?.getAttribute('data-state')).toBe('fresh');
        expect(screen.getByText('Diperbarui 14.32.05').className).toContain(
            'text-xs',
        );
    });

    it('basi: satu baris tanpa Alert, ikon peringatan, "Belum diperbarui sejak 14.31", tautan "Muat ulang"; role="status"', () => {
        const { root, onRetry } = renderIndicator({
            variant: 'inline',
            isStale: true,
            lastUpdatedAt: STALE_SINCE,
        });

        expect(root?.getAttribute('data-state')).toBe('stale');
        expect(root?.getAttribute('role')).toBe('status');
        expect(document.querySelector('[data-slot="alert"]')).toBeNull();
        expect(root?.className).toContain('min-h-5');
        expect(root?.className).toContain('items-center');

        const text = screen.getByText('Belum diperbarui sejak 14.31');

        expect(text.className).toContain('text-xs');
        expect(text.className).toContain('text-muted-foreground');

        const icon = root?.querySelector('svg');

        expect(icon?.getAttribute('aria-hidden')).toBe('true');
        expect(icon?.getAttribute('class')).toContain(
            'text-warning-foreground',
        );
        expect(icon?.getAttribute('class')).toContain('size-4');

        const retry = screen.getByRole('button', { name: 'Muat ulang' });

        expect(retry.getAttribute('data-variant')).toBe('link');
        expect(retry.className).toContain('min-h-11');
        expect(retry.className).toContain('md:min-h-0');

        fireEvent.click(retry);

        expect(onRetry).toHaveBeenCalledOnce();
        expect(screen.queryByText(/Periksa koneksi internet/)).toBeNull();
    });

    it('basi tanpa data: "Data belum dapat dimuat"', () => {
        renderIndicator({
            variant: 'inline',
            isStale: true,
            lastUpdatedAt: null,
        });

        expect(screen.getByText('Data belum dapat dimuat')).toBeTruthy();
        expect(document.querySelector('[data-slot="alert"]')).toBeNull();
    });
});
