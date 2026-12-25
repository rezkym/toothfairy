import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { staffOdontogram } from '@/test-support/odontogram/odontogram-fixture';
import { periodontalChart } from '@/components/odontogram/periodontal-data';
import type {
    OdontogramDetail,
    PeriodontalMeasurement,
    PeriodontalSiteValue,
} from '@/components/odontogram/periodontal-data';
import { ToothDetail } from '@/components/odontogram/tooth-detail';

// Harapan: legenda garis layar detail selalu terlihat tanpa aksi, 4 butir berlabel, status data jujur, sorotan lewat
// hover/fokus/klik dua arah; skala 2 mm; tanpa data garis dan area biru belum tampil (D-252, perilaku eksperimen).
const NO_DATA_STATUS =
    'Belum diukur — garis biru dan area biru muncul setelah pemeriksaan periodontal';

afterEach(cleanup);

const LIMITS = {
    probing_depth_max: 12,
    probing_depth_over: 13,
    recession_min: -5,
    recession_max: 12,
};

function detail(measurements: PeriodontalMeasurement[]): OdontogramDetail {
    return {
        additional_surfaces: [],
        periodontal: {
            sites: [],
            measurements,
            limits: LIMITS,
            can: { update: true },
        },
    };
}

function site(
    tooth: number,
    siteValue: PeriodontalSiteValue,
    depth: number | null,
): PeriodontalMeasurement {
    return {
        tooth_number: tooth,
        site: siteValue,
        probing_depth_mm: depth,
        recession_mm: null,
        bleeding: false,
        plaque: false,
        pus: false,
        tartar: false,
    };
}

function renderDetail(
    measurements: PeriodontalMeasurement[] = [],
    onOpen = vi.fn(),
) {
    const odontogram = staffOdontogram();

    return render(
        <ToothDetail
            visitId={12}
            version={0}
            tooth={17}
            teeth={[16, 17, 18]}
            entries={[]}
            conditions={odontogram.conditions}
            surfaces={odontogram.surfaces}
            periodontal={periodontalChart(measurements)[17]}
            periodontalExam={{
                detail: detail(measurements),
                measurements: measurements,
                onOpen: onOpen,
            }}
            editable
            timeZone="Asia/Makassar"
            onApply={vi.fn()}
            onSelectTooth={vi.fn()}
            onClose={vi.fn()}
        />,
    );
}

const BOTH_SIDES = [
    site(17, 'disto_buccal', 3),
    site(17, 'mid_buccal', 4),
    site(17, 'mesio_buccal', 2),
    site(17, 'disto_lingual', 2),
    site(17, 'mid_lingual', 13),
    site(17, 'mesio_lingual', 3),
];

function guide() {
    return document.querySelector<HTMLElement>(
        '[data-test="tooth-line-guide"]',
    );
}

function scope() {
    return document.querySelector<HTMLElement>(
        '[data-test="tooth-line-guide-scope"]',
    );
}

describe('legenda garis layar detail gigi', () => {
    it('tampil tanpa aksi dengan 4 butir berlabel sesuai arti di kode', () => {
        renderDetail();

        expect(guide()).not.toBeNull();

        for (const name of [
            'Garis merah: Batas gusi',
            'Garis biru: Dasar poket',
            'Area biru: Kedalaman poket',
            'Garis putus-putus = 2 mm',
        ]) {
            const item = screen.getByRole('button', { name });

            expect(item.getAttribute('aria-describedby')).not.toBeNull();
            expect(
                document.getElementById(
                    item.getAttribute('aria-describedby') ?? '',
                )?.textContent,
            ).not.toBe('');
        }
    });

    it('legenda punya kelas melayang desktop dan berada di luar meja kerja (tidak mengambil tinggi gigi)', () => {
        renderDetail();

        expect(guide()?.classList.contains('odo-line-guide')).toBe(true);
        expect(guide()?.closest('.odo-workbench')).toBeNull();
    });

    it('saat memilih kategori/permukaan legenda ditandai menyingkir (desktop: kolom kartu dipakai kartu permukaan)', () => {
        renderDetail();

        expect(scope()?.dataset.picking).toBeUndefined();

        fireEvent.click(screen.getByRole('button', { name: /Patologi/ }));

        expect(scope()?.dataset.picking).toBe('true');
    });

    it('gigi belum diukur: penanda jujur satu baris, sekaligus aksi ke pemeriksaan periodontal', () => {
        const onOpen = vi.fn();
        renderDetail([], onOpen);

        expect(guide()?.textContent).toContain(NO_DATA_STATUS);
        expect(guide()?.textContent).not.toContain('Data dari pemeriksaan');
        expect(
            document.querySelectorAll('[data-test="tooth-depth-label"]'),
        ).toHaveLength(0);

        fireEvent.click(
            screen.getByRole('button', { name: new RegExp(NO_DATA_STATUS) }),
        );

        expect(onOpen).toHaveBeenCalledTimes(1);
    });

    it('tanpa data, butir Dasar poket dan Kedalaman poket ditandai hanya tampil bila diukur', () => {
        renderDetail();

        for (const [name, pending] of [
            ['Garis merah: Batas gusi', false],
            ['Garis biru: Dasar poket', true],
            ['Area biru: Kedalaman poket', true],
            ['Garis putus-putus = 2 mm', false],
        ] as const) {
            const item = screen.getByRole('button', { name });

            expect(item.textContent?.includes('bila diukur')).toBe(pending);

            if (pending) {
                expect(
                    document.getElementById(
                        item.getAttribute('aria-describedby') ?? '',
                    )?.textContent,
                ).toBe('Tampil setelah pemeriksaan periodontal');
            }
        }
    });

    it('dengan data, tidak ada tanda "bila diukur"', () => {
        renderDetail(BOTH_SIDES);

        expect(guide()?.textContent).not.toContain('bila diukur');
    });

    it('gigi sudah diukur: status data kunjungan ini + angka kedalaman per situs di gigi (>12 untuk nilai di atas batas)', () => {
        renderDetail(BOTH_SIDES);

        expect(guide()?.textContent).toContain(
            'Data dari pemeriksaan kunjungan ini',
        );
        expect(guide()?.textContent).not.toContain('Belum diukur');

        const labels = [
            ...document.querySelectorAll('[data-test="tooth-depth-label"]'),
        ].map((label) => label.textContent);

        expect(labels).toHaveLength(6);
        expect(labels).toEqual(expect.arrayContaining(['3', '4', '2', '>12']));
    });

    it('hanya satu sisi diukur: sisi lain disebut belum diukur', () => {
        renderDetail(BOTH_SIDES.slice(0, 3));

        expect(guide()?.textContent).toContain('Bukal');
        expect(guide()?.textContent).toContain(
            'Palatal belum diukur — garis biru dan area biru sisi ini muncul setelah pemeriksaan periodontal',
        );
        expect(
            document.querySelectorAll('[data-test="tooth-depth-label"]'),
        ).toHaveLength(3);
    });

    it('hover dan fokus butir menyorot unsur di gigi; lepas = kembali', () => {
        renderDetail(BOTH_SIDES);
        const bone = screen.getByRole('button', {
            name: 'Garis biru: Dasar poket',
        });
        const gum = screen.getByRole('button', {
            name: 'Garis merah: Batas gusi',
        });

        expect(scope()?.dataset.lineFocus).toBeUndefined();

        fireEvent.pointerEnter(bone, { pointerType: 'mouse' });
        expect(scope()?.dataset.lineFocus).toBe('bone');
        expect(bone.dataset.active).toBe('true');

        fireEvent.pointerLeave(bone, { pointerType: 'mouse' });
        expect(scope()?.dataset.lineFocus).toBeUndefined();

        fireEvent.focus(gum);
        expect(scope()?.dataset.lineFocus).toBe('gum');

        fireEvent.blur(gum);
        expect(scope()?.dataset.lineFocus).toBeUndefined();
    });

    it('klik/tap butir menyorot tetap; klik kedua mengembalikan', () => {
        renderDetail(BOTH_SIDES);
        const band = screen.getByRole('button', {
            name: 'Area biru: Kedalaman poket',
        });

        fireEvent.click(band);
        expect(band.getAttribute('aria-pressed')).toBe('true');
        expect(scope()?.dataset.lineFocus).toBe('band');

        fireEvent.click(band);
        expect(band.getAttribute('aria-pressed')).toBe('false');
        expect(scope()?.dataset.lineFocus).toBeUndefined();
    });

    it('arah sebaliknya: penunjuk di garis gigi menyorot butir legenda', () => {
        renderDetail(BOTH_SIDES);
        const hit = document.querySelector('[data-line-hit="gum"]');

        expect(hit).not.toBeNull();

        fireEvent.pointerOver(hit as Element, { pointerType: 'mouse' });

        expect(
            screen.getByRole('button', { name: 'Garis merah: Batas gusi' })
                .dataset.active,
        ).toBe('true');
        expect(scope()?.dataset.lineFocus).toBe('gum');
    });
});
