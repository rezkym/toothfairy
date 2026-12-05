import { cleanup, render } from '@testing-library/react';
import { afterEach, expect, it, vi } from 'vite-plus/test';

import { ArchGumLines } from '@/components/odontogram/arch-gum-lines';
import { NORMAL_DEPTH_MM } from '@/components/odontogram/periodontal-path';

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
});

it('D-253: tanpa data = garis merah pudar saja; dengan data = garis merah tegas, garis biru, dan area biru di gigi itu saja; kedalaman mengubah area', () => {
    // Bentuk akhir yang diuji, bukan animasi: dengan prefers-reduced-motion MorphPath langsung memakai bentuk baru.
    vi.stubGlobal('matchMedia', (query: string) => ({
        matches: query === '(prefers-reduced-motion: reduce)',
        media: query,
        addEventListener: () => {},
        removeEventListener: () => {},
    }));
    const quadrants = [
        [12, 11],
        [21, 22],
    ];
    const { container, rerender } = render(
        <ArchGumLines jaw="upper" quadrants={quadrants} />,
    );
    const all = (line: string) =>
        container.querySelectorAll(`[data-line="${line}"]`);
    const d = (line: string) => all(line)[0].getAttribute('d')!;

    // Tanpa data: hanya garis merah utuh pudar; tidak ada garis biru acuan dan tidak ada area.
    expect(all('gum')).toHaveLength(1);
    expect(all('gum')[0].classList.contains('odo-line-reference')).toBe(true);
    expect(all('bone')).toHaveLength(0);
    expect(all('band')).toHaveLength(0);
    expect(all('gum-measured')).toHaveLength(0);

    // Dengan data gigi 21 sisi bukal: tepat satu garis biru, satu garis merah tegas, dan satu area tertutup — gigi 21.
    rerender(
        <ArchGumLines
            jaw="upper"
            quadrants={quadrants}
            periodontal={{ 21: { buccal: [3, 5, 3] } }}
        />,
    );

    for (const line of ['band', 'bone', 'gum-measured']) {
        expect(all(line)).toHaveLength(1);
        expect(all(line)[0].getAttribute('data-tooth')).toBe('21');
    }

    const band = d('band');

    expect(band.endsWith('Z')).toBe(true);
    expect(d('bone').match(/M/g)).toHaveLength(1);
    expect(d('bone')).not.toBe(d('gum-measured'));
    expect(all('gum')).toHaveLength(1);

    // Kedalaman lain → area lain.
    rerender(
        <ArchGumLines
            jaw="upper"
            quadrants={quadrants}
            periodontal={{ 21: { buccal: [5, 7, 5] } }}
        />,
    );
    expect(all('band')).toHaveLength(1);
    expect(d('band')).not.toBe(band);
    expect(NORMAL_DEPTH_MM).toBe(2);
    vi.unstubAllGlobals();
});
