import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { Badge, type BadgeTone } from '@/components/ui/badge';

afterEach(() => {
    cleanup();
});

// Latar / teks tiap tone = design/04-components/02-cards-alerts-badges.md §7 dan §8 (peta tone).
const toneClasses: Record<BadgeTone, string[]> = {
    neutral: ['bg-muted', 'text-neutral-foreground'],
    info: ['bg-info-soft', 'text-info-foreground'],
    success: ['bg-success-soft', 'text-success-foreground'],
    warning: ['bg-warning-soft', 'text-warning-foreground'],
    danger: ['bg-danger-soft', 'text-danger-foreground'],
    brand: ['bg-primary-soft', 'text-foreground'],
    'brand-solid': ['bg-primary', 'text-primary-foreground'],
};

const tones = Object.keys(toneClasses) as BadgeTone[];
const variants = ['default', 'secondary', 'destructive', 'outline'] as const;

describe('Badge tone (D-37, design/04-components/02-cards-alerts-badges.md §7)', () => {
    it.each(tones)('tone %s menampilkan teks label', (tone) => {
        render(<Badge tone={tone}>Menunggu Persetujuan</Badge>);

        expect(screen.getByText('Menunggu Persetujuan').textContent).toBe(
            'Menunggu Persetujuan',
        );
    });

    it.each(tones)('tone %s memakai kelas token latar dan teks', (tone) => {
        render(<Badge tone={tone}>Label</Badge>);
        const badge = screen.getByText('Label');

        for (const className of toneClasses[tone]) {
            expect(badge.classList.contains(className)).toBe(true);
        }
    });

    it('menolak tone yang tidak dikenal lewat pemeriksaan tipe', () => {
        // Baris di bawah wajib error TypeScript; bila tone sembarang diterima,
        // `@ts-expect-error` tidak terpakai dan `npm run types:check` gagal.
        // @ts-expect-error tone "pink" tidak ada di BadgeTone
        render(<Badge tone="pink">Label</Badge>);

        expect(screen.getByText('Label')).toBeTruthy();
    });
});

// design/04-components/02-cards-alerts-badges.md §7 (spesifikasi umum): pill 24px, teks 12px/500, padding 8–10px, nowrap (D-139 butir 7 jawaban orchestrator).
describe('Badge bentuk (design/04-components/02-cards-alerts-badges.md §7)', () => {
    it.each(tones)('tone %s: pill 24px, teks 12px/500, padding 8px, tidak membungkus', (tone) => {
        render(<Badge tone={tone}>Label</Badge>);
        const badge = screen.getByText('Label');

        for (const className of [
            'rounded-full',
            'h-6',
            'px-2',
            'text-xs',
            'font-medium',
            'whitespace-nowrap',
        ]) {
            expect(badge.classList.contains(className)).toBe(true);
        }
    });
});

// D-404 (dasar 06-testing-konvensi.md §Vitest, 05-code-style.md §8 D-385 (2)): jenis badge terbaca dari `data-tone` (bila tone dipakai) atau `data-variant`
// (bila tidak), mencerminkan kelas yang dirender; keduanya tidak muncul bersama (varian bawaan dimatikan saat tone ada).
describe('Badge tanda jenis (D-404)', () => {
    it.each(tones)('tone %s merender data-tone dan tanpa data-variant', (tone) => {
        render(<Badge tone={tone}>Label</Badge>);
        const badge = screen.getByText('Label');

        expect(badge.dataset.tone).toBe(tone);
        expect(badge.hasAttribute('data-variant')).toBe(false);
    });

    it.each(variants)('variant %s merender data-variant dan tanpa data-tone', (variant) => {
        render(<Badge variant={variant}>Label</Badge>);
        const badge = screen.getByText('Label');

        expect(badge.dataset.variant).toBe(variant);
        expect(badge.hasAttribute('data-tone')).toBe(false);
    });

    it('variant null tanpa tone (tanpa kelas varian): tidak ada data-variant dan data-tone', () => {
        render(<Badge variant={null}>Label</Badge>);
        const badge = screen.getByText('Label');

        expect(badge.hasAttribute('data-variant')).toBe(false);
        expect(badge.hasAttribute('data-tone')).toBe(false);
    });

    it('tanpa prop: data-variant="default" dan tanpa data-tone', () => {
        render(<Badge>Label</Badge>);
        const badge = screen.getByText('Label');

        expect(badge.dataset.variant).toBe('default');
        expect(badge.hasAttribute('data-tone')).toBe(false);
    });
});
