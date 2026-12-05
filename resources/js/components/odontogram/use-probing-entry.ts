import { useState } from 'react';

import {
    emptySite,
    PROBING_SITE_ORDER,
} from '@/components/odontogram/periodontal-data';
import type {
    PeriodontalMeasurement,
    PeriodontalSiteValue,
} from '@/components/odontogram/periodontal-data';

export type ProbingTab = 'depth' | 'recession';

const FIRST_SITE = PROBING_SITE_ORDER[0];

/**
 * Isian panel probing satu gigi: situs aktif dan tab (kedalaman poket | resesi). Memilih angka mengisi situs aktif lalu
 * maju ke situs berikutnya; setelah situs terakhir pada tab poket, lanjut ke resesi dari situs pertama. Gigi berganti =
 * mulai lagi dari situs pertama, tab kedalaman poket.
 */
export function useProbingEntry({
    tooth,
    measurements,
    onChange,
}: {
    tooth: number;
    /** Baris draf gigi ini (situs tanpa baris = belum diukur). */
    measurements: PeriodontalMeasurement[];
    onChange: (rows: PeriodontalMeasurement[]) => void;
}) {
    const [activeSite, setActiveSite] =
        useState<PeriodontalSiteValue>(FIRST_SITE);
    const [tab, setTab] = useState<ProbingTab>('depth');
    const [shownTooth, setShownTooth] = useState(tooth);

    if (shownTooth !== tooth) {
        setShownTooth(tooth);
        setActiveSite(FIRST_SITE);
        setTab('depth');
    }

    const rowOf = (site: PeriodontalSiteValue) =>
        measurements.find((row) => row.site === site) ?? emptySite(tooth, site);
    const active = rowOf(activeSite);

    function update(next: PeriodontalMeasurement) {
        onChange([
            ...measurements.filter((row) => row.site !== next.site),
            next,
        ]);
    }

    function pick(value: number) {
        update({
            ...active,
            [tab === 'depth' ? 'probing_depth_mm' : 'recession_mm']: value,
        });
        const following =
            PROBING_SITE_ORDER[PROBING_SITE_ORDER.indexOf(activeSite) + 1];

        if (following !== undefined) {
            setActiveSite(following);
        } else if (tab === 'depth') {
            setTab('recession');
            setActiveSite(FIRST_SITE);
        }
    }

    return {
        activeSite,
        setActiveSite,
        tab,
        setTab,
        active,
        rowOf,
        update,
        pick,
    };
}
