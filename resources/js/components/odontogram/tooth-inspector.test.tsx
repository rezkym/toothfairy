import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { staffOdontogram } from '@/test-support/odontogram/odontogram-fixture';
import { periodontalChart } from '@/components/odontogram/periodontal-data';
import type {
    OdontogramDetail,
    PeriodontalMeasurement,
    PeriodontalSiteValue,
} from '@/components/odontogram/periodontal-data';
import { ToothDetail } from '@/components/odontogram/tooth-detail';

// Harapan: panel kanan layar detail (kartu situs periodontal, kartu kondisi) — D-252, perilaku eksperimen yang disetujui user.

afterEach(cleanup);

const LIMITS = {
    probing_depth_max: 12,
    probing_depth_over: 13,
    recession_min: -5,
    recession_max: 12,
};

const SITES: { value: PeriodontalSiteValue; label: string }[] = [
    { value: 'disto_buccal', label: 'Distobukal' },
    { value: 'mid_buccal', label: 'Bukal' },
    { value: 'mesio_buccal', label: 'Mesiobukal' },
    { value: 'disto_lingual', label: 'Distolingual' },
    { value: 'mid_lingual', label: 'Lingual' },
    { value: 'mesio_lingual', label: 'Mesiolingual' },
];

function site(
    siteValue: PeriodontalSiteValue,
    depth: number,
    flags: Partial<Record<'bleeding' | 'plaque' | 'pus' | 'tartar', boolean>>,
): PeriodontalMeasurement {
    return {
        tooth_number: 85,
        site: siteValue,
        probing_depth_mm: depth,
        recession_mm: 0,
        bleeding: false,
        plaque: false,
        pus: false,
        tartar: false,
        ...flags,
    };
}

// Data gigi 85: hanya Mesiobukal punya keempat penanda.
const MEASUREMENTS = [
    site('disto_buccal', 3, {}),
    site('mid_buccal', 4, {}),
    site('mesio_buccal', 6, {
        bleeding: true,
        plaque: true,
        pus: true,
        tartar: true,
    }),
    site('disto_lingual', 0, {}),
    site('mid_lingual', 1, {}),
    site('mesio_lingual', 2, {}),
];

function detail(): OdontogramDetail {
    return {
        additional_surfaces: [],
        periodontal: {
            sites: SITES.map(({ value, label }) => ({
                value,
                label_upper: label,
                label_lower: label,
            })),
            measurements: MEASUREMENTS,
            limits: LIMITS,
            can: { update: true },
        },
    };
}

function renderDetail(measurements: PeriodontalMeasurement[] = MEASUREMENTS) {
    const odontogram = staffOdontogram();

    return render(
        <ToothDetail
            visitId={12}
            version={0}
            tooth={85}
            teeth={[84, 85]}
            entries={[]}
            conditions={odontogram.conditions}
            surfaces={odontogram.surfaces}
            periodontal={periodontalChart(measurements)[85]}
            periodontalExam={{
                detail: detail(),
                measurements: measurements,
                onOpen: vi.fn(),
            }}
            editable
            timeZone="Asia/Makassar"
            onApply={vi.fn()}
            onSelectTooth={vi.fn()}
            onClose={vi.fn()}
        />,
    );
}

describe('panel kanan gigi 85', () => {
    it('titik penanda = satu baris mendatar di dalam kartu situs, ≥ 6 px, bertooltip', () => {
        renderDetail();

        const card = document.querySelector(
            '[data-test="periodontal-site-mesio_buccal"]',
        );
        const row = card?.querySelector('[data-test="periodontal-site-flags"]');

        expect(row).not.toBeNull();
        expect(row?.classList.contains('flex')).toBe(true);
        expect(row?.classList.contains('absolute')).toBe(false);
        expect(row?.getAttribute('title')).toBe(
            'Perdarahan, Plak, Pus, Karang gigi',
        );
        expect(row?.children).toHaveLength(4);
        expect(
            [...(row?.children ?? [])].every((dot) =>
                dot.classList.contains('size-2'),
            ),
        ).toBe(true);
        expect(
            card?.contains(row ?? null) &&
                card.textContent?.includes('Mesiobukal'),
        ).toBe(true);
    });

    it('penanda dibacakan pembaca layar lewat keterangan tombol Periodontal', () => {
        renderDetail();

        const button = document.querySelector(
            '[data-test="periodontal-summary"]',
        );
        const description = document.getElementById(
            button?.getAttribute('aria-describedby') ?? '',
        );

        expect(description?.textContent).toBe(
            'Penanda: Mesiobukal: perdarahan, plak, pus, karang gigi.',
        );
    });

    it('tanpa penanda: tidak ada baris titik dan tidak ada keterangan tambahan', () => {
        renderDetail(
            MEASUREMENTS.map((row) => ({
                ...row,
                bleeding: false,
                plaque: false,
                pus: false,
                tartar: false,
            })),
        );

        expect(
            document.querySelectorAll('[data-test="periodontal-site-flags"]'),
        ).toHaveLength(0);
        expect(
            document
                .querySelector('[data-test="periodontal-summary"]')
                ?.hasAttribute('aria-describedby'),
        ).toBe(false);
    });

    it('label "Sehat/normal" boleh pindah baris setelah "/" di dalam kartu; nama aksesibel tetap', () => {
        renderDetail();

        const card = screen.getByRole('radio', { name: 'SOU Sehat/normal' });
        const label = card.closest('label');

        expect(label?.querySelector('wbr')).not.toBeNull();
        expect(label?.textContent).toContain('Sehat/normal');
    });

    it('kartu kategori: 2 kolom bila panel sempit, 3 kolom bila lebar isi panel ≥ 17,5rem (wadah kueri inspector)', () => {
        renderDetail();

        const inspector = document.querySelector(
            '[data-test="tooth-inspector"]',
        );
        const grid = screen
            .getByRole('button', { name: /Patologi/ })
            .closest('.grid');

        expect(inspector?.classList.contains('@container/inspector')).toBe(
            true,
        );
        expect(grid?.classList.contains('grid-cols-2')).toBe(true);
        expect(
            grid?.classList.contains('@min-[17.5rem]/inspector:grid-cols-3'),
        ).toBe(true);
    });
});
