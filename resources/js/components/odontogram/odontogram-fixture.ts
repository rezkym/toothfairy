import type {
    OdontogramDraftEntry,
    OdontogramRow,
    StaffOdontogram,
    ToothConditionOption,
} from '@/components/odontogram/odontogram-options';

/** 15 kondisi seed domains/07-odontogram/spec.md §6.7 (id 1..15, urut `sort_order`), simbol/warna kosong [D-12]. */
export const toothConditions: ToothConditionOption[] = [
    ['healthy', 'Sehat/normal'],
    ['caries', 'Karies (berlubang)'],
    ['filling', 'Tambalan'],
    ['temporary_filling', 'Tambalan sementara'],
    ['root_remnant', 'Sisa akar'],
    ['missing', 'Gigi hilang'],
    ['extracted', 'Dicabut (pada kunjungan ini)'],
    ['crown', 'Mahkota/crown'],
    ['bridge', 'Jembatan/bridge'],
    ['root_canal_treatment', 'Perawatan saluran akar'],
    ['denture', 'Gigi tiruan'],
    ['implant', 'Implan'],
    ['unerupted_impacted', 'Belum erupsi/impaksi'],
    ['mobile', 'Goyang'],
    ['fracture', 'Fraktur'],
].map(([code, label], index) => ({
    id: index + 1,
    code,
    label,
    symbol: null,
    color: null,
}));

/** Data contoh fiktif satu entri draf (gigi 36, Karies oklusal). */
export function draftEntry(
    overrides: Partial<OdontogramDraftEntry> = {},
): OdontogramDraftEntry {
    return {
        tooth_number: 36,
        surface: 'occlusal',
        surface_label: 'Oklusal/Insisal',
        tooth_condition_id: 2,
        condition_label: 'Karies (berlubang)',
        note: null,
        recorded_on: null,
        ...overrides,
    };
}

/** Baris props `entries` (StaffOdontogramResource, domains/07-odontogram/backend.md §5, D-178). */
export function odontogramRow(
    overrides: Partial<OdontogramRow> = {},
): OdontogramRow {
    return {
        tooth_number: 36,
        surface: 'occlusal',
        surface_label: 'Oklusal/Insisal',
        tooth_condition_id: 2,
        condition_label: 'Karies (berlubang)',
        note: null,
        ...overrides,
    };
}

/** Props `odontogram` kunjungan (D-178) tanpa entri; dokter (`can.update`). */
export function staffOdontogram(
    overrides: Partial<StaffOdontogram> = {},
): StaffOdontogram {
    return {
        entries: [],
        latest: [],
        conditions: toothConditions,
        surfaces: [
            { value: 'mesial', label: 'Mesial' },
            { value: 'distal', label: 'Distal' },
            { value: 'occlusal', label: 'Oklusal/Insisal' },
            { value: 'buccal', label: 'Bukal/Labial' },
            { value: 'lingual', label: 'Lingual/Palatal' },
        ],
        version: 0,
        can: { update: true },
        ...overrides,
    };
}
