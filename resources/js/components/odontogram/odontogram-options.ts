import { SURFACE_KEYS, toothInfo } from '@/components/odontogram/tooth-anatomy';

/** Baris `entries` props `odontogram` (StaffOdontogramResource, domains/07-odontogram/backend.md §5, D-178). */
export type OdontogramRow = {
    tooth_number: number;
    surface: string | null;
    surface_label: string;
    tooth_condition_id: number;
    condition_label: string;
    note: string | null;
};

/** Baris `latest`: kondisi terakhir dari kunjungan sebelumnya; `recorded_on` = ISO UTC kunjungan sumber (D-178). */
export type OdontogramLatestRow = OdontogramRow & { recorded_on: string };

/** Kondisi aktif (`tooth_conditions`, domains/07-odontogram/spec.md §6.7); simbol/warna diisi klinik, boleh null [D-12]. */
export type ToothConditionOption = {
    id: number;
    code: string;
    label: string;
    symbol: string | null;
    color: string | null;
};

/** Permukaan `ToothSurface` + label (domains/07-odontogram/spec.md §6.3). */
export type ToothSurfaceOption = { value: string; label: string };

/** Props `odontogram` halaman `staff/visits/show` (D-178). */
export type StaffOdontogram = {
    entries: OdontogramRow[];
    latest: OdontogramLatestRow[];
    conditions: ToothConditionOption[];
    surfaces: ToothSurfaceOption[];
    /** `visits.odontogram_version`; dikirim balik sebagai `base_version`. */
    version: number;
    can: { update: boolean };
};

/** Entri draf di layar; `recorded_on` terisi bila entri berasal dari kondisi terakhir (titik awal, D-180 c). */
export type OdontogramDraftEntry = OdontogramRow & {
    recorded_on: string | null;
};

/** Satu entri body PUT `entries` / `proposed_values.odontogram` (D-178). */
export type OdontogramPayloadEntry = {
    tooth_number: number;
    surface: string | null;
    tooth_condition_id: number;
    note: string | null;
};

/** Entri diff permintaan perubahan (`odontogram.before/after`, D-178), tanpa `tooth_condition_id`. */
export type OdontogramDiffEntry = {
    tooth_number: number;
    surface: string | null;
    surface_label: string;
    condition_label: string;
    note: string | null;
};

export type OdontogramMode = 'permanent' | 'primary' | 'mixed';

/** Pengalih "Jenis gigi" [PRD ODONTO-01, domains/07-odontogram/ui.md §2.3]. */
export const ODONTOGRAM_MODES: { value: OdontogramMode; label: string }[] = [
    { value: 'permanent', label: 'Permanen' },
    { value: 'primary', label: 'Susu' },
    { value: 'mixed', label: 'Campuran' },
];

/** Label `surface = null` (domains/07-odontogram/spec.md §6.3, D-178). */
export const WHOLE_TOOTH_LABEL = 'Seluruh gigi';

/**
 * Singkatan kondisi per `code` (keputusan user D-180 b; domains/07-odontogram/spec.md §6.7): tampil di grafik selama `symbol` klinik kosong.
 */
export const CONDITION_ABBREVIATIONS: Record<string, string> = {
    healthy: 'SOU',
    caries: 'CAR',
    filling: 'TMB',
    temporary_filling: 'TMS',
    root_remnant: 'RRX',
    missing: 'MIS',
    extracted: 'CBT',
    crown: 'MKT',
    bridge: 'JBT',
    root_canal_treatment: 'PSA',
    denture: 'GTR',
    implant: 'IMP',
    unerupted_impacted: 'UNE',
    mobile: 'GYG',
    fracture: 'FRK',
};

/** Simbol klinik → singkatan per `code` → tiga huruf awal label (code baru/kondisi nonaktif tanpa code). */
export function conditionAbbreviation(condition: {
    code?: string | null;
    label: string;
    symbol?: string | null;
}): string {
    if (condition.symbol) {
        return condition.symbol;
    }

    const known =
        condition.code === null || condition.code === undefined
            ? undefined
            : CONDITION_ABBREVIATIONS[condition.code];

    return known ?? condition.label.slice(0, 3).toUpperCase();
}

/** Singkatan untuk entri: kondisi aktif lewat `conditions`, nonaktif dari label entri. */
export function entryAbbreviation(
    entry: Pick<OdontogramRow, 'tooth_condition_id' | 'condition_label'>,
    conditions: ToothConditionOption[],
): string {
    const condition = conditions.find(
        (item) => item.id === entry.tooth_condition_id,
    );

    return conditionAbbreviation(
        condition ?? { code: null, label: entry.condition_label },
    );
}

export function isInactiveCondition(
    entry: Pick<OdontogramRow, 'tooth_condition_id'>,
    conditions: ToothConditionOption[],
): boolean {
    return !conditions.some((item) => item.id === entry.tooth_condition_id);
}

export type OdontogramQuadrant = { label: string; teeth: number[] };

export type OdontogramJawRow = {
    jaw: 'upper' | 'lower';
    quadrants: [OdontogramQuadrant, OdontogramQuadrant];
};

const range = (from: number, to: number): number[] => {
    const step = from <= to ? 1 : -1;

    return Array.from(
        { length: Math.abs(to - from) + 1 },
        (_, index) => from + index * step,
    );
};

const row = (
    jaw: 'upper' | 'lower',
    right: [number, number],
    left: [number, number],
): OdontogramJawRow => {
    const side = jaw === 'upper' ? 'atas' : 'bawah';

    return {
        jaw,
        quadrants: [
            { label: `Rahang ${side} kanan`, teeth: range(...right) },
            { label: `Rahang ${side} kiri`, teeth: range(...left) },
        ],
    };
};

const PERMANENT_UPPER = row('upper', [18, 11], [21, 28]);
const PERMANENT_LOWER = row('lower', [48, 41], [31, 38]);
const PRIMARY_UPPER = row('upper', [55, 51], [61, 65]);
const PRIMARY_LOWER = row('lower', [85, 81], [71, 75]);

/**
 * Baris grafik FDI per mode (domains/07-odontogram/ui.md §2.4, D-180 a): Permanen/Susu dua baris empat kuadran; Campuran empat baris —
 * permanen atas, susu atas, susu bawah, permanen bawah.
 */
export function odontogramLayout(mode: OdontogramMode): OdontogramJawRow[] {
    if (mode === 'primary') {
        return [PRIMARY_UPPER, PRIMARY_LOWER];
    }

    if (mode === 'mixed') {
        return [PERMANENT_UPPER, PRIMARY_UPPER, PRIMARY_LOWER, PERMANENT_LOWER];
    }

    return [PERMANENT_UPPER, PERMANENT_LOWER];
}

/** Nomor gigi mode aktif dalam urutan nomor FDI (11→18, 21→28, …), dasar skala nomor di layar detail. */
export function odontogramTeeth(mode: OdontogramMode): number[] {
    return odontogramLayout(mode)
        .flatMap((row) => row.quadrants.flatMap((quadrant) => quadrant.teeth))
        .sort((a, b) => a - b);
}

/** Mode awal dari data (D-180 a): susu dan permanen → Campuran; hanya susu → Susu; selain itu Permanen. */
export function initialOdontogramMode(teeth: number[]): OdontogramMode {
    const primary = teeth.some((tooth) => toothInfo(tooth).primary);
    const permanent = teeth.some((tooth) => !toothInfo(tooth).primary);

    if (primary && permanent) {
        return 'mixed';
    }

    return primary ? 'primary' : 'permanent';
}

/** aria-label tombol gigi (domains/07-odontogram/ui.md §3.2): "Gigi 36, Karies (berlubang), permukaan oklusal/insisal; Tambalan, seluruh gigi". */
export function toothAriaLabel(
    tooth: number,
    entries: Pick<
        OdontogramRow,
        'surface' | 'surface_label' | 'condition_label'
    >[],
): string {
    if (entries.length === 0) {
        return `Gigi ${tooth}, belum ada kondisi`;
    }

    const parts = entries.map((entry) => {
        const where =
            entry.surface === null
                ? 'seluruh gigi'
                : `permukaan ${entry.surface_label.toLowerCase()}`;

        return `${entry.condition_label}, ${where}`;
    });

    return `Gigi ${tooth}, ${parts.join('; ')}`;
}

/** Teks lengkap gigi saat hover/fokus (keputusan user D-180 b): "kondisi · permukaan" per entri. */
export function toothDetailLines(
    entries: Pick<OdontogramRow, 'surface_label' | 'condition_label'>[],
): string[] {
    return entries.length === 0
        ? ['Belum ada kondisi']
        : entries.map(
              (entry) => `${entry.condition_label} · ${entry.surface_label}`,
          );
}

/** Batas panjang catatan entri (kolom `note`, D-178). */
export const NOTE_MAX_LENGTH = 255;

/** Peringkat permukaan: seluruh gigi dulu, lalu urutan kanonik `SURFACE_KEYS` (D-178 dan permukaan tambahan). */
function compareEntries(
    a: Pick<OdontogramRow, 'tooth_number' | 'surface'>,
    b: Pick<OdontogramRow, 'tooth_number' | 'surface'>,
): number {
    const keys: readonly string[] = SURFACE_KEYS;
    const rank = (surface: string | null) =>
        surface === null ? -1 : keys.indexOf(surface);

    return a.tooth_number - b.tooth_number || rank(a.surface) - rank(b.surface);
}

export function sortEntries<
    T extends Pick<OdontogramRow, 'tooth_number' | 'surface'>,
>(entries: T[]): T[] {
    return [...entries].sort(compareEntries);
}

/** Body server (urutan kanonik; catatan kosong = null). */
export function toPayload(
    entries: OdontogramDraftEntry[],
): OdontogramPayloadEntry[] {
    return sortEntries(entries).map((entry) => ({
        tooth_number: entry.tooth_number,
        surface: entry.surface,
        tooth_condition_id: entry.tooth_condition_id,
        note: entry.note === null || entry.note === '' ? null : entry.note,
    }));
}

/** Himpunan sama (urutan diabaikan) — dasar status draf dan "tidak ada perubahan". */
export function sameEntries(
    a: OdontogramDraftEntry[],
    b: OdontogramDraftEntry[],
): boolean {
    return JSON.stringify(toPayload(a)) === JSON.stringify(toPayload(b));
}

const diffKey = (entry: OdontogramDiffEntry): string =>
    JSON.stringify([
        entry.tooth_number,
        entry.surface,
        entry.condition_label,
        entry.note,
    ]);

/** Diff sheet permintaan perubahan (D-180 g): hanya baris berbeda; baris identik dihitung `unchanged`. */
export function odontogramDiff(
    before: OdontogramDiffEntry[],
    after: OdontogramDiffEntry[],
): {
    before: OdontogramDiffEntry[];
    after: OdontogramDiffEntry[];
    unchanged: number;
} {
    const afterKeys = new Set(after.map(diffKey));
    const beforeKeys = new Set(before.map(diffKey));

    return {
        before: before.filter((entry) => !afterKeys.has(diffKey(entry))),
        after: after.filter((entry) => !beforeKeys.has(diffKey(entry))),
        unchanged: before.filter((entry) => afterKeys.has(diffKey(entry)))
            .length,
    };
}

/** data-test baris entri: `{prefix}-{gigi}-{permukaan|whole}`. */
export function entryTestId(
    prefix: string,
    entry: Pick<OdontogramRow, 'tooth_number' | 'surface'>,
): string {
    return `${prefix}-${entry.tooth_number}-${entry.surface ?? 'whole'}`;
}
