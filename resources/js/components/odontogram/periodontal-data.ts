import type { OdontogramMode } from '@/components/odontogram/odontogram-options';
import type {
    PeriodontalChart,
    PeriodontalSites,
} from '@/components/odontogram/periodontal-path';
import { toothInfo } from '@/components/odontogram/tooth-anatomy';

/** Situs probing (`PeriodontalSite` disto/tengah/mesio × bukal/lingual-palatal. */
export type PeriodontalSiteValue =
    | 'disto_buccal'
    | 'mid_buccal'
    | 'mesio_buccal'
    | 'disto_lingual'
    | 'mid_lingual'
    | 'mesio_lingual';

export type PeriodontalFlag = 'bleeding' | 'plaque' | 'pus' | 'tartar';

/** Satu baris `odontogram_detail.periodontal.measurements` (OdontogramDetailResource). */
export type PeriodontalMeasurement = {
    tooth_number: number;
    site: PeriodontalSiteValue;
    /** 0–12 mm; `limits.probing_depth_over` (13) = ">12"; null = belum diukur. */
    probing_depth_mm: number | null;
    /** Positif = resesi (tepi gusi di apikal CEJ); negatif = tepi gusi di koronal CEJ; null = belum diukur. */
    recession_mm: number | null;
} & Record<PeriodontalFlag, boolean>;

export type PeriodontalSiteOption = {
    value: PeriodontalSiteValue;
    label_upper: string;
    label_lower: string;
};

export type PeriodontalLimits = {
    probing_depth_max: number;
    probing_depth_over: number;
    recession_min: number;
    recession_max: number;
};

export type AdditionalSurfaceOption = {
    value: string;
    label: string;
    anterior_only: boolean;
};

/** Props `odontogram_detail` halaman kunjungan (petugas) dan portal pasien (bila odontogram terlihat). */
export type OdontogramDetail = {
    additional_surfaces: AdditionalSurfaceOption[];
    periodontal: {
        sites: PeriodontalSiteOption[];
        measurements: PeriodontalMeasurement[];
        limits: PeriodontalLimits;
        can: { update: boolean };
        /** Versi per gigi, hanya bagi yang boleh menyimpan; gigi yang tidak tercantum berversi 0. */
        versions?: { tooth_number: number; version: number }[];
    };
};

/** Urutan isi otomatis di panel probing, sama dengan susunan kartu (baris palatal/lingual di atas). */
export const PROBING_SITE_ORDER: PeriodontalSiteValue[] = [
    'disto_lingual',
    'mid_lingual',
    'mesio_lingual',
    'disto_buccal',
    'mid_buccal',
    'mesio_buccal',
];

export const PERIODONTAL_FLAGS: { key: PeriodontalFlag; label: string }[] = [
    { key: 'bleeding', label: 'Perdarahan' },
    { key: 'plaque', label: 'Plak' },
    { key: 'pus', label: 'Pus' },
    { key: 'tartar', label: 'Karang gigi' },
];

const SIDE_SITES = {
    buccal: ['disto_buccal', 'mid_buccal', 'mesio_buccal'],
    lingual: ['disto_lingual', 'mid_lingual', 'mesio_lingual'],
} as const satisfies Record<string, PeriodontalSiteValue[]>;

export function siteLabel(option: PeriodontalSiteOption, tooth: number) {
    return toothInfo(tooth).jaw === 'upper'
        ? option.label_upper
        : option.label_lower;
}

/** Ukuran kosong satu situs (belum diukur). */
export function emptySite(
    tooth: number,
    site: PeriodontalSiteValue,
): PeriodontalMeasurement {
    return {
        tooth_number: tooth,
        site,
        probing_depth_mm: null,
        recession_mm: null,
        bleeding: false,
        plaque: false,
        pus: false,
        tartar: false,
    };
}

export function hasValue(measurement: PeriodontalMeasurement): boolean {
    return (
        measurement.probing_depth_mm !== null ||
        measurement.recession_mm !== null ||
        PERIODONTAL_FLAGS.some(({ key }) => measurement[key])
    );
}

/** Teks kedalaman poket: nilai lebih dari batas skala tampil ">12". */
export function depthText(value: number | null, limits: PeriodontalLimits) {
    if (value === null) {
        return '–';
    }

    return value >= limits.probing_depth_over
        ? `>${limits.probing_depth_max}`
        : String(value);
}

/**
 * teks angka kedalaman poket di gambar gigi per sisi, urutan [distal, tengah, mesial]; situs belum diukur =
 * `null` (tanpa angka, bukan "0").
 */
export function sideDepthTexts(
    measurements: PeriodontalMeasurement[],
    limits: PeriodontalLimits,
): Record<'buccal' | 'lingual', (string | null)[]> {
    const texts = (sites: readonly PeriodontalSiteValue[]) =>
        sites.map((site) => {
            const value =
                measurements.find((row) => row.site === site)
                    ?.probing_depth_mm ?? null;

            return value === null ? null : depthText(value, limits);
        });

    return {
        buccal: texts(SIDE_SITES.buccal),
        lingual: texts(SIDE_SITES.lingual),
    };
}

export function recessionText(value: number | null) {
    return value === null ? '–' : String(value);
}

/**
 * Bentuk grafik dari baris data: per gigi, kedalaman poket dan resesi per sisi dalam urutan [distal, tengah, mesial] (mm).
 * Sisi tanpa kedalaman poket dilewati sehingga grafik hanya menampilkan garis gusi normal.
 */
export function periodontalChart(
    measurements: PeriodontalMeasurement[],
): PeriodontalChart {
    const chart: PeriodontalChart = {};

    for (const tooth of new Set(measurements.map((row) => row.tooth_number))) {
        const rows = measurements.filter((row) => row.tooth_number === tooth);
        const sites: PeriodontalSites = {};
        const recession: NonNullable<PeriodontalSites['recession']> = {};

        for (const side of ['buccal', 'lingual'] as const) {
            const values = SIDE_SITES[side].map((site) =>
                rows.find((row) => row.site === site),
            );

            if (values.some((row) => row?.probing_depth_mm != null)) {
                sites[side] = values.map((row) => row?.probing_depth_mm ?? 0);
                recession[side] = values.map((row) => row?.recession_mm ?? 0);
            }
        }

        if (sites.buccal !== undefined || sites.lingual !== undefined) {
            chart[tooth] = { ...sites, recession };
        }
    }

    return chart;
}

/**
 * Titik plak/perdarahan/pus satu gigi untuk baris di bawah grafik: [distal, tengah, mesial], gabungan sisi bukal dan
 * lingual (grafik hanya menggambar tampak bukal).
 */
export function toothFlags(
    measurements: PeriodontalMeasurement[],
    tooth: number,
    flag: PeriodontalFlag,
): [boolean, boolean, boolean] {
    const rows = measurements.filter((row) => row.tooth_number === tooth);
    const at = (index: number) =>
        rows.some(
            (row) =>
                row[flag] &&
                (row.site === SIDE_SITES.buccal[index] ||
                    row.site === SIDE_SITES.lingual[index]),
        );

    return [at(0), at(1), at(2)];
}

/** Urutan klinis probing: 18→11, 21→28, 38→31, 41→48 (susu: 55→51, 61→65, 75→71, 81→85). */
export function clinicalToothOrder(mode: OdontogramMode): number[] {
    const quadrant = (q: number, count: number, descending: boolean) => {
        const teeth = Array.from(
            { length: count },
            (_, index) => q * 10 + index + 1,
        );

        return descending ? teeth.reverse() : teeth;
    };
    const set = (offset: number, count: number) => [
        ...quadrant(1 + offset, count, true),
        ...quadrant(2 + offset, count, false),
        ...quadrant(3 + offset, count, true),
        ...quadrant(4 + offset, count, false),
    ];

    if (mode === 'primary') {
        return set(4, 5);
    }

    return mode === 'mixed' ? [...set(0, 8), ...set(4, 5)] : set(0, 8);
}
