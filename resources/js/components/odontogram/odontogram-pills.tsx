import { useRef, useState } from 'react';
import type { ReactNode, RefObject } from 'react';

import { useSlidingIndicator } from '@/components/odontogram/use-sliding-indicator';
import { cn } from '@/lib/utils';

/**
 * Modalitas interaksi terakhir di dokumen (keyboard/penunjuk), dicatat sekali saat modul dimuat (pendengar global,
 * tidak dilepas). Dipakai agar cincin fokus pil hanya muncul dari keyboard (Tab masuk maupun panah), bukan setelah klik.
 */
let lastModality: 'keyboard' | 'pointer' = 'pointer';

if (typeof document !== 'undefined') {
    document.addEventListener(
        'keydown',
        () => (lastModality = 'keyboard'),
        true,
    );
    document.addEventListener(
        'pointerdown',
        () => (lastModality = 'pointer'),
        true,
    );
}

/**
 * Kelas bersama pil: pil kecil terpisah membulat penuh (32px desktop, teks 13px; 44px target sentuh di
 * ponsel), putih dengan teks tinta; aktif = satu warna aksi solid dengan teks putih, sama untuk semua kelompok.
 */
const PILL_ITEM =
    'relative inline-flex h-11 shrink-0 cursor-pointer items-center justify-center rounded-full border border-input bg-card px-4 text-sm font-medium whitespace-nowrap text-foreground transition-colors duration-300 select-none hover:text-primary lg:h-8 lg:px-3.5 lg:text-(length:--odo-text-label)';

const PILL_ACTIVE_TEXT = 'border-primary text-primary-foreground';

/** Latar pil aktif (dipasang sekali per kelompok, di belakang teks pil). */
function PillIndicator({
    indicatorRef,
}: {
    indicatorRef: RefObject<HTMLSpanElement | null>;
}) {
    return (
        <span
            ref={indicatorRef}
            aria-hidden="true"
            className="pointer-events-none absolute left-0 z-1 origin-left rounded-full bg-primary opacity-0"
        />
    );
}

/**
 * Kelompok pil radio native: nama aksesibel kelompok, panah kiri/kanan bawaan radio, fokus keyboard terlihat.
 */
export type PillRadioGroupProps<T extends string> = {
    label: string;
    name: string;
    value: T;
    options: { value: T; label: ReactNode; disabled?: boolean }[];
    onChange: (value: T) => void;
    testId?: string;
    className?: string;
};

export function PillRadioGroup<T extends string>({
    label,
    name,
    value,
    options,
    onChange,
    testId,
    className,
}: PillRadioGroupProps<T>) {
    const container = useRef<HTMLDivElement>(null);
    const indicator = useSlidingIndicator(container, value);
    // Klik label radio memicu :focus-visible di Chrome sehingga cincin tampak ganda.
    // Cincin hanya bila interaksi terakhir dari keyboard (Tab masuk atau panah).
    const [keyboard, setKeyboard] = useState(false);

    return (
        <div
            ref={container}
            role="radiogroup"
            aria-label={label}
            data-test={testId}
            onPointerDown={() => setKeyboard(false)}
            onKeyDown={() => setKeyboard(true)}
            onFocus={() => setKeyboard(lastModality === 'keyboard')}
            className={cn(
                'relative flex shrink-0 items-center gap-2',
                className,
            )}
        >
            <PillIndicator indicatorRef={indicator} />
            {options.map((option) => (
                <label
                    key={option.value}
                    data-pill-active={option.value === value}
                    data-test={
                        testId === undefined
                            ? undefined
                            : `${testId}-${option.value}`
                    }
                    className={cn(
                        PILL_ITEM,
                        keyboard &&
                            'has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-ring has-focus-visible:outline-solid',
                        option.value === value &&
                            cn(
                                PILL_ACTIVE_TEXT,
                                'hover:text-primary-foreground',
                            ),
                        option.disabled && 'cursor-not-allowed opacity-50',
                    )}
                >
                    <input
                        type="radio"
                        name={name}
                        value={option.value}
                        checked={option.value === value}
                        disabled={option.disabled}
                        onChange={() => onChange(option.value)}
                        className="sr-only"
                    />
                    <span className="relative z-2">{option.label}</span>
                </label>
            ))}
        </div>
    );
}
