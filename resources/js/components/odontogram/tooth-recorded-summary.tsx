import { ChevronDown } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';

import { conditionColor } from '@/components/odontogram/odontogram-marks';
import {
    entryAbbreviation,
    entryTestId,
    isInactiveCondition,
} from '@/components/odontogram/odontogram-options';
import type {
    OdontogramDraftEntry,
    OdontogramRow,
    ToothConditionOption,
} from '@/components/odontogram/odontogram-options';
import {
    conditionColorStyle,
    FOCUS_RING,
    PANEL_BORDER,
} from '@/components/odontogram/odontogram-style';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatLongDate } from '@/lib/format-date';
import { cn } from '@/lib/utils';

function ColorDot({ color }: { color: string }) {
    return (
        <span
            aria-hidden="true"
            className="size-2.5 shrink-0 rounded-full border border-input bg-(--condition-color)"
            style={conditionColorStyle(color)}
        />
    );
}

/** "Karies (berlubang): Bukal/Labial, Akar; Tambalan: Seluruh gigi". */
function conditionSummary(entries: OdontogramDraftEntry[]): string {
    return [...new Set(entries.map((entry) => entry.condition_label))]
        .map(
            (label) =>
                `${label}: ${entries
                    .filter((entry) => entry.condition_label === label)
                    .map((entry) => entry.surface_label)
                    .join(', ')}`,
        )
        .join('; ');
}

/** Susunan satu entri (titik warna + singkatan, kondisi · permukaan, catatan), dipakai kartu Kondisi dan tab Riwayat. */
export function EntryLine({
    entry,
    conditions,
    children,
}: {
    entry: Pick<
        OdontogramRow,
        'tooth_condition_id' | 'condition_label' | 'surface_label' | 'note'
    >;
    conditions: ToothConditionOption[];
    /** Baris tambahan di bawah catatan. */
    children?: ReactNode;
}) {
    return (
        <div className="flex items-start gap-2.5">
            <span className="mt-0.5 inline-flex min-w-12 items-center gap-1.5 text-xs font-semibold">
                <ColorDot
                    color={conditionColor(entry.tooth_condition_id, conditions)}
                />
                {entryAbbreviation(entry, conditions)}
            </span>
            <div className="grid min-w-0 flex-1 grid-cols-[minmax(0,1fr)] gap-0.5 text-sm">
                <p className="break-words">
                    {entry.condition_label} · {entry.surface_label}
                </p>
                {entry.note !== null && (
                    <p className="break-words text-muted-foreground">
                        {entry.note}
                    </p>
                )}
                {children}
            </div>
        </div>
    );
}

function EntryRow({
    entry,
    conditions,
    editable,
    timeZone,
    onEdit,
    onRemove,
}: {
    entry: OdontogramDraftEntry;
    conditions: ToothConditionOption[];
    editable: boolean;
    timeZone: string;
    onEdit: (entry: OdontogramDraftEntry) => void;
    onRemove: (entry: OdontogramDraftEntry) => void;
}) {
    const surfaceKey = entry.surface ?? 'whole';

    return (
        <li
            data-test={`tooth-entry-${surfaceKey}`}
            className="grid gap-1 rounded-xl bg-card px-3 py-2"
        >
            <EntryLine entry={entry} conditions={conditions}>
                {entry.recorded_on !== null && (
                    <p className="text-muted-foreground">
                        {`Kondisi terakhir · ${formatLongDate(entry.recorded_on, timeZone)}`}
                    </p>
                )}
                {isInactiveCondition(entry, conditions) && (
                    <Badge tone="warning" className="w-max">
                        Tidak tersedia
                    </Badge>
                )}
            </EntryLine>
            {editable && (
                <div className="-mr-1 flex justify-end gap-1">
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        className="h-11 md:h-8"
                        onClick={() => onEdit(entry)}
                    >
                        Ubah
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        className="h-11 md:h-8"
                        data-test={`remove-tooth-entry-${surfaceKey}`}
                        onClick={() => onRemove(entry)}
                    >
                        Hapus entri
                    </Button>
                </div>
            )}
        </li>
    );
}

/**
 * Kondisi tercatat gigi ini: ringkas dan bisa dilipat, dengan "Ubah"/"Hapus entri"/"Kosongkan gigi ini" pada draf. Ringkas
 * secara bawaan bagi yang bisa mengubah; hanya-baca langsung terbuka.
 */
export function RecordedSummary({
    entries,
    conditions,
    editable,
    timeZone,
    onEdit,
    onRemove,
    onClear,
}: {
    entries: OdontogramDraftEntry[];
    conditions: ToothConditionOption[];
    editable: boolean;
    timeZone: string;
    onEdit: (entry: OdontogramDraftEntry) => void;
    onRemove: (entry: OdontogramDraftEntry) => void;
    onClear: () => void;
}) {
    const [open, setOpen] = useState(!editable);

    if (entries.length === 0) {
        return (
            <p
                className={cn(
                    PANEL_BORDER,
                    'rounded-2xl bg-card px-4 py-3 text-sm text-muted-foreground',
                )}
            >
                Belum ada kondisi gigi yang dicatat.
            </p>
        );
    }

    return (
        <div
            className={cn(
                PANEL_BORDER,
                'grid min-w-0 gap-2 rounded-2xl bg-card p-2',
            )}
        >
            <Button
                type="button"
                variant="ghost"
                aria-expanded={open}
                onClick={() => setOpen(!open)}
                className={cn(
                    'h-auto min-h-11 w-full min-w-0 justify-start gap-2 rounded-xl px-2 py-1.5 text-left whitespace-normal md:h-auto md:min-h-10',
                    FOCUS_RING,
                )}
            >
                <span className="grid min-w-0 flex-1 gap-0.5">
                    <span className="font-semibold">{`${entries.length} kondisi tercatat`}</span>
                    <span className="font-normal break-words text-muted-foreground">
                        {conditionSummary(entries)}
                    </span>
                </span>
                <ChevronDown
                    aria-hidden
                    className={cn(
                        'ml-auto size-4 shrink-0 transition-transform duration-300',
                        open && 'rotate-180',
                    )}
                />
            </Button>
            {open && (
                <ul className="grid animate-in gap-1.5 duration-300 fade-in-0 slide-in-from-top-1 motion-reduce:animate-none">
                    {entries.map((entry) => (
                        <EntryRow
                            key={entryTestId('tooth-entry', entry)}
                            entry={entry}
                            conditions={conditions}
                            editable={editable}
                            timeZone={timeZone}
                            onEdit={onEdit}
                            onRemove={onRemove}
                        />
                    ))}
                    {editable && entries.length > 1 && (
                        <li className="flex justify-end">
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                className="h-11 md:h-8"
                                data-test="clear-tooth-button"
                                onClick={onClear}
                            >
                                Kosongkan gigi ini
                            </Button>
                        </li>
                    )}
                </ul>
            )}
        </div>
    );
}
