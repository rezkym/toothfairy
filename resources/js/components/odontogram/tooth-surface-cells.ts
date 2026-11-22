import { toothInfo } from '@/components/odontogram/tooth-anatomy';
import type { SurfaceKey } from '@/components/odontogram/tooth-anatomy';
import { surfaceSides } from '@/components/odontogram/tooth-surface-picker';
import type { AdditionalSurfaceOption } from '@/components/odontogram/periodontal-data';

/** Permukaan tambahan (akar, servikal, kelas 4): hanya ditawarkan bila server mengirimnya (`additional_surfaces`). */
const ADDITIONAL_SURFACES: SurfaceKey[] = [
    'root',
    'cervical_buccal',
    'cervical_lingual',
    'class_four_mesial',
    'class_four_distal',
];

export type SurfaceCell = { surface: SurfaceKey; cell: string };

/**
 * Kotak permukaan per sel grid (urutan = urutan muncul). Mesial/distal mengikuti sisi gigi di layar; permukaan tambahan
 * hanya bila ditawarkan server dan, untuk kelas 4, hanya gigi anterior.
 */
export function surfaceCells(
    tooth: number,
    additional: AdditionalSurfaceOption[],
): SurfaceCell[] {
    const [left, right] = surfaceSides(tooth);
    const anterior = toothInfo(tooth).anterior;
    const offered = (surface: SurfaceKey) =>
        !ADDITIONAL_SURFACES.includes(surface) ||
        additional.some(
            (item) =>
                item.value === surface && (anterior || !item.anterior_only),
        );
    const classFour: [SurfaceKey, SurfaceKey] =
        left === 'mesial'
            ? ['class_four_mesial', 'class_four_distal']
            : ['class_four_distal', 'class_four_mesial'];

    const cells: SurfaceCell[] = [
        { surface: 'root', cell: 'odo-cell-rt' },
        { surface: 'cervical_buccal', cell: 'odo-cell-cb' },
        { surface: 'buccal', cell: 'odo-cell-sb' },
        { surface: left, cell: 'odo-cell-sl' },
        { surface: 'occlusal', cell: 'odo-cell-so' },
        { surface: right, cell: 'odo-cell-sr' },
        { surface: 'lingual', cell: 'odo-cell-sg' },
        { surface: 'cervical_lingual', cell: 'odo-cell-cl' },
        { surface: classFour[0], cell: 'odo-cell-k1' },
        { surface: classFour[1], cell: 'odo-cell-k2' },
    ];

    return cells.filter(({ surface }) => offered(surface));
}
