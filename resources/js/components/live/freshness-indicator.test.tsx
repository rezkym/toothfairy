import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { FreshnessIndicator } from '@/components/live/freshness-indicator';

// Harapan dari design/04 §6 (tiga keadaan + teks persis), §4 (alert warning role="status"), §10 (memuat pertama =
// balok `--muted` tanpa lompat layout), design/07 §3 (jam 24 jam berpemisah titik, zona dari prop), design/07 §5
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

describe('FreshnessIndicator — segar (design/04 §6, design/07 §3)', () => {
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

    it('design/07 §5: teks "Diperbarui" bukan live region (berubah tiap 2 dtk)', () => {
        const { root } = renderIndicator();

        expect(root?.closest('[aria-live]')).toBeNull();
        expect(root?.querySelector('[aria-live]')).toBeNull();
        expect(root?.getAttribute('aria-live')).toBeNull();
        expect(root?.getAttribute('role')).toBeNull();
    });
});

describe('FreshnessIndicator — basi (design/04 §6, D-157)', () => {
    it('alert warning role="status" berisi teks persis dengan jam HH.mm (titik, bukan titik dua)', () => {
        const { root } = renderIndicator({
            isStale: true,
            lastUpdatedAt: STALE_SINCE,
        });

        expect(root?.getAttribute('data-state')).toBe('stale');

        const alert = screen.getByRole('status');

        expect(alert.className).toContain('bg-warning-soft');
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
        expect(button.className).toContain('hover:bg-accent');
        expect(button.className).not.toContain('border-input');
        expect(button.className).not.toContain('bg-primary');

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

describe('FreshnessIndicator — memuat pertama (design/04 §6, §10)', () => {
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
