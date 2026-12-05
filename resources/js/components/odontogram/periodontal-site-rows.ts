import {
    emptySite,
    PERIODONTAL_FLAGS,
    PROBING_SITE_ORDER,
    siteLabel,
} from '@/components/odontogram/periodontal-data';
import type {
    OdontogramDetail,
    PeriodontalMeasurement,
    PeriodontalSiteValue,
} from '@/components/odontogram/periodontal-data';

export type SiteRow = {
    site: PeriodontalSiteValue;
    /** Baris ukuran situs; situs tanpa baris = belum diukur (`emptySite`). */
    row: PeriodontalMeasurement;
    label: string;
};

/** Penanda yang aktif pada satu situs, dalam urutan `PERIODONTAL_FLAGS`. */
export function activeFlags(row: PeriodontalMeasurement) {
    return PERIODONTAL_FLAGS.filter(({ key }) => row[key]);
}

/** Label situs untuk gigi ini (atas/bawah menentukan "palatal" atau "lingual"); nilai enum bila opsi tidak ada. */
export function siteLabelFor(
    detail: OdontogramDetail,
    site: PeriodontalSiteValue,
    tooth: number,
): string {
    const option = detail.periodontal.sites.find((item) => item.value === site);

    return option === undefined ? site : siteLabel(option, tooth);
}

/** Enam situs gigi ini dalam urutan probing, lengkap dengan baris ukuran dan label. */
export function siteRows(
    detail: OdontogramDetail,
    measurements: PeriodontalMeasurement[],
    tooth: number,
): SiteRow[] {
    return PROBING_SITE_ORDER.map((site) => ({
        site,
        row:
            measurements.find((item) => item.site === site) ??
            emptySite(tooth, site),
        label: siteLabelFor(detail, site, tooth),
    }));
}
