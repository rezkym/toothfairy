import { ChevronDown } from 'lucide-react';
import { useState } from 'react';

import {
    isValidConditionColor,
    ToothConditionSwatch,
} from '@/components/admin/tooth-condition-color';
import { conditionAbbreviation } from '@/components/odontogram/odontogram-options';
import type { ToothConditionOption } from '@/components/odontogram/odontogram-options';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

type LegendItem = {
    key: string;
    abbreviation: string;
    label: string;
    /** Warna klinik sah (D-228); null = tanpa warna. */
    color: string | null;
};

/** Grid rapat: kolom otomatis, minimal 15rem per butir. */
const ITEM_COLUMNS = 'grid-cols-(--odo-legend-columns)';

/** Contoh area biru + garis merah tegas pada keterangan data periodontal (garis atas merah, dasar biru). */
const MEASURED_SAMPLE =
    'h-2.5 w-5 rounded-sm border-t-2 border-danger-solid bg-info-border shadow-(--odo-measured-sample-shadow)';

function legendItems(
    conditions: ToothConditionOption[],
    inactiveLabels: string[],
): LegendItem[] {
    return [
        ...conditions.map((condition) => ({
            key: `active-${condition.id}`,
            abbreviation: conditionAbbreviation(condition),
            label: condition.label,
            color:
                condition.color && isValidConditionColor(condition.color)
                    ? condition.color
                    : null,
        })),
        ...inactiveLabels.map((label) => ({
            key: `inactive-${label}`,
            abbreviation: conditionAbbreviation({ label }),
            label: `${label} (tidak tersedia)`,
            color: null,
        })),
    ];
}

/** Kotak warna klinik, atau cincin putus-putus "tanpa warna" bila klinik belum memberi warna. */
function ColorMarker({ color }: { color: string | null }) {
    return (
        <span
            aria-hidden="true"
            className="mt-0.5 flex size-4 shrink-0 items-center justify-center"
        >
            {color === null ? (
                <span className="size-3 rounded-full border border-dashed border-input" />
            ) : (
                <ToothConditionSwatch color={color} />
            )}
        </span>
    );
}

/** Arti garis grafik: garis merah pudar selalu; garis/area biru hanya dari data tercatat; kunci titik plak/perdarahan/pus. */
function LineNotes({
    hasPeriodontalData,
    showFlags,
}: {
    hasPeriodontalData: boolean;
    showFlags: boolean;
}) {
    return (
        <p
            data-test="odontogram-lines-note"
            className="flex flex-wrap items-center gap-x-5 gap-y-1.5 border-t border-border pt-3 text-xs text-muted-foreground"
        >
            <span className="inline-flex items-center gap-1.5">
                <span
                    aria-hidden="true"
                    className="h-px w-5 rounded-full bg-danger-solid/40"
                />
                {hasPeriodontalData
                    ? 'Garis merah pudar: batas gusi normal, gigi belum diukur'
                    : 'Garis merah pudar: batas gusi normal; data periodontal belum dicatat'}
            </span>
            {hasPeriodontalData && (
                <span className="inline-flex items-center gap-1.5">
                    <span aria-hidden="true" className={MEASURED_SAMPLE} />
                    Garis merah tegas, garis dan area biru: batas gusi dan dasar
                    poket dari data periodontal yang tercatat
                </span>
            )}
            {showFlags && (
                <span className="inline-flex items-center gap-1.5">
                    <span aria-hidden="true" className="flex gap-0.5">
                        <span className="size-1.5 rounded-full bg-info-solid" />
                        <span className="size-1.5 rounded-full bg-danger-solid" />
                        <span className="size-1.5 rounded-full bg-warning-solid" />
                    </span>
                    Plak · Perdarahan · Pus (distal, tengah, mesial)
                </span>
            )}
        </p>
    );
}

/**
 * Legenda "Keterangan" di bawah grafik (domains/07-odontogram/ui.md §3.5, D-12, D-180 b): singkatan + label lengkap semua kondisi aktif,
 * ditambah kondisi tidak tersedia yang masih tampil di grafik ("(tidak tersedia)", D-180 e). Warna klinik (D-220 (7), D-228 e):
 * penanda warna di depan singkatan bila minimal satu kondisi bewarna sah, agar kolom singkatan tetap sejajar. Kolom singkatan
 * `w-12` (48px) agar simbol 4 karakter (D-227) tidak menempel ke label (D-230 butir 2).
 */
export function OdontogramLegend({
    conditions,
    inactiveLabels,
    hasPeriodontalData = false,
    showFlags = false,
}: {
    conditions: ToothConditionOption[];
    inactiveLabels: string[];
    /** Ada gigi dengan data periodontal tercatat (area biru). */
    hasPeriodontalData?: boolean;
    /** Kunci warna titik plak/perdarahan/pus (tampil bila fitur periodontal tersedia). */
    showFlags?: boolean;
}) {
    const items = legendItems(conditions, inactiveLabels);
    const hasColor = items.some((item) => item.color !== null);
    const [open, setOpen] = useState(true);

    return (
        <section
            data-test="odontogram-legend"
            className="grid gap-3"
            aria-labelledby="odontogram-legend-title"
        >
            <div className="flex items-center gap-2">
                <h3
                    id="odontogram-legend-title"
                    className="text-base font-semibold"
                >
                    Keterangan
                </h3>
                <Button
                    type="button"
                    variant="ghost"
                    aria-expanded={open}
                    aria-controls="odontogram-legend-body"
                    onClick={() => setOpen(!open)}
                    className="ml-auto gap-1 rounded-full px-3 text-muted-foreground hover:bg-transparent hover:text-foreground md:h-9"
                >
                    {open ? 'Sembunyikan' : 'Tampilkan'}
                    <ChevronDown
                        aria-hidden
                        className={cn(
                            'size-4 transition-transform duration-300',
                            open && 'rotate-180',
                        )}
                    />
                </Button>
            </div>
            {open && (
                <div id="odontogram-legend-body" className="grid gap-3">
                    <ul
                        className={cn(
                            'grid gap-x-6 gap-y-1.5 text-sm',
                            ITEM_COLUMNS,
                        )}
                    >
                        {items.map((item) => (
                            <li
                                key={item.key}
                                className="flex min-w-0 items-center gap-2"
                            >
                                {hasColor && <ColorMarker color={item.color} />}
                                <span className="w-12 shrink-0 font-semibold">
                                    {item.abbreviation}
                                </span>
                                <span className="min-w-0 leading-snug break-words text-muted-foreground">
                                    {item.label}
                                </span>
                            </li>
                        ))}
                    </ul>
                    <LineNotes
                        hasPeriodontalData={hasPeriodontalData}
                        showFlags={showFlags}
                    />
                </div>
            )}
        </section>
    );
}
