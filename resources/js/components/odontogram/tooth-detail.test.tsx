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

// Harapan: skala mm layar detail dan ruang puncak garis (D-252, perilaku eksperimen yang disetujui user).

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

describe('angka skala mm di layar detail', () => {
    it('angka 2, 4, 6, 8, 10 tampil di tampak bukal dan lingual (tidak di oklusal), satu angka per garis', () => {
        renderDetail();

        for (const view of ['buccal', 'lingual']) {
            const figure = document.querySelector(
                `[data-odo-detail-view="${view}"]`,
            );
            const labels = [
                ...(figure?.querySelectorAll(
                    '[data-test="tooth-scale-label"]',
                ) ?? []),
            ];

            expect(labels.map((label) => label.textContent)).toEqual([
                '2',
                '4',
                '6',
                '8',
                '10',
            ]);
            expect(
                figure?.querySelectorAll('[data-test="tooth-detail-scale"] g'),
            ).toHaveLength(labels.length);
            expect(
                labels.every(
                    (label) => label.getAttribute('data-line') === 'scale',
                ),
            ).toBe(true);
        }

        expect(
            document.querySelectorAll(
                '[data-odo-detail-view="occlusal"] [data-test="tooth-scale-label"]',
            ),
        ).toHaveLength(0);
    });

    it('angka skala tetap ada pada gigi tanpa data (skala bukan data periodontal)', () => {
        renderDetail([]);

        expect(
            document.querySelectorAll('[data-test="tooth-scale-label"]'),
        ).toHaveLength(10);
    });

    it('sorotan butir skala di legenda ikut menandai angka skala', () => {
        renderDetail();

        fireEvent.click(
            screen.getByRole('button', { name: 'Garis putus-putus = 2 mm' }),
        );

        expect(
            document.querySelector<HTMLElement>(
                '[data-test="tooth-line-guide-scope"]',
            )?.dataset.lineFocus,
        ).toBe('scale');
    });
});

describe('ruang puncak garis detail', () => {
    it('layar detail meneruskan ruang puncak per tampak (bukal/lingual) lewat --odo-line-room', () => {
        const site = (
            siteValue: PeriodontalSiteValue,
            depth: number,
            recession: number,
        ): PeriodontalMeasurement => ({
            tooth_number: 85,
            site: siteValue,
            probing_depth_mm: depth,
            recession_mm: recession,
            bleeding: false,
            plaque: false,
            pus: false,
            tartar: false,
        });
        const measurements = [
            site('disto_buccal', 3, 0),
            site('mid_buccal', 4, 0),
            site('mesio_buccal', 12, 12),
        ];
        const odontogram = staffOdontogram();

        render(
            <ToothDetail
                visitId={12}
                version={0}
                tooth={85}
                teeth={[84, 85]}
                entries={[]}
                conditions={odontogram.conditions}
                surfaces={odontogram.surfaces}
                periodontal={periodontalChart(measurements)[85]}
                editable
                timeZone="Asia/Makassar"
                onApply={vi.fn()}
                onSelectTooth={vi.fn()}
                onClose={vi.fn()}
            />,
        );

        const room = (view: string) =>
            Number(
                document
                    .querySelector<HTMLElement>(
                        `[data-odo-detail-view="${view}"]`,
                    )
                    ?.style.getPropertyValue('--odo-line-room'),
            );

        expect(room('buccal')).toBeGreaterThan(0);
        expect(room('lingual')).toBe(0);
        expect(room('occlusal')).toBe(0);
    });
});
