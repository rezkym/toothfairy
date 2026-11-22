import { DETAIL_SCALE_STEP_MM } from '@/components/odontogram/tooth-detail-lines';

/** Unsur garis layar detail; sama dengan atribut `data-line` di `ToothArt`. */
export type DetailLine = 'gum' | 'bone' | 'band' | 'scale';

export type PeriodontalSide = 'buccal' | 'lingual';

export type GuideItem = {
    line: DetailLine;
    /** Nama aksesibel butir (warna + arti). */
    name: string;
    /** Awalan warna yang ditulis bila kolom lebar. */
    prefix: string;
    title: string;
    /** Label pendek untuk legenda ringkas satu baris saat memilih kategori/permukaan (desktop). */
    short: string;
    description: string;
    /** Unsur hanya tampil bila sudah ada data periodontal (gigi tanpa data tidak punya garis/area biru). */
    pending: boolean;
};

const SCALE_STEP = DETAIL_SCALE_STEP_MM.toLocaleString('id-ID');
/** Spasi tak terpisah: "2 mm" tidak pecah baris di legenda sempit. */
const NO_BREAK_SPACE = ' ';

const AWAITING_EXAM = 'Tampil setelah pemeriksaan periodontal';

const NO_DATA_STATUS =
    'Belum diukur — garis biru dan area biru muncul setelah pemeriksaan periodontal';

/** Arti tiap unsur: `detailGumPath` (merah), `detailBonePath` (biru), area biru kedalaman poket, skala mm. */
export function guideItems(hasData: boolean): GuideItem[] {
    return [
        {
            line: 'gum',
            name: 'Garis merah: Batas gusi',
            prefix: 'Garis merah — ',
            title: 'Batas gusi',
            short: 'Gusi',
            description: 'Tepi gusi; bergeser bila ada resesi',
            pending: false,
        },
        {
            line: 'bone',
            name: 'Garis biru: Dasar poket',
            prefix: 'Garis biru — ',
            title: 'Dasar poket',
            short: 'Dasar poket',
            description: hasData
                ? 'Batas gusi + kedalaman poket'
                : AWAITING_EXAM,
            pending: !hasData,
        },
        {
            line: 'band',
            name: 'Area biru: Kedalaman poket',
            prefix: 'Area biru — ',
            title: 'Kedalaman poket',
            short: 'Kedalaman',
            description: hasData
                ? 'Angka = kedalaman per titik (mm)'
                : AWAITING_EXAM,
            pending: !hasData,
        },
        {
            line: 'scale',
            name: `Garis putus-putus = ${SCALE_STEP} mm`,
            prefix: '',
            title: `Garis putus-putus = ${SCALE_STEP}${NO_BREAK_SPACE}mm`,
            short: `${SCALE_STEP}${NO_BREAK_SPACE}mm`,
            description: 'Angka = mm dari leher gigi ke arah akar',
            pending: false,
        },
    ];
}

const DETAIL_LINES: readonly string[] = ['gum', 'bone', 'band', 'scale'];

/** Unsur garis dari daerah klik `data-line-hit` terdekat; null bila target bukan garis. */
export function hitLine(target: EventTarget): DetailLine | null {
    const value =
        target instanceof Element
            ? target.closest('[data-line-hit]')?.getAttribute('data-line-hit')
            : null;

    return DETAIL_LINES.includes(value ?? '') ? (value as DetailLine) : null;
}

/** Status data periodontal yang jujur; `context` = keterangan tambahan untuk pembaca layar. */
export function dataStatus(
    measuredSides: PeriodontalSide[],
    sideLabels: Record<PeriodontalSide, string>,
): { text: string; context: string } {
    if (measuredSides.length === 0) {
        return { text: NO_DATA_STATUS, context: '' };
    }

    if (measuredSides.length === 2) {
        return { text: 'Data dari pemeriksaan kunjungan ini', context: '' };
    }

    const missing = measuredSides[0] === 'buccal' ? 'lingual' : 'buccal';

    return {
        text: `${sideLabels[missing]} belum diukur — garis biru dan area biru sisi ini muncul setelah pemeriksaan periodontal`,
        context: `${sideLabels[measuredSides[0]]} sudah diukur pada kunjungan ini. `,
    };
}
