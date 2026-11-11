import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { Badge, type BadgeTone } from '@/components/ui/badge';

afterEach(() => {
    cleanup();
});

// Latar / teks tiap tone = design/04-components.md §5 (tabel "Nada").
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

describe('Badge tone (D-37, design/04 §5)', () => {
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

// design/04 §5 (spesifikasi umum): pill 24px, teks 12px/500, padding 8–10px, nowrap (D-139 butir 7 jawaban orchestrator).
describe('Badge bentuk (design/04 §5)', () => {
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
