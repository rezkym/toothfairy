import type { CSSProperties } from 'react';

import { cn } from '@/lib/utils';

const CHIP_TONE = {
    invalid: 'border-danger-solid bg-danger-soft',
    warning: 'border-warning-solid bg-warning-soft',
    normal: 'border-glass-border bg-card',
};

function chipTone(invalid: boolean, warning: boolean): string {
    if (invalid) {
        return CHIP_TONE.invalid;
    }

    return warning ? CHIP_TONE.warning : CHIP_TONE.normal;
}

/**
 * Chip singkatan di dalam tombol: isi teks tombol = singkatan saja (kontrak D-180 b; nomor gigi di luar tombol), kondisi
 * lain diringkas "+N". Chip berada di slotnya sendiri (di luar gambar gigi, di sisi akar), agar gambar gigi dan garis
 * gusi tetap terlihat.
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

    return (
        <span
            className={cn(
                'odo-chip relative z-10 inline-flex h-(--odo-chip-slot) items-center gap-0.5 rounded-full border px-1 text-xs leading-4 font-semibold whitespace-nowrap text-foreground tabular-nums shadow-soft',
                chipTone(invalid, warning),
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

/** Slot chip setinggi tetap (kosong bila tanpa kondisi) agar gigi satu baris tetap sejajar. */
export function AbbreviationChipSlot({
    flip,
    ...chip
}: {
    flip: boolean;
    labels: string[];
    color: string | null;
    warning: boolean;
    invalid: boolean;
}) {
    return (
        <span
            className={cn(
                'flex h-(--odo-chip-slot) items-center justify-center',
                flip ? 'mt-0.5' : 'mb-0.5',
            )}
        >
            <AbbreviationChip {...chip} />
        </span>
    );
}
