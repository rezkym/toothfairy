import type { KeyboardEvent, Ref } from 'react';

import {
    entryAbbreviation,
    isInactiveCondition,
    sortEntries,
    toothAriaLabel,
    toothDetailLines,
} from '@/components/odontogram/odontogram-options';
import type {
    OdontogramDraftEntry,
    ToothConditionOption,
} from '@/components/odontogram/odontogram-options';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';

/**
 * Singkatan isi tombol: seluruh gigi didahulukan; kondisi berbeda lainnya diringkas "+N" di baris kedua agar muat di
 * tombol 40px (D-180 b).
 */
function AbbreviationText({
    entries,
    conditions,
}: {
    entries: OdontogramDraftEntry[];
    conditions: ToothConditionOption[];
}) {
    const labels = [
        ...new Set(
            entries.map((entry) => entryAbbreviation(entry, conditions)),
        ),
    ];

    if (labels.length === 0) {
        return null;
    }

    return (
        <span className="flex flex-col items-center leading-4">
            <span>{labels[0]}</span>
            {labels.length > 1 && <span>{`+${labels.length - 1}`}</span>}
        </span>
    );
}

/**
 * Tombol gigi (design/04 §12): 44×44 ponsel / 40×40 tablet-desktop, nomor gigi 12px di atas (rahang atas) atau bawah
 * (rahang bawah), singkatan kondisi + `aria-label` lengkap. Hover/fokus keyboard menampilkan teks lengkap di tooltip yang
 * melayang, sehingga gigi lain tidak bergeser (keputusan user D-180 b). Berisi = latar `--primary-soft` + tepi `--primary`
 * (bukan satu-satunya penanda: ada singkatan); kondisi tidak tersedia = tepi `--warning-solid` (D-180 e).
 */
export function ToothButton({
    toothNumber,
    jaw,
    entries,
    conditions,
    tabIndex,
    invalid = false,
    readOnly = false,
    onOpen,
    onKeyDown,
    ref,
}: {
    toothNumber: number;
    jaw: 'upper' | 'lower';
    entries: OdontogramDraftEntry[];
    conditions: ToothConditionOption[];
    tabIndex: number;
    invalid?: boolean;
    /** Hanya-baca (portal pasien, D-192 d): tanpa dialog dan tanpa tepi warning "tidak tersedia"; tooltip tetap. */
    readOnly?: boolean;
    onOpen?: (tooth: number) => void;
    onKeyDown: (event: KeyboardEvent<HTMLButtonElement>) => void;
    ref?: Ref<HTMLButtonElement>;
}) {
    const sorted = sortEntries(entries);
    const filled = sorted.length > 0;
    const warning =
        !readOnly &&
        sorted.some((entry) => isInactiveCondition(entry, conditions));
    const number = (
        <span className="text-xs leading-4 text-muted-foreground tabular-nums">
            {toothNumber}
        </span>
    );

    return (
        <div className="flex flex-col items-center gap-0.5">
            {jaw === 'upper' && number}
            <Tooltip>
                <TooltipTrigger asChild>
                    <button
                        ref={ref}
                        type="button"
                        data-test={`tooth-${toothNumber}`}
                        data-filled={filled}
                        data-warning={warning}
                        aria-label={toothAriaLabel(toothNumber, sorted)}
                        aria-invalid={invalid || undefined}
                        tabIndex={tabIndex}
                        onClick={
                            readOnly ? undefined : () => onOpen?.(toothNumber)
                        }
                        onKeyDown={onKeyDown}
                        className={cn(
                            'inline-flex size-11 shrink-0 items-center justify-center overflow-hidden rounded-lg border text-xs font-semibold whitespace-nowrap text-foreground transition-colors md:size-10',
                            'outline-hidden focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring focus-visible:outline-solid',
                            filled
                                ? 'border-primary bg-primary-soft'
                                : 'border-input bg-card hover:bg-accent',
                            warning && 'border-warning-solid bg-warning-soft',
                            invalid && 'border-danger-solid bg-danger-soft',
                        )}
                    >
                        <AbbreviationText
                            entries={sorted}
                            conditions={conditions}
                        />
                    </button>
                </TooltipTrigger>
                <TooltipContent side={jaw === 'upper' ? 'top' : 'bottom'}>
                    <p className="font-semibold">Gigi {toothNumber}</p>
                    {toothDetailLines(sorted).map((line) => (
                        <p key={line}>{line}</p>
                    ))}
                </TooltipContent>
            </Tooltip>
            {jaw === 'lower' && number}
        </div>
    );
}
