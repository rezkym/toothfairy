import { isValidConditionColor } from '@/components/admin/tooth-condition-color';
import {
    entryAbbreviation,
    sortEntries,
} from '@/components/odontogram/odontogram-options';
import type {
    OdontogramDraftEntry,
    ToothConditionOption,
} from '@/components/odontogram/odontogram-options';
import {
    SURFACE_KEYS,
    type SurfaceKey,
} from '@/components/odontogram/tooth-anatomy';
import type {
    ToothMark,
    ToothPresence,
} from '@/components/odontogram/tooth-art';

/** Warna tanda di gambar gigi: warna klinik (`#RRGGBB`, D-228) atau, bila kosong, warna aksi token sebagai tanda "ada kondisi". */
export function conditionColor(
    conditionId: number,
    conditions: ToothConditionOption[],
): string {
    const color = conditions.find((item) => item.id === conditionId)?.color;

    return color && isValidConditionColor(color) ? color : 'var(--primary)';
}

/** Kode kondisi master yang mengubah gambar gigi (bukan sekadar warna daerah). */
const ABSENT_CODES = ['missing', 'extracted'];
const ROOT_REMNANT_CODE = 'root_remnant';
const ROOT_CANAL_CODE = 'root_canal_treatment';

function conditionCode(
    conditionId: number,
    conditions: ToothConditionOption[],
): string | null {
    return conditions.find((item) => item.id === conditionId)?.code ?? null;
}

export const asSurface = (value: string | null): SurfaceKey | null =>
    SURFACE_KEYS.find((surface) => surface === value) ?? null;

/**
 * Tanda gambar dari entri: gigi hilang/dicabut (seluruh gigi) = gigi transparan; sisa akar = hanya akar (mahkota sangat
 * pudar); perawatan saluran akar = garis kanal di dalam akar; selain itu daerah permukaan (atau seluruh mahkota) diwarnai.
 */
export function toothMarks(
    entries: OdontogramDraftEntry[],
    conditions: ToothConditionOption[],
): { marks: ToothMark[]; presence: ToothPresence; canal: string | null } {
    let presence: ToothPresence = 'present';
    let canal: string | null = null;
    const marks: ToothMark[] = [];

    for (const entry of sortEntries(entries)) {
        const code = conditionCode(entry.tooth_condition_id, conditions);

        if (
            entry.surface === null &&
            code !== null &&
            ABSENT_CODES.includes(code)
        ) {
            presence = 'absent';
            continue;
        }

        if (entry.surface === null && code === ROOT_REMNANT_CODE) {
            presence = 'remnant';
            continue;
        }

        // Perawatan saluran akar = penanda kanal di dalam akar, bukan warna mahkota/permukaan.
        if (code === ROOT_CANAL_CODE) {
            canal ??= conditionColor(entry.tooth_condition_id, conditions);
            continue;
        }

        marks.push({
            key: `${entry.surface ?? 'whole'}-${entry.tooth_condition_id}`,
            surface: asSurface(entry.surface),
            color: conditionColor(entry.tooth_condition_id, conditions),
            tone: 'recorded',
        });
    }

    return { marks, presence, canal };
}

/** Singkatan unik untuk satu gigi (seluruh gigi didahulukan, D-180 b). */
export function toothAbbreviations(
    entries: OdontogramDraftEntry[],
    conditions: ToothConditionOption[],
): string[] {
    return [
        ...new Set(
            sortEntries(entries).map((entry) =>
                entryAbbreviation(entry, conditions),
            ),
        ),
    ];
}

/**
 * Kelompok kartu kondisi hanya mengelompokkan
 * kondisi master klinik per `code`; kondisi tanpa kelompok dikenal masuk "Lainnya". Tidak menambah kondisi.
 */
const CONDITION_GROUPS: {
    key: string;
    label: string;
    codes: string[];
}[] = [
    {
        key: 'missing',
        label: 'Hilang atau dicabut',
        codes: ['missing', 'extracted'],
    },
    {
        key: 'pathology',
        label: 'Patologi',
        codes: [
            'caries',
            'fracture',
            'root_remnant',
            'mobile',
            'unerupted_impacted',
        ],
    },
    {
        key: 'restoration',
        label: 'Restorasi',
        codes: [
            'filling',
            'temporary_filling',
            'crown',
            'bridge',
            'root_canal_treatment',
            'implant',
            'denture',
        ],
    },
    { key: 'healthy', label: 'Sehat', codes: ['healthy'] },
];

export function groupConditions(
    conditions: ToothConditionOption[],
): { key: string; label: string; items: ToothConditionOption[] }[] {
    const known = new Set(CONDITION_GROUPS.flatMap((group) => group.codes));
    const groups = CONDITION_GROUPS.map((group) => ({
        key: group.key,
        label: group.label,
        items: conditions.filter((condition) =>
            group.codes.includes(condition.code),
        ),
    }));

    groups.push({
        key: 'other',
        label: 'Lainnya',
        items: conditions.filter((condition) => !known.has(condition.code)),
    });

    return groups.filter((group) => group.items.length > 0);
}
