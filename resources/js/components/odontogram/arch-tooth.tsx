import type { CSSProperties, KeyboardEvent } from 'react';

import { archColumnMm } from '@/components/odontogram/arch-layout';
import { AbbreviationChipSlot } from '@/components/odontogram/arch-tooth-chip';
import { FlagDots } from '@/components/odontogram/arch-flags';
import {
    conditionColor,
    toothAbbreviations,
    toothMarks,
} from '@/components/odontogram/odontogram-marks';
import {
    isInactiveCondition,
    sortEntries,
    toothAriaLabel,
    toothDetailLines,
} from '@/components/odontogram/odontogram-options';
import type { ArchLayer } from '@/components/odontogram/odontogram-arch';
import type {
    OdontogramDraftEntry,
    ToothConditionOption,
} from '@/components/odontogram/odontogram-options';
import type { PeriodontalMeasurement } from '@/components/odontogram/periodontal-data';
import { ToothArt } from '@/components/odontogram/tooth-art';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';

type ToothState = ReturnType<typeof toothMarks>;

/** Lebar kolom hasil hitung dari `--odo-mm` (px per mm di grafik). */
const columnWidth = (mm: number): CSSProperties => ({
    width: `calc(var(--odo-mm) * ${mm})`,
});

/** Dua tampak gigi (bukal, oklusal); rahang bawah dibalik: oklusal di atas, bukal (akar ke bawah) di bawah. */
function ArchToothArt({
    tooth,
    flip,
    state,
    dental,
}: {
    tooth: number;
    flip: boolean;
    state: ToothState;
    dental: boolean;
}) {
    const art = (['buccal', 'occlusal'] as const).map((view) => (
        <ToothArt
            key={view}
            number={tooth}
            view={view}
            flipY={flip}
            marks={dental ? state.marks : []}
            presence={state.presence}
            canal={dental ? state.canal : null}
            style={columnWidth(archColumnMm(tooth))}
        />
    ));

    return flip ? art.reverse() : art;
}

/** Nomor gigi 12px dan warna penuh agar terbaca orang tua. */
function ArchToothNumber({
    tooth,
    filled,
}: {
    tooth: number;
    filled: boolean;
}) {
    return (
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
}

type ArchToothProps = {
    tooth: number;
    jaw: 'upper' | 'lower';
    entries: OdontogramDraftEntry[];
    state: ToothState;
    conditions: ToothConditionOption[];
    layer: ArchLayer;
    tabIndex: number;
    invalid: boolean;
    readOnly: boolean;
    hero: boolean;
    /** Gigi tidak aktif (panel probing) atau tanpa kondisi di lapisan Dental: memudar. */
    dimmed: boolean;
    /** Jarak antargigi tambahan (mm) agar baris membentang selebar kartu. */
    gapMm: number;
    /** Data periodontal untuk baris titik; undefined = tanpa baris titik. */
    measurements: PeriodontalMeasurement[] | undefined;
    buttonRef: (element: HTMLButtonElement | null) => void;
    onOpen: (tooth: number, element: HTMLButtonElement) => void;
    onKeyDown: (event: KeyboardEvent<HTMLButtonElement>) => void;
};

/** Tombol gigi: gambar dua tampak, chip singkatan, dan tooltip rincian kondisi. */
function ArchToothButton(
    props: ArchToothProps & { sorted: OdontogramDraftEntry[] },
) {
    const { tooth, jaw, state, conditions, layer, sorted, invalid, readOnly } =
        props;
    const dental = layer !== 'perio';
    const warning =
        !readOnly &&
        sorted.some((entry) => isInactiveCondition(entry, conditions));
    const first = sorted[0];
    // Titik warna chip = warna klinik sah saja (D-228); tanpa warna klinik → tanpa titik.
    const firstColor =
        first !== undefined && !isInactiveCondition(first, conditions)
            ? conditionColor(first.tooth_condition_id, conditions)
            : null;
    const flip = jaw === 'lower';
    const chip = (
        <AbbreviationChipSlot
            flip={flip}
            labels={dental ? toothAbbreviations(sorted, conditions) : []}
            color={firstColor?.startsWith('#') ? firstColor : null}
            warning={warning}
            invalid={invalid}
        />
    );

    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <button
                    ref={props.buttonRef}
                    type="button"
                    data-test={`tooth-${tooth}`}
                    data-filled={sorted.length > 0}
                    data-warning={warning}
                    data-odo-hero={props.hero || undefined}
                    aria-label={toothAriaLabel(tooth, sorted)}
                    aria-invalid={invalid || undefined}
                    tabIndex={props.tabIndex}
                    onClick={
                        readOnly
                            ? undefined
                            : (event) =>
                                  props.onOpen(tooth, event.currentTarget)
                    }
                    onKeyDown={props.onKeyDown}
                    className={cn(
                        'odo-tooth group relative flex flex-col items-center rounded-2xl outline-hidden',
                        'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring focus-visible:outline-solid',
                        readOnly ? 'cursor-default' : 'cursor-pointer',
                        invalid && 'odo-tooth-invalid',
                        warning && 'odo-tooth-warning',
                    )}
                >
                    {!flip && chip}
                    <span className="odo-tooth-stack flex w-full flex-col items-center gap-[calc(var(--odo-mm)*var(--odo-stack-gap))]">
                        <ArchToothArt
                            tooth={tooth}
                            flip={flip}
                            state={state}
                            dental={dental}
                        />
                    </span>
                    {flip && chip}
                </button>
            </TooltipTrigger>
            <TooltipContent side={jaw === 'upper' ? 'top' : 'bottom'}>
                <p className="font-semibold">Gigi {tooth}</p>
                {toothDetailLines(sorted).map((line) => (
                    <p key={line}>{line}</p>
                ))}
            </TooltipContent>
        </Tooltip>
    );
}

/** Satu kolom gigi: nomor, tombol gigi, dan baris titik periodontal (urutan dibalik untuk rahang bawah). */
export function ArchTooth(props: ArchToothProps) {
    const { tooth, jaw, layer, measurements } = props;
    const sorted = sortEntries(props.entries);
    const number = <ArchToothNumber tooth={tooth} filled={sorted.length > 0} />;
    const dots = measurements !== undefined && layer !== 'dental' && (
        <FlagDots tooth={tooth} measurements={measurements} />
    );

    return (
        <div
            data-odo-column={tooth}
            className={cn(
                'odo-arch-column relative flex shrink-0 flex-col items-center gap-0.5',
                props.dimmed && 'odo-tooth-dim',
            )}
            style={columnWidth(archColumnMm(tooth) + props.gapMm)}
        >
            {jaw === 'upper' && dots}
            {jaw === 'upper' && number}
            <ArchToothButton {...props} sorted={sorted} />
            {jaw === 'lower' && number}
            {jaw === 'lower' && dots}
        </div>
    );
}
