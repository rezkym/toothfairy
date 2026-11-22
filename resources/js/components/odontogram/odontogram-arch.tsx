import { useLayoutEffect, useRef, useState } from 'react';
import type { CSSProperties, KeyboardEvent } from 'react';

import {
    ARCH_STACK_GAP_MM,
    archColumnMm,
    archRowWidthMm,
    ArchGumLines,
} from '@/components/odontogram/arch-gum-lines';
import {
    conditionColor,
    toothAbbreviations,
    toothMarks,
} from '@/components/odontogram/odontogram-marks';
import {
    isInactiveCondition,
    odontogramLayout,
    sortEntries,
    toothAriaLabel,
    toothDetailLines,
} from '@/components/odontogram/odontogram-options';
import type {
    OdontogramDraftEntry,
    OdontogramMode,
    OdontogramQuadrant,
    ToothConditionOption,
} from '@/components/odontogram/odontogram-options';
import { toothFlags } from '@/components/odontogram/periodontal-data';
import type {
    PeriodontalFlag,
    PeriodontalMeasurement,
} from '@/components/odontogram/periodontal-data';
import type { PeriodontalChart } from '@/components/odontogram/periodontal-path';
import { toothFrameMm, toothInfo } from '@/components/odontogram/tooth-anatomy';
import { ToothArt } from '@/components/odontogram/tooth-art';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';

/**
 * Jarak antarbaris rahang (mm) dan tinggi tetap untuk nomor gigi serta chip di luar gambar (px).
 */
const ROW_GAP_MM = 1.4;
const ROW_FIXED_PX = 16 + 20;
/**
 * Batas ukuran gigi (px per mm) agar grafik tetap terbaca dan muat di dalam kartu.
 */
const MIN_MM = 3.2;
const MAX_MM = 8;
/** Porsi lebar baris terlebar yang diisi gigi; sisanya dibagi rata menjadi jarak antargigi. */
const FILL = 0.86;
/** Panel probing berbagi ruang: grafik memakai hampir seluruh sisa lebar agar gigi tetap terbaca. */
const FILL_FOCUS = 0.96;
/** Ponsel: ukuran tetap, bingkai bergulir horizontal (ODONTO-08). */
const MOBILE_MM = 5;
const MOBILE_GAP_MM = 2.4;
const INNER_PAD_PX = 32;
/** Ruang kiri untuk keterangan baris titik (Plak/Perdarahan/Pus, 12px) dan label baris Campuran, px (= `pl-24`). */
const FLAG_LEGEND_PX = 96;

export type ArchJaw = 'upper' | 'both' | 'lower';

/** Lapisan grafik: Dental = kondisi saja; Perio = garis, area, dan titik periodontal saja; Semua. */
export type ArchLayer = 'all' | 'dental' | 'perio';

/** Baris titik di bawah grafik, warna dari token status. */
const FLAG_ROWS: {
    flag: PeriodontalFlag;
    label: string;
    color: string;
}[] = [
    { flag: 'plaque', label: 'Plak', color: 'bg-info-solid' },
    { flag: 'bleeding', label: 'Perdarahan', color: 'bg-danger-solid' },
    { flag: 'pus', label: 'Pus', color: 'bg-warning-solid' },
];

/** Tinggi tiga baris titik (px) per baris rahang: tiap baris 12px (titik 6px) + jarak ke nomor. */
const FLAG_ROWS_PX = 40;

const rowQuadrants = (row: { quadrants: { teeth: number[] }[] }) =>
    row.quadrants.map((quadrant) => quadrant.teeth);

const isPrimaryRow = (row: { quadrants: { teeth: number[] }[] }) =>
    toothInfo(row.quadrants[0].teeth[0]).primary;

/** Ukuran baris yang tampil: lebar baris terlebar (mm), tinggi semua baris (mm), bagian tinggi tetap (px). */
function archUnits(
    rows: { quadrants: { teeth: number[] }[] }[],
    flagRows: boolean,
) {
    const widthMm = Math.max(
        ...rows.map((row) => archRowWidthMm(rowQuadrants(row))),
    );
    const heightMm =
        rows.reduce((sum, row) => {
            const frame = toothFrameMm(isPrimaryRow(row));

            return sum + frame.profile + ARCH_STACK_GAP_MM + frame.occlusal;
        }, 0) +
        ROW_GAP_MM * (rows.length - 1);

    return {
        widthMm,
        heightMm,
        // + bantalan atas-bawah 16px dan selisih pembulatan baris ±8px.
        fixedPx:
            rows.length * (ROW_FIXED_PX + (flagRows ? FLAG_ROWS_PX : 0)) + 24,
        rowGapMm: ROW_GAP_MM,
    };
}

/**
 * Ruang grafik (px): lebar wadah dan tinggi dari atas grafik sampai bawah layar (agar grafik terlihat tanpa gulir; bila
 * grafik jauh di bawah, minimal 40% tinggi layar). Diukur ulang saat ukuran layar/isi halaman berubah — bukan per frame.
 */
function useArchSpace(dependency: unknown, focused = false) {
    const ref = useRef<HTMLDivElement>(null);
    const [space, setSpace] = useState<{
        width: number;
        height: number;
        mobile: boolean;
    } | null>(null);

    useLayoutEffect(() => {
        const element = ref.current;

        if (element === null) {
            return;
        }

        const measure = () => {
            const top = element.getBoundingClientRect().top + window.scrollY;
            // di samping panel probing, ruang tinggi = tinggi kolom kanvas (setinggi panel), bukan sisa layar.
            const canvas = focused
                ? element.closest<HTMLElement>(
                      '[data-test="odontogram-canvas"]',
                  )
                : null;
            // tinggi sel panel (tetap), bukan tinggi kanvas — kanvas ikut membesar mengikuti grafik sehingga ukuran
            // gigi bisa terus naik dan grafik melampaui panel.
            const cell = canvas?.querySelector<HTMLElement>(
                '[data-odo-probe-cell]',
            );
            const room =
                canvas != null
                    ? cell?.clientHeight || canvas.clientHeight
                    : window.innerHeight - top - 12;
            const next = {
                width: element.clientWidth,
                height: Math.round(Math.max(room, window.innerHeight * 0.4)),
                mobile: window.innerWidth < 768,
            };

            setSpace((previous) =>
                previous !== null &&
                previous.width === next.width &&
                previous.height === next.height &&
                previous.mobile === next.mobile
                    ? previous
                    : next,
            );
        };

        measure();
        window.addEventListener('resize', measure);
        // Isi di atas grafik bisa berubah (peringatan, font dimuat) → ukur ulang.
        const observer =
            typeof ResizeObserver === 'undefined'
                ? null
                : new ResizeObserver(measure);
        observer?.observe(document.body);
        // lebar kolom grafik berubah saat panel probing berbagi ruang → ukur ulang dari wadahnya sendiri.
        observer?.observe(element);

        return () => {
            window.removeEventListener('resize', measure);
            observer?.disconnect();
        };
    }, [dependency, focused]);

    return [ref, space] as const;
}

/**
 * Ukuran gigi (px per mm) dan jarak antargigi per baris (mm): ukuran terutama dari LEBAR (gigi mengisi ±86% baris
 * terlebar), dibatasi tinggi ruang dan batas min/maks; sisa lebar tiap baris dibagi rata menjadi jarak antargigi sehingga
 * semua baris (termasuk baris susu) membentang hampir selebar kartu.
 */
export function archScale(
    rows: { quadrants: { teeth: number[] }[] }[],
    space: { width: number; height: number; mobile: boolean } | null,
    flagRows: boolean,
    focused = false,
) {
    const units = archUnits(rows, flagRows);
    // tanpa penyusutan paksa — Campuran memakai ukuran gigi yang sama dengan Permanen (dihitung dari baris
    // permanen saja); baris susu menambah tinggi dan halaman boleh digulir vertikal (tidak pernah horizontal di desktop).
    const mixed =
        rows.some(isPrimaryRow) && rows.some((row) => !isPrimaryRow(row));
    // Saat probing ukuran mengikuti tinggi kolom panel untuk semua baris yang tampil (maks. dua baris).
    const sizing =
        mixed && !focused
            ? archUnits(
                  rows.filter((row) => !isPrimaryRow(row)),
                  flagRows,
              )
            : units;

    if (space === null || space.width <= 0 || space.mobile) {
        return {
            units,
            mm: space?.mobile ? MOBILE_MM : null,
            // Ponsel (bingkai bergulir): jarak antargigi tetap agar chip kode 12px gigi bersebelahan tidak bertumpuk.
            gaps: rows.map(() => (space?.mobile ? MOBILE_GAP_MM : 0)),
            mixed,
        };
    }

    // Saat probing, keterangan baris titik disembunyikan → ruang kirinya ikut dilepas.
    const inner =
        space.width -
        INNER_PAD_PX -
        ((flagRows || mixed) && !focused ? FLAG_LEGEND_PX : 0);
    const byWidth = (inner * (focused ? FILL_FOCUS : FILL)) / units.widthMm;
    const byHeight = (space.height - sizing.fixedPx) / sizing.heightMm;
    // lebar menang mutlak (desktop tanpa scroll horizontal); batas minimum hanya menahan tinggi — bila layar
    // pendek, halaman boleh digulir vertikal, bukan gigi diperkecil di bawah batas atau grafik dipotong ke samping.
    const mm = Math.min(MAX_MM, byWidth, Math.max(byHeight, MIN_MM));
    const gaps = rows.map((row) => {
        const teeth = row.quadrants.reduce(
            (sum, quadrant) => sum + quadrant.teeth.length,
            0,
        );
        const spare = inner / mm - archRowWidthMm(rowQuadrants(row)) - 0.4;

        return Math.max(0, Math.floor((spare / teeth) * 100) / 100);
    });

    return { units, mm: Math.floor(mm * 100) / 100, gaps, mixed };
}

/**
 * Chip singkatan di dalam tombol: isi teks tombol = singkatan saja (kontrak D-180 b; nomor gigi di luar tombol), kondisi
 * lain diringkas "+N".
 */
function AbbreviationChip({
    labels,
    color,
    warning,
    invalid,
}: {
    labels: string[];
    color: string | null;
    warning: boolean;
    invalid: boolean;
}) {
    if (labels.length === 0) {
        return null;
    }

    // chip 12px di slotnya sendiri (di luar gambar gigi, di sisi akar), agar gambar gigi dan garis gusi tetap terlihat.
    return (
        <span
            className={cn(
                'odo-chip relative z-10 inline-flex h-[18px] items-center gap-0.5 rounded-full border px-1 text-xs leading-4 font-semibold whitespace-nowrap text-foreground tabular-nums shadow-soft',
                invalid
                    ? 'border-danger-solid bg-danger-soft'
                    : warning
                      ? 'border-warning-solid bg-warning-soft'
                      : 'border-glass-border bg-card',
            )}
        >
            {color !== null && (
                <span
                    aria-hidden="true"
                    data-test="tooth-condition-marker"
                    className="size-1.5 shrink-0 rounded-full bg-(--condition-color)"
                    style={{ '--condition-color': color } as CSSProperties}
                />
            )}
            <span>{labels[0]}</span>
            {labels.length > 1 && (
                <span className="-ml-0.5 text-muted-foreground">{`+${labels.length - 1}`}</span>
            )}
        </span>
    );
}

/**
 * Tiga baris titik satu gigi: plak, perdarahan, pus × [distal, tengah, mesial] dalam urutan layar (mesial ke garis
 * tengah). Terisi warna bila tercatat, lingkaran abu-abu bila tidak. Dekoratif; arti dibacakan lewat teks tersembunyi.
 */
function FlagDots({
    tooth,
    measurements,
}: {
    tooth: number;
    measurements: PeriodontalMeasurement[];
}) {
    const mesialLeft = toothInfo(tooth).side === 'left';
    const recorded = FLAG_ROWS.filter(({ flag }) =>
        toothFlags(measurements, tooth, flag).some(Boolean),
    );

    return (
        <span
            data-test={`perio-dots-${tooth}`}
            // titik 6px, jarak 3px, tiap baris 12px — sejajar label 12px di kiri baris rahang.
            className="odo-flag-dots grid"
        >
            {FLAG_ROWS.map(({ flag, color }) => {
                const values = toothFlags(measurements, tooth, flag);

                return (
                    <span
                        key={flag}
                        aria-hidden="true"
                        className="flex h-3 items-center justify-center gap-[3px]"
                    >
                        {(mesialLeft ? [...values].reverse() : values).map(
                            (on, index) => (
                                <span
                                    key={index}
                                    className={cn(
                                        'size-1.5 rounded-full transition-colors duration-500',
                                        on
                                            ? color
                                            : 'shadow-[inset_0_0_0_1px_var(--input)]',
                                    )}
                                />
                            ),
                        )}
                    </span>
                );
            })}
            {recorded.length > 0 && (
                <span className="sr-only">
                    {`Gigi ${tooth}: ${recorded.map((row) => row.label.toLowerCase()).join(', ')} tercatat`}
                </span>
            )}
        </span>
    );
}

function ArchTooth({
    tooth,
    jaw,
    entries,
    conditions,
    tabIndex,
    invalid,
    readOnly,
    hero,
    gapMm,
    layer,
    dimmed,
    measurements,
    buttonRef,
    onOpen,
    onKeyDown,
}: {
    layer: ArchLayer;
    /** Gigi tidak aktif (panel probing) atau tanpa kondisi di lapisan Dental: memudar. */
    dimmed: boolean;
    /** Data periodontal untuk baris titik; undefined = tanpa baris titik. */
    measurements: PeriodontalMeasurement[] | undefined;
    tooth: number;
    jaw: 'upper' | 'lower';
    entries: OdontogramDraftEntry[];
    conditions: ToothConditionOption[];
    tabIndex: number;
    invalid: boolean;
    readOnly: boolean;
    hero: boolean;
    /** Jarak antargigi tambahan (mm) agar baris membentang selebar kartu. */
    gapMm: number;
    buttonRef: (element: HTMLButtonElement | null) => void;
    onOpen: (tooth: number, element: HTMLButtonElement) => void;
    onKeyDown: (event: KeyboardEvent<HTMLButtonElement>) => void;
}) {
    const sorted = sortEntries(entries);
    const filled = sorted.length > 0;
    const warning =
        !readOnly &&
        sorted.some((entry) => isInactiveCondition(entry, conditions));
    const showDental = layer !== 'perio';
    const toothState = toothMarks(sorted, conditions);
    const { presence } = toothState;
    const marks = showDental ? toothState.marks : [];
    const canal = showDental ? toothState.canal : null;
    const labels = showDental ? toothAbbreviations(sorted, conditions) : [];
    const first = sorted[0];
    // Titik warna chip = warna klinik sah saja (D-228); tanpa warna klinik → tanpa titik.
    const firstColor =
        first !== undefined && !isInactiveCondition(first, conditions)
            ? conditionColor(first.tooth_condition_id, conditions)
            : null;
    const chipColor = firstColor?.startsWith('#') ? firstColor : null;
    const flip = jaw === 'lower';
    // nomor gigi 12px dan warna penuh agar terbaca orang tua.
    const number = (
        <span
            data-odo-number
            className={cn(
                'text-xs leading-4 tabular-nums',
                filled
                    ? 'font-semibold text-foreground'
                    : 'text-muted-foreground',
            )}
        >
            {tooth}
        </span>
    );
    const art = [
        <ToothArt
            key="buccal"
            number={tooth}
            view="buccal"
            flipY={flip}
            marks={marks}
            presence={presence}
            canal={canal}
            style={{ width: `calc(var(--odo-mm) * ${archColumnMm(tooth)})` }}
        />,
        <ToothArt
            key="occlusal"
            number={tooth}
            view="occlusal"
            flipY={flip}
            marks={marks}
            presence={presence}
            canal={canal}
            style={{ width: `calc(var(--odo-mm) * ${archColumnMm(tooth)})` }}
        />,
    ];

    const chipSlot = (
        <span
            className={cn(
                'flex h-[18px] items-center justify-center',
                flip ? 'mt-0.5' : 'mb-0.5',
            )}
        >
            <AbbreviationChip
                labels={labels}
                color={chipColor}
                warning={warning}
                invalid={invalid}
            />
        </span>
    );
    const dots = measurements !== undefined && layer !== 'dental' && (
        <FlagDots tooth={tooth} measurements={measurements} />
    );

    return (
        <div
            data-odo-column={tooth}
            className={cn(
                'odo-arch-column relative flex shrink-0 flex-col items-center gap-0.5',
                dimmed && 'odo-tooth-dim',
            )}
            style={{
                width: `calc(var(--odo-mm) * ${archColumnMm(tooth) + gapMm})`,
            }}
        >
            {jaw === 'upper' && dots}
            {jaw === 'upper' && number}
            <Tooltip>
                <TooltipTrigger asChild>
                    <button
                        ref={buttonRef}
                        type="button"
                        data-test={`tooth-${tooth}`}
                        data-filled={filled}
                        data-warning={warning}
                        data-odo-hero={hero || undefined}
                        aria-label={toothAriaLabel(tooth, sorted)}
                        aria-invalid={invalid || undefined}
                        tabIndex={tabIndex}
                        onClick={
                            readOnly
                                ? undefined
                                : (event) => onOpen(tooth, event.currentTarget)
                        }
                        onKeyDown={onKeyDown}
                        className={cn(
                            'odo-tooth group relative flex flex-col items-center rounded-2xl outline-hidden',
                            'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring focus-visible:outline-solid',
                            readOnly ? 'cursor-default' : 'cursor-pointer',
                            invalid && 'odo-tooth-invalid',
                            warning && 'odo-tooth-warning',
                        )}
                    >
                        {/* Slot chip tetap 18px (kosong bila tanpa kondisi) agar gigi satu baris tetap sejajar. */}
                        {!flip && chipSlot}
                        <span className="odo-tooth-stack flex w-full flex-col items-center gap-[calc(var(--odo-mm)*0.6)]">
                            {flip ? [...art].reverse() : art}
                        </span>
                        {flip && chipSlot}
                    </button>
                </TooltipTrigger>
                <TooltipContent side={jaw === 'upper' ? 'top' : 'bottom'}>
                    <p className="font-semibold">Gigi {tooth}</p>
                    {toothDetailLines(sorted).map((line) => (
                        <p key={line}>{line}</p>
                    ))}
                </TooltipContent>
            </Tooltip>
            {jaw === 'lower' && number}
            {jaw === 'lower' && dots}
        </div>
    );
}

/** Keterangan baris titik di kiri baris rahang: teks kecil berwarna, sejajar baris titik. */
function FlagLegend({ jaw }: { jaw: 'upper' | 'lower' }) {
    // label 12px warna teks penuh + titik warna (teks berwarna kuning/biru kecil tidak terbaca).
    return (
        <span
            aria-hidden="true"
            className={cn(
                'pointer-events-none absolute right-full z-[2] mr-3 hidden text-right text-xs leading-3 font-medium text-foreground md:grid',
                jaw === 'upper' ? 'top-0' : 'bottom-0',
            )}
        >
            {FLAG_ROWS.map(({ flag, label, color }) => (
                <span
                    key={flag}
                    className="flex h-3 items-center justify-end gap-1.5"
                >
                    {label}
                    <span className={cn('size-1.5 rounded-full', color)} />
                </span>
            ))}
        </span>
    );
}

/** Label baris mode Campuran: jenis gigi + rahang di kiri baris, sejajar mahkota. */
function RowCaption({
    primary,
    jaw,
}: {
    primary: boolean;
    jaw: 'upper' | 'lower';
}) {
    return (
        <span
            data-test="odontogram-row-caption"
            className="pointer-events-none absolute top-1/2 right-full z-[2] mr-3 hidden -translate-y-1/2 text-right text-xs leading-4 md:grid"
        >
            <span className="font-semibold text-foreground">
                {primary ? 'Susu' : 'Permanen'}
            </span>
            <span className="text-muted-foreground">
                {jaw === 'upper' ? 'rahang atas' : 'rahang bawah'}
            </span>
        </span>
    );
}

/**
 * Grafik odontogram: tiap gigi digambar SVG native dalam dua tampak — rahang atas
 * bukal (akar ke atas) + oklusal, rahang bawah oklusal + bukal (akar ke bawah) — dengan garis gusi, pita tulang, warna
 * kondisi per permukaan, dan chip singkatan. Ukuran gigi terutama dari lebar kartu; jarak antargigi mengisi sisa lebar.
 * Pengalih rahang Atas / Keduanya / Bawah (bawaan Keduanya). Satu tombol per gigi (isi teks = singkatan,
 * `aria-label` lengkap, D-180 b), roving tabindex dan panah kiri/kanan (atas/bawah pindah baris). Bingkai bergulir
 * horizontal sendiri di ponsel (ODONTO-08).
 */
export type OdontogramArchProps = {
    /** Hanya kuadran sisi pasien ini (kanan/kiri) yang tampil; null = semua kuadran. */
    focusSide?: 'right' | 'left' | null;
    /** Rahang yang tampil (dikendalikan pemanggil; pengalihnya `JawSwitch` di kepala kartu). */
    jaw?: ArchJaw;
    /** Lapisan yang tampil (bawaan Semua). */
    layer?: ArchLayer;
    /** Baris data periodontal untuk titik plak/perdarahan/pus; undefined = tanpa baris titik. */
    measurements?: PeriodontalMeasurement[];
    /** Gigi aktif panel probing: tegas, gigi lain memudar (grafik selalu utuh, tanpa geser). */
    focusTooth?: number | null;
    mode: OdontogramMode;
    entries: OdontogramDraftEntry[];
    conditions: ToothConditionOption[];
    invalidTeeth?: number[];
    readOnly?: boolean;
    /** Gigi yang terakhir dibuka: elemen sumber/tujuan transisi zoom. */
    heroTooth?: number | null;
    /** Data periodontal per gigi/sisi. Garis biru dan area biru hanya tampil bagi gigi berdata. */
    periodontal?: PeriodontalChart;
    onOpenTooth?: (tooth: number, element: HTMLButtonElement) => void;
};

export function OdontogramArch({
    mode,
    entries,
    conditions,
    invalidTeeth = [],
    readOnly = false,
    heroTooth = null,
    periodontal,
    measurements,
    layer = 'all',
    focusTooth = null,
    jaw = 'both',
    focusSide = null,
    onOpenTooth,
}: OdontogramArchProps) {
    // saat probing di satu rahang, hanya kuadran sisi gigi aktif yang tampil (8 gigi per baris) → gigi ±2×
    // lebih besar dan mengisi tinggi kolom di samping panel.
    // probing di Campuran dua rahang = hanya rahang gigi aktif (baris permanen + susu), agar muat setinggi panel
    // tanpa memperkecil gigi di bawah ukuran Permanen.
    const focusJaw =
        focusTooth !== null && mode === 'mixed' && jaw === 'both'
            ? toothInfo(focusTooth).jaw
            : null;
    const rows: { jaw: 'upper' | 'lower'; quadrants: OdontogramQuadrant[] }[] =
        odontogramLayout(mode)
            .filter((row) => jaw === 'both' || row.jaw === jaw)
            .filter((row) => focusJaw === null || row.jaw === focusJaw)
            .map((row) => ({
                jaw: row.jaw,
                quadrants:
                    focusSide === null
                        ? row.quadrants
                        : row.quadrants.filter(
                              (quadrant) =>
                                  toothInfo(quadrant.teeth[0]).side ===
                                  focusSide,
                          ),
            }));
    const rowTeeth = rows.map((row) =>
        row.quadrants.flatMap((quadrant) => quadrant.teeth),
    );
    const order = rowTeeth.flat();
    const [active, setActive] = useState(order[0]);
    const current = order.includes(active)
        ? active
        : heroTooth !== null && order.includes(heroTooth)
          ? heroTooth
          : order[0];
    const buttons = useRef(new Map<number, HTMLButtonElement>());
    // selama probing baris titik disembunyikan (titik gigi aktif ada di panel kiri) agar gigi tetap besar saat ruang dibagi dengan panel.
    const flagRows =
        measurements !== undefined && layer !== 'dental' && focusTooth === null;
    const [archRef, space] = useArchSpace(
        `${mode}-${jaw}-${flagRows}-${focusSide}-${focusJaw}`,
        focusTooth !== null,
    );
    const { units, mm, gaps, mixed } = archScale(
        rows,
        space,
        flagRows,
        focusTooth !== null,
    );
    const inner = useRef<HTMLDivElement>(null);
    const lastBox = useRef<{
        left: number;
        top: number;
        width: number;
        height: number;
    } | null>(null);

    const focused = focusTooth !== null;
    const lastFocused = useRef(focused);
    const pendingFlip = useRef(false);
    const contentKey = `${mode}-${jaw}-${focusSide}-${focusJaw}`;
    const lastContent = useRef(contentKey);

    // HANYA saat panel probing dibuka/ditutup, grafik menyusut/membesar halus dari posisi lamanya (FLIP,
    // transform saja). Penyesuaian ukuran lain (muat awal, ubah ukuran jendela) langsung, tanpa animasi. Posisi diukur
    // relatif terhadap kartu agar pergeseran halaman di atas kartu tidak membuat titik awal meleset.
    useLayoutEffect(() => {
        const element = inner.current;
        const reference = element?.closest('[data-odo-stage]');

        if (element === null || reference == null) {
            return;
        }

        // Isi grafik berganti (rahang/kuadran/mode) → animasi muncul bawaan saja, bukan menyusut dari bentuk lama.
        if (lastContent.current !== contentKey) {
            lastContent.current = contentKey;
            lastFocused.current = focused;
            pendingFlip.current = false;
            lastBox.current = null;
        }

        if (lastFocused.current !== focused) {
            lastFocused.current = focused;
            pendingFlip.current = true;
            // Bila ukuran ternyata tidak berubah, jangan biarkan animasi tertunda menempel ke perubahan berikutnya.
            window.setTimeout(() => (pendingFlip.current = false), 800);
        }

        const rect = element.getBoundingClientRect();
        const origin = reference.getBoundingClientRect();
        const box = {
            left: rect.left - origin.left,
            top: rect.top - origin.top,
            width: rect.width,
            height: rect.height,
        };
        const frame = archRef.current?.clientWidth ?? box.width;

        // Keadaan antara: kolom sudah berubah tetapi skala belum diukur ulang (grafik lama meluap) → tunggu ukuran akhir.
        if (box.width > frame + 2) {
            return;
        }

        const previous = lastBox.current;

        if (!pendingFlip.current) {
            lastBox.current = box;

            return;
        }

        // Menunggu ukuran akhir (skala/jarak gigi belum diukur ulang).
        if (previous !== null && Math.abs(previous.width - box.width) < 2) {
            return;
        }

        pendingFlip.current = false;
        lastBox.current = box;

        if (
            previous === null ||
            box.width === 0 ||
            Math.abs(previous.width - box.width) < 2 ||
            typeof element.animate !== 'function' ||
            window.matchMedia?.('(prefers-reduced-motion: reduce)').matches
        ) {
            return;
        }

        // Selama menyusut, wadah tidak memotong (grafik ukuran lama sempat lebih lebar dari kolom barunya).
        const scroller = archRef.current;

        scroller?.style.setProperty('overflow', 'visible');
        const animation = element.animate(
            [
                {
                    transformOrigin: 'top left',
                    // Skala terkecil dari rasio lebar/tinggi: proporsi jarak antargigi berbeda di kedua tata letak, jadi
                    // skala lebar saja akan melampaui batas kartu.
                    transform: `translate(${previous.left - box.left}px, ${previous.top - box.top}px) scale(${Math.min(previous.width / box.width, previous.height / Math.max(1, box.height))})`,
                },
                { transformOrigin: 'top left', transform: 'none' },
            ],
            { duration: 420, easing: 'cubic-bezier(0.22, 1, 0.36, 1)' },
        );
        const restore = () => scroller?.style.removeProperty('overflow');

        animation.onfinish = restore;
        animation.oncancel = restore;
    });

    const hasEntries = (tooth: number) =>
        entries.some((entry) => entry.tooth_number === tooth);

    function focus(next: number | undefined) {
        if (next !== undefined) {
            setActive(next);
            buttons.current.get(next)?.focus();
        }
    }

    function move(event: KeyboardEvent<HTMLButtonElement>, tooth: number) {
        const rowIndex = rowTeeth.findIndex((teeth) => teeth.includes(tooth));
        const index = rowTeeth[rowIndex].indexOf(tooth);

        if (event.key === 'ArrowRight' || event.key === 'ArrowLeft') {
            event.preventDefault();
            focus(
                order[
                    order.indexOf(tooth) + (event.key === 'ArrowRight' ? 1 : -1)
                ],
            );
        } else if (event.key === 'ArrowUp' || event.key === 'ArrowDown') {
            const target =
                rowTeeth[rowIndex + (event.key === 'ArrowDown' ? 1 : -1)];

            if (target !== undefined) {
                event.preventDefault();
                const ratio =
                    index / Math.max(1, rowTeeth[rowIndex].length - 1);
                focus(target[Math.round(ratio * (target.length - 1))]);
            }
        }
    }

    return (
        <TooltipProvider>
            <div>
                <div
                    role="group"
                    aria-label="Grafik odontogram"
                    data-test="odontogram-chart"
                    data-jaw={jaw}
                    ref={archRef}
                    className="odo-arch min-w-0 overflow-x-auto overscroll-x-contain pb-3 lg:overflow-x-hidden lg:pb-0"
                >
                    {/* key = mode + rahang: animasi muncul (gigi pudar → garis tergambar) diulang saat berganti. */}
                    <div
                        key={contentKey}
                        ref={inner}
                        data-layer={layer}
                        data-mixed={mixed || undefined}
                        className={cn(
                            'odo-arch-inner mx-auto grid w-max px-3 py-2 md:px-4',
                            (flagRows || mixed) &&
                                focusTooth === null &&
                                'md:pl-24',
                        )}
                        style={
                            {
                                ...(mm !== null && { '--odo-mm': `${mm}px` }),
                                // Campuran: jarak antarbaris lega (min 16px) agar baris permanen dan susu tidak berdesakan.
                                rowGap: mixed
                                    ? `max(16px, calc(var(--odo-mm) * ${units.rowGapMm}))`
                                    : `calc(var(--odo-mm) * ${units.rowGapMm})`,
                            } as CSSProperties
                        }
                    >
                        {rows.map((row, rowIndex) => [
                            // Ponsel (bingkai bergulir): judul baris menempel di kiri saat digulir, ganti label kolom kiri.
                            (mixed || flagRows) && focusTooth === null && (
                                <div
                                    key={`caption-${row.quadrants[0].teeth[0]}`}
                                    data-test="odontogram-row-caption-mobile"
                                    className="sticky left-3 flex w-max flex-wrap items-center gap-x-3 gap-y-1 text-xs leading-4 md:hidden"
                                >
                                    {mixed && (
                                        <span>
                                            <span className="font-semibold">
                                                {isPrimaryRow(row)
                                                    ? 'Susu'
                                                    : 'Permanen'}
                                            </span>
                                            <span className="text-muted-foreground">
                                                {row.jaw === 'upper'
                                                    ? ' · rahang atas'
                                                    : ' · rahang bawah'}
                                            </span>
                                        </span>
                                    )}
                                    {flagRows && (
                                        <span className="flex items-center gap-2 text-muted-foreground">
                                            {FLAG_ROWS.map(
                                                ({ flag, label, color }) => (
                                                    <span
                                                        key={flag}
                                                        className="flex items-center gap-1"
                                                    >
                                                        <span
                                                            className={cn(
                                                                'size-1.5 rounded-full',
                                                                color,
                                                            )}
                                                        />
                                                        {label}
                                                    </span>
                                                ),
                                            )}
                                        </span>
                                    )}
                                </div>
                            ),
                            <div
                                key={row.quadrants[0].teeth[0]}
                                data-odo-row={`${isPrimaryRow(row) ? 'primary' : 'permanent'}-${row.jaw}`}
                                className={cn(
                                    'relative flex justify-center',
                                    row.jaw === 'upper'
                                        ? 'items-end'
                                        : 'items-start',
                                    // Campuran dua rahang: garis pemisah rahang atas | bawah di tengah celah antarbaris.
                                    mixed &&
                                        row.jaw === 'lower' &&
                                        rows[rowIndex - 1]?.jaw === 'upper' &&
                                        'before:pointer-events-none before:absolute before:inset-x-0 before:-top-2 before:border-t before:border-border',
                                )}
                            >
                                {flagRows && focusTooth === null && (
                                    <FlagLegend jaw={row.jaw} />
                                )}
                                {mixed && focusTooth === null && (
                                    <RowCaption
                                        primary={isPrimaryRow(row)}
                                        jaw={row.jaw}
                                    />
                                )}
                                {layer !== 'dental' && (
                                    <ArchGumLines
                                        scaleMm={mm ?? MOBILE_MM}
                                        focusTooth={focusTooth}
                                        jaw={row.jaw}
                                        quadrants={rowQuadrants(row)}
                                        gapMm={gaps[rowIndex]}
                                        periodontal={periodontal}
                                        absent={rowQuadrants(row)
                                            .flat()
                                            .filter(
                                                (tooth) =>
                                                    toothMarks(
                                                        entries.filter(
                                                            (entry) =>
                                                                entry.tooth_number ===
                                                                tooth,
                                                        ),
                                                        conditions,
                                                    ).presence === 'absent',
                                            )}
                                    />
                                )}
                                {row.quadrants.map((quadrant) => (
                                    <div
                                        key={quadrant.label}
                                        role="group"
                                        aria-label={quadrant.label}
                                        className={cn(
                                            'flex',
                                            row.jaw === 'upper'
                                                ? 'items-end'
                                                : 'items-start',
                                            toothInfo(quadrant.teeth[0])
                                                .side === 'right'
                                                ? 'relative justify-end pr-[calc(var(--odo-mm)*0.6)] after:absolute after:inset-y-0 after:right-0 after:border-r after:border-dashed after:border-input/60'
                                                : 'justify-start pl-[calc(var(--odo-mm)*0.6)]',
                                        )}
                                    >
                                        {quadrant.teeth.map((tooth) => (
                                            <ArchTooth
                                                key={tooth}
                                                tooth={tooth}
                                                jaw={row.jaw}
                                                entries={entries.filter(
                                                    (entry) =>
                                                        entry.tooth_number ===
                                                        tooth,
                                                )}
                                                conditions={conditions}
                                                tabIndex={
                                                    tooth === current ? 0 : -1
                                                }
                                                invalid={invalidTeeth.includes(
                                                    tooth,
                                                )}
                                                readOnly={readOnly}
                                                hero={tooth === heroTooth}
                                                gapMm={gaps[rowIndex]}
                                                layer={layer}
                                                measurements={
                                                    flagRows
                                                        ? measurements
                                                        : undefined
                                                }
                                                dimmed={
                                                    focusTooth !== null
                                                        ? tooth !== focusTooth
                                                        : layer === 'dental' &&
                                                          !hasEntries(tooth)
                                                }
                                                buttonRef={(element) => {
                                                    if (element === null) {
                                                        buttons.current.delete(
                                                            tooth,
                                                        );
                                                    } else {
                                                        buttons.current.set(
                                                            tooth,
                                                            element,
                                                        );
                                                    }
                                                }}
                                                onOpen={(number, element) => {
                                                    setActive(number);
                                                    onOpenTooth?.(
                                                        number,
                                                        element,
                                                    );
                                                }}
                                                onKeyDown={(event) =>
                                                    move(event, tooth)
                                                }
                                            />
                                        ))}
                                    </div>
                                ))}
                            </div>,
                        ])}
                    </div>
                </div>
            </div>
        </TooltipProvider>
    );
}
