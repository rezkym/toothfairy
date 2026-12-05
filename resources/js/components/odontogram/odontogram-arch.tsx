import { useRef } from 'react';
import type { CSSProperties } from 'react';

import { FlagLegend } from '@/components/odontogram/arch-flags';
import { ArchGumLines } from '@/components/odontogram/arch-gum-lines';
import {
    MIXED_ROW_GAP_MIN_PX,
    MOBILE_MM,
    archFocusJaw,
    archRows,
    archScale,
    isPrimaryRow,
    rowQuadrants,
} from '@/components/odontogram/arch-layout';
import {
    RowCaption,
    RowCaptionMobile,
} from '@/components/odontogram/arch-row-caption';
import { ArchTooth } from '@/components/odontogram/arch-tooth';
import { toothMarks } from '@/components/odontogram/odontogram-marks';
import type {
    OdontogramDraftEntry,
    OdontogramMode,
    OdontogramQuadrant,
    ToothConditionOption,
} from '@/components/odontogram/odontogram-options';
import type { PeriodontalMeasurement } from '@/components/odontogram/periodontal-data';
import type { PeriodontalChart } from '@/components/odontogram/periodontal-path';
import { toothInfo } from '@/components/odontogram/tooth-anatomy';
import { useArchFlip } from '@/components/odontogram/use-arch-flip';
import { useArchRovingFocus } from '@/components/odontogram/use-arch-roving-focus';
import { useArchSpace } from '@/components/odontogram/use-arch-space';
import { TooltipProvider } from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';

export type ArchJaw = 'upper' | 'both' | 'lower';

/** Lapisan grafik: Dental = kondisi saja; Perio = garis, area, dan titik periodontal saja; Semua. */
export type ArchLayer = 'all' | 'dental' | 'perio';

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

type ArchToothState = ReturnType<typeof toothMarks>;

/** Yang dipakai bersama semua baris dan gigi pada satu render grafik. */
type ArchChart = Pick<
    OdontogramArchProps,
    'conditions' | 'periodontal' | 'onOpenTooth'
> & {
    layer: ArchLayer;
    readOnly: boolean;
    invalidTeeth: number[];
    heroTooth: number | null;
    focusTooth: number | null;
    /** Data baris titik; undefined bila baris titik disembunyikan. */
    flagMeasurements: PeriodontalMeasurement[] | undefined;
    mixed: boolean;
    scaleMm: number;
    entriesByTooth: Map<number, OdontogramDraftEntry[]>;
    states: Map<number, ArchToothState>;
    roving: ReturnType<typeof useArchRovingFocus>;
};

type ArchRowData = { jaw: 'upper' | 'lower'; quadrants: OdontogramQuadrant[] };

const ALIGN = { upper: 'items-end', lower: 'items-start' };

function groupByTooth(entries: OdontogramDraftEntry[]) {
    const byTooth = new Map<number, OdontogramDraftEntry[]>();

    for (const entry of entries) {
        byTooth.set(entry.tooth_number, [
            ...(byTooth.get(entry.tooth_number) ?? []),
            entry,
        ]);
    }

    return byTooth;
}

type ArchChartSettings = Omit<
    ArchChart,
    'entriesByTooth' | 'states' | 'roving'
>;

function buildArchChart(
    settings: ArchChartSettings,
    entries: OdontogramDraftEntry[],
    rows: ArchRowData[],
    roving: ArchChart['roving'],
): ArchChart {
    const entriesByTooth = groupByTooth(entries);
    // Tanda gambar dihitung sekali per gigi per render, dipakai gigi dan penanda gigi hilang pada garis gusi.
    const states = new Map(
        rows
            .flatMap((row) => rowQuadrants(row).flat())
            .map((tooth) => [
                tooth,
                toothMarks(
                    entriesByTooth.get(tooth) ?? [],
                    settings.conditions,
                ),
            ]),
    );

    return { ...settings, entriesByTooth, states, roving };
}

function ArchQuadrant({
    quadrant,
    jaw,
    gapMm,
    chart,
}: {
    quadrant: OdontogramQuadrant;
    jaw: 'upper' | 'lower';
    gapMm: number;
    chart: ArchChart;
}) {
    const { roving, focusTooth } = chart;
    const isRight = toothInfo(quadrant.teeth[0]).side === 'right';

    return (
        <div
            role="group"
            aria-label={quadrant.label}
            className={cn(
                'flex',
                ALIGN[jaw],
                isRight
                    ? 'relative justify-end pr-[calc(var(--odo-mm)*var(--odo-midline-pad))] after:absolute after:inset-y-0 after:right-0 after:border-r after:border-dashed after:border-input/60'
                    : 'justify-start pl-[calc(var(--odo-mm)*var(--odo-midline-pad))]',
            )}
        >
            {quadrant.teeth.map((tooth) => {
                const entries = chart.entriesByTooth.get(tooth) ?? [];

                return (
                    <ArchTooth
                        key={tooth}
                        tooth={tooth}
                        jaw={jaw}
                        entries={entries}
                        state={chart.states.get(tooth)!}
                        conditions={chart.conditions}
                        tabIndex={tooth === roving.current ? 0 : -1}
                        invalid={chart.invalidTeeth.includes(tooth)}
                        readOnly={chart.readOnly}
                        hero={tooth === chart.heroTooth}
                        gapMm={gapMm}
                        layer={chart.layer}
                        measurements={chart.flagMeasurements}
                        dimmed={
                            focusTooth !== null
                                ? tooth !== focusTooth
                                : chart.layer === 'dental' &&
                                  entries.length === 0
                        }
                        buttonRef={(element) =>
                            roving.registerButton(tooth, element)
                        }
                        onOpen={(number, element) => {
                            roving.setActive(number);
                            chart.onOpenTooth?.(number, element);
                        }}
                        onKeyDown={(event) => roving.onKeyDown(event, tooth)}
                    />
                );
            })}
        </div>
    );
}

function ArchRow({
    row,
    separated,
    gapMm,
    chart,
}: {
    row: ArchRowData;
    /** Campuran dua rahang: garis pemisah rahang atas | bawah di tengah celah antarbaris. */
    separated: boolean;
    gapMm: number;
    chart: ArchChart;
}) {
    const { focusTooth, layer, mixed } = chart;
    const primary = isPrimaryRow(row);
    const showFlags = chart.flagMeasurements !== undefined;
    const showCaptions = focusTooth === null;
    const absent = rowQuadrants(row)
        .flat()
        .filter((tooth) => chart.states.get(tooth)?.presence === 'absent');

    return (
        <>
            {(mixed || showFlags) && showCaptions && (
                <RowCaptionMobile
                    primary={primary}
                    jaw={row.jaw}
                    showDentition={mixed}
                    showFlags={showFlags}
                />
            )}
            <div
                data-odo-row={`${primary ? 'primary' : 'permanent'}-${row.jaw}`}
                className={cn(
                    'relative flex justify-center',
                    ALIGN[row.jaw],
                    separated &&
                        'before:pointer-events-none before:absolute before:inset-x-0 before:-top-2 before:border-t before:border-border',
                )}
            >
                {showFlags && showCaptions && <FlagLegend jaw={row.jaw} />}
                {mixed && showCaptions && (
                    <RowCaption primary={primary} jaw={row.jaw} />
                )}
                {layer !== 'dental' && (
                    <ArchGumLines
                        scaleMm={chart.scaleMm}
                        focusTooth={focusTooth}
                        jaw={row.jaw}
                        quadrants={rowQuadrants(row)}
                        gapMm={gapMm}
                        periodontal={chart.periodontal}
                        absent={absent}
                    />
                )}
                {row.quadrants.map((quadrant) => (
                    <ArchQuadrant
                        key={quadrant.label}
                        quadrant={quadrant}
                        jaw={row.jaw}
                        gapMm={gapMm}
                        chart={chart}
                    />
                ))}
            </div>
        </>
    );
}

type ArchLayoutOptions = Pick<
    OdontogramArchProps,
    'mode' | 'layer' | 'focusSide'
> & {
    jaw: ArchJaw;
    focusJaw: 'upper' | 'lower' | null;
    focused: boolean;
    /** Ada data periodontal untuk baris titik. */
    measured: boolean;
};

/** Ukuran grafik dan animasi buka/tutup panel probing: ruang terukur, skala gigi, dan kunci isi grafik. */
function useArchLayout(rows: ArchRowData[], options: ArchLayoutOptions) {
    const { mode, jaw, layer, focusSide, focusJaw, focused, measured } =
        options;
    // Selama probing baris titik disembunyikan (titik gigi aktif ada di panel kiri) agar gigi tetap besar saat ruang dibagi dengan panel.
    const flagRows = measured && layer !== 'dental' && !focused;
    const contentKey = `${mode}-${jaw}-${focusSide}-${focusJaw}`;
    const [archRef, space] = useArchSpace(
        `${mode}-${jaw}-${flagRows}-${focusSide}-${focusJaw}`,
        focused,
    );
    const inner = useRef<HTMLDivElement>(null);

    useArchFlip(inner, archRef, focused, contentKey);

    return {
        archRef,
        inner,
        scale: archScale(rows, space, flagRows, focused),
        flagRows,
        contentKey,
    };
}

function ArchRows({
    rows,
    gaps,
    chart,
}: {
    rows: ArchRowData[];
    gaps: number[];
    chart: ArchChart;
}) {
    return rows.map((row, index) => (
        <ArchRow
            key={row.quadrants[0].teeth[0]}
            row={row}
            separated={
                chart.mixed &&
                row.jaw === 'lower' &&
                rows[index - 1]?.jaw === 'upper'
            }
            gapMm={gaps[index]}
            chart={chart}
        />
    ));
}

/** Ukuran gigi (`--odo-mm`) dan jarak antarbaris; Campuran: jarak lega agar baris permanen dan susu tidak berdesakan. */
function innerStyle(mm: number | null, mixed: boolean, rowGapMm: number) {
    const gap = `calc(var(--odo-mm) * ${rowGapMm})`;

    return {
        ...(mm !== null && { '--odo-mm': `${mm}px` }),
        rowGap: mixed ? `max(${MIXED_ROW_GAP_MIN_PX}px, ${gap})` : gap,
    } as CSSProperties;
}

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
    const focused = focusTooth !== null;
    const focusJaw = archFocusJaw(mode, jaw, focusTooth);
    const rows = archRows(mode, jaw, focusJaw, focusSide);
    const roving = useArchRovingFocus(
        rows.map((row) => rowQuadrants(row).flat()),
        heroTooth,
    );
    const { archRef, inner, scale, flagRows, contentKey } = useArchLayout(
        rows,
        {
            mode,
            jaw,
            layer,
            focusSide,
            focusJaw,
            focused,
            measured: measurements !== undefined,
        },
    );
    const { units, mm, gaps, mixed } = scale;
    const chart = buildArchChart(
        {
            conditions,
            periodontal,
            onOpenTooth,
            layer,
            readOnly,
            invalidTeeth,
            heroTooth,
            focusTooth,
            flagMeasurements: flagRows ? measurements : undefined,
            mixed,
            scaleMm: mm ?? MOBILE_MM,
        },
        entries,
        rows,
        roving,
    );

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
                            'odo-arch-inner mx-auto grid w-max px-3 py-2 md:px-(--odo-inner-pad)',
                            (flagRows || mixed) &&
                                !focused &&
                                'md:pl-(--odo-flag-legend)',
                        )}
                        style={innerStyle(mm, mixed, units.rowGapMm)}
                    >
                        <ArchRows rows={rows} gaps={gaps} chart={chart} />
                    </div>
                </div>
            </div>
        </TooltipProvider>
    );
}
