import { readFileSync } from 'node:fs';
import { gunzipSync } from 'node:zlib';

import type { ComponentProps } from 'react';

import { cleanup, render } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { ArchGumLines } from '@/components/odontogram/arch-gum-lines';
import { archScale } from '@/components/odontogram/odontogram-arch';
import { odontogramLayout } from '@/components/odontogram/odontogram-options';
import {
    emptySite,
    periodontalChart,
} from '@/components/odontogram/periodontal-data';
import { pathD } from '@/components/odontogram/periodontal-path';
import { toothGeometry } from '@/components/odontogram/tooth-anatomy';
import {
    detailBonePath,
    detailGumPath,
} from '@/components/odontogram/tooth-detail-lines';

const toothNumbers = [
    11, 12, 13, 14, 15, 16, 17, 18, 21, 22, 23, 24, 25, 26, 27, 28, 31, 32, 33,
    34, 35, 36, 37, 38, 41, 42, 43, 44, 45, 46, 47, 48, 51, 52, 53, 54, 55, 61,
    62, 63, 64, 65, 71, 72, 73, 74, 75, 81, 82, 83, 84, 85,
];
const toothViews = ['buccal', 'occlusal', 'lingual'] as const;
const directions = [false, true];

const measurements = [
    { ...emptySite(11, 'disto_buccal'), probing_depth_mm: 3, recession_mm: 1 },
    { ...emptySite(11, 'mesio_buccal'), probing_depth_mm: 7, recession_mm: -2 },
    { ...emptySite(11, 'mid_lingual'), probing_depth_mm: 0 },
    { ...emptySite(21, 'mid_buccal'), probing_depth_mm: 13, recession_mm: 12 },
    { ...emptySite(36, 'disto_buccal'), recession_mm: 2, bleeding: true },
    { ...emptySite(36, 'mid_lingual'), probing_depth_mm: 4 },
    { ...emptySite(37, 'mid_buccal'), plaque: true },
];

function toothGeometries() {
    return toothNumbers.flatMap((tooth) =>
        toothViews.flatMap((view) =>
            directions.map((flipY) => ({
                tooth,
                view,
                flipY,
                geometry: toothGeometry(tooth, view, flipY),
            })),
        ),
    );
}

function detailPaths() {
    const scenarios = [
        { sites: undefined, recession: undefined },
        { sites: [0, 4, 7], recession: [1, 0, -2] },
        { sites: [3, 4, 13], recession: [0, 1, 12] },
    ];

    return toothGeometries().flatMap(({ tooth, view, flipY, geometry }) => {
        if (geometry.lines === null) {
            return [];
        }

        const { frame } = geometry.lines;

        return scenarios.map(({ sites, recession }) => ({
            tooth,
            view,
            flipY,
            ...(sites === undefined ? {} : { sites }),
            recession: recession ?? null,
            gum: pathD(detailGumPath(frame, recession)),
            bone: pathD(detailBonePath(frame, sites, recession)),
        }));
    });
}

function archPaths() {
    const upper = [
        [12, 11],
        [21, 22],
    ];
    const lower = [
        [45, 44],
        [34, 35, 36],
    ];
    const periodontal = periodontalChart(measurements);
    const cases: ComponentProps<typeof ArchGumLines>[] = [
        { jaw: 'upper', quadrants: upper },
        { jaw: 'upper', quadrants: upper, periodontal, gapMm: 2.4 },
        { jaw: 'upper', quadrants: upper, periodontal, focusTooth: 21 },
        {
            jaw: 'lower',
            quadrants: lower,
            periodontal,
            absent: [35],
            scaleMm: 3.2,
        },
        { jaw: 'lower', quadrants: [[85, 84, 83]], scaleMm: 5 },
    ];

    return cases.map((props) => {
        const { container, unmount } = render(<ArchGumLines {...props} />);
        const paths = Array.from(
            container.querySelectorAll('path'),
            (path) => ({
                line: path.getAttribute('data-line'),
                tooth: path.getAttribute('data-tooth'),
                d: path.getAttribute('d'),
            }),
        );

        unmount();

        return paths;
    });
}

function archScales() {
    const sizes = [
        null,
        { width: 0, height: 0, mobile: false },
        { width: 390, height: 600, mobile: true },
        { width: 768, height: 650, mobile: false },
        { width: 1440, height: 440, mobile: false },
        { width: 1440, height: 900, mobile: false },
    ];
    const charts = [
        { rows: odontogramLayout('permanent'), flags: false, focused: false },
        { rows: odontogramLayout('primary'), flags: true, focused: false },
        { rows: odontogramLayout('mixed'), flags: true, focused: false },
        {
            rows: odontogramLayout('mixed')
                .filter(({ jaw }) => jaw === 'upper')
                .map(({ quadrants, ...row }) => ({
                    ...row,
                    quadrants: [quadrants[0]],
                })),
            flags: true,
            focused: true,
        },
    ];

    return charts.map(({ rows, flags, focused }) =>
        sizes.map((space) => archScale(rows, space, flags, focused)),
    );
}

// Acuan sekali dari eksperimen 893e658 (D-252, D-253 dan MT-T12.5-02a).
function readGolden(): unknown[] {
    const file =
        'resources/js/components/odontogram/odontogram-geometry.golden.ndjson.gz';

    return gunzipSync(readFileSync(file))
        .toString('utf8')
        .trimEnd()
        .split('\n')
        .map((line): unknown => JSON.parse(line));
}

afterEach(cleanup);

describe('MT-T12.5-02a: geometri odontogram dari acuan eksperimen', () => {
    const [geometry, detail, paths, chart, scales] = readGolden();

    it('ODONTO-01: 52 gigi, tiga tampak dan dua arah', () => {
        expect(toothGeometries()).toEqual(geometry);
    });

    it('D-253: garis gusi dan dasar poket pada layar detail', () => {
        expect(detailPaths()).toEqual(detail);
    });

    it('D-253: jalur SVG periodontal pada grafik rahang', () => {
        expect(archPaths()).toEqual(paths);
    });

    it('D-253: data grafik dari pengukuran periodontal', () => {
        expect(periodontalChart(measurements)).toEqual(chart);
    });

    it('ODONTO-08: skala grafik mengikuti jenis gigi dan ruang layar', () => {
        expect(archScales()).toEqual(scales);
    });
});
