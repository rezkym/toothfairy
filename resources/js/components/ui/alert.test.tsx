import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';

afterEach(() => {
    cleanup();
});

// design/04-components/02-cards-alerts-badges.md §3: latar -soft, teks -foreground, tepi -border; ikon per varian;
// role="alert" hanya untuk danger, varian lain role="status".
const variants = {
    info: { role: 'status', tone: 'info', icon: 'lucide-info' },
    success: { role: 'status', tone: 'success', icon: 'lucide-circle-check' },
    warning: {
        role: 'status',
        tone: 'warning',
        icon: 'lucide-triangle-alert',
    },
    danger: { role: 'alert', tone: 'danger', icon: 'lucide-circle-alert' },
} as const;

describe('Alert varian (D-61, design/04-components/02-cards-alerts-badges.md §3)', () => {
    it.each(Object.entries(variants))(
        'varian %s memakai token, role, dan ikon sesuai dokumen',
        (variant, expected) => {
            render(
                <Alert variant={variant as keyof typeof variants}>
                    <AlertTitle>Judul</AlertTitle>
                    <AlertDescription>Satu kalimat penjelasan.</AlertDescription>
                </Alert>,
            );

            const alert = screen.getByRole(expected.role);

            expect(alert.className).toContain(`bg-${expected.tone}-soft`);
            expect(alert.className).toContain(`text-${expected.tone}-foreground`);
            expect(alert.className).toContain(`border-${expected.tone}-border`);
            expect(alert.querySelector('svg')?.getAttribute('class')).toContain(
                expected.icon,
            );
            expect(alert.querySelector('svg')?.getAttribute('aria-hidden')).toBe(
                'true',
            );
            expect(screen.getByText('Judul')).not.toBeNull();
            expect(screen.getByText('Satu kalimat penjelasan.')).not.toBeNull();
        },
    );

    it('hanya satu role="alert" bila varian danger, dan tidak ada bila varian lain', () => {
        const { rerender } = render(<Alert variant="danger">Gagal</Alert>);

        expect(screen.queryAllByRole('alert')).toHaveLength(1);

        rerender(<Alert variant="warning">Hati-hati</Alert>);

        expect(screen.queryAllByRole('alert')).toHaveLength(0);
        expect(screen.queryAllByRole('status')).toHaveLength(1);
    });
});

// D-404 (dasar 06-testing-konvensi.md §Vitest, 05-code-style.md §8 D-385 (2)): jenis alert (design/04-components/02-cards-alerts-badges.md §3) terbaca dari `data-variant`, bukan dari kelas warna.
describe('Alert tanda jenis (D-404)', () => {
    it.each(Object.keys(variants))(
        'variant %s merender data-variant="%s"',
        (variant) => {
            render(
                <Alert variant={variant as keyof typeof variants}>Pesan</Alert>,
            );

            const alert = screen.getByText('Pesan') as HTMLElement;

            expect(alert.dataset.slot).toBe('alert');
            expect(alert.dataset.variant).toBe(variant);
        },
    );

    it('tanpa prop variant: data-variant="info"', () => {
        render(<Alert>Pesan</Alert>);

        expect(screen.getByRole('status').dataset.variant).toBe('info');
    });
});
