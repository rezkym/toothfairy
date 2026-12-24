import type { CSSProperties } from 'react';

import { BreakableLabel } from '@/components/odontogram/breakable-label';
import { WHOLE_TOOTH_LABEL } from '@/components/odontogram/odontogram-options';
import {
    conditionColorStyle,
    FOCUS_RING_WITHIN,
} from '@/components/odontogram/odontogram-style';
import { toothInfo } from '@/components/odontogram/tooth-anatomy';
import type { SurfaceKey } from '@/components/odontogram/tooth-anatomy';
import { cn } from '@/lib/utils';

/** Mesial selalu di sisi garis tengah, mengikuti gambar gigi: gigi kiri pasien tampil di kanan layar → mesial di kiri. */
export function surfaceSides(tooth: number): [SurfaceKey, SurfaceKey] {
    return toothInfo(tooth).side === 'left'
        ? ['mesial', 'distal']
        : ['distal', 'mesial'];
}

export type DraftScope = 'whole' | 'surfaces';

const SCOPES: { value: DraftScope; label: string }[] = [
    { value: 'whole', label: WHOLE_TOOTH_LABEL },
    { value: 'surfaces', label: 'Per permukaan' },
];

/** "Seluruh gigi" / "Per permukaan" (`surface = null` atau daftar permukaan); radio native (D-261). */
export function ScopeSwitch({
    scope,
    onChange,
    className,
}: {
    scope: DraftScope;
    onChange: (scope: DraftScope) => void;
    className?: string;
}) {
    return (
        <div
            role="radiogroup"
            aria-label="Cakupan kondisi"
            className={cn(
                'grid w-full max-w-72 grid-cols-2 gap-1 rounded-full bg-tab-strip p-1 shadow-soft',
                className,
            )}
        >
            {SCOPES.map(({ value, label }) => (
                <label
                    key={value}
                    className={cn(
                        'flex min-h-11 cursor-pointer items-center justify-center rounded-full px-3 text-sm font-medium transition-colors duration-300 md:min-h-10',
                        FOCUS_RING_WITHIN,
                        scope === value
                            ? 'bg-tab-active text-primary-foreground shadow-tab'
                            : 'text-muted-foreground hover:text-foreground',
                    )}
                >
                    <input
                        type="radio"
                        name="surface-scope"
                        value={value}
                        checked={scope === value}
                        onChange={() => onChange(value)}
                        className="sr-only"
                    />
                    {label}
                </label>
            ))}
        </div>
    );
}

/**
 * Tahap kotak permukaan (di ponsel `hidden`/`empty` tidak mengambil tempat, odontogram.css): `hidden` = belum ada (gigi baru dibuka), `empty` = kotak putus-putus kosong muncul setelah kategori
 * dipilih, `ready` = berlabel dan bisa dipilih setelah kondisi dipilih.
 */
export type SurfaceStage = 'hidden' | 'empty' | 'ready';

/**
 * Kotak permukaan: ≥ 44px di ponsel, garis putus-putus tipis; terpilih = isian koral lembut + teks merah dengan animasi
 * "pop"; titik warna = permukaan ini sudah punya kondisi tercatat. Checkbox native agar bisa dipakai keyboard. Tahap
 * `hidden`/`empty` tidak bisa difokus dan tidak dibacakan (inert).
 */
export function SurfaceCard({
    surface,
    label,
    checked,
    dimmed,
    recordedColor,
    stage = 'ready',
    order = 0,
    className,
    onToggle,
}: {
    surface: SurfaceKey;
    label: string;
    checked: boolean;
    dimmed: boolean;
    recordedColor: string | null;
    stage?: SurfaceStage;
    /** Urutan muncul (stagger, variabel CSS `--odo-i`). */
    order?: number;
    className?: string;
    onToggle: (surface: SurfaceKey) => void;
}) {
    const ready = stage === 'ready';

    return (
        <label
            data-test={`surface-${surface}`}
            data-checked={checked}
            data-stage={stage}
            aria-hidden={ready ? undefined : true}
            inert={!ready}
            style={{ '--odo-i': order } as CSSProperties}
            className={cn(
                'odo-surface-card relative flex min-h-11 min-w-20 cursor-pointer items-center justify-center rounded-2xl border border-dashed px-2 py-2 text-center text-sm leading-tight font-medium select-none md:min-h-10',
                FOCUS_RING_WITHIN,
                checked
                    ? 'border-solid border-danger-border bg-brand-pink-soft font-semibold text-danger-foreground shadow-soft'
                    : 'border-muted-foreground/45 bg-card/40 text-muted-foreground hover:border-muted-foreground/70 hover:bg-card/80 hover:text-foreground',
                dimmed && !checked && 'opacity-75',
                className,
            )}
        >
            <input
                type="checkbox"
                name="surfaces"
                value={surface}
                checked={checked}
                onChange={() => onToggle(surface)}
                className="sr-only"
            />
            <span className="odo-surface-label break-words">
                <BreakableLabel text={label} />
            </span>
            {recordedColor !== null && (
                <span
                    aria-hidden="true"
                    className="absolute -top-1 -right-1 size-3 rounded-full border-2 border-card bg-(--condition-color) shadow-soft"
                    style={conditionColorStyle(recordedColor)}
                />
            )}
        </label>
    );
}
