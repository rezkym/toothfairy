import * as React from 'react';

import { cn } from '@/lib/utils';

type SwitchProps = Omit<
    React.ComponentProps<'button'>,
    'type' | 'role' | 'onChange'
> & {
    checked: boolean;
    onCheckedChange?: (checked: boolean) => void;
};

/**
 * Switch tanpa paket (D-183 a): `<button role="switch" aria-checked>`, Spasi/Enter bawaan tombol (design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis). Aktif
 * `--primary` (DESIGN.md aturan 3, `--primary` untuk aksi), mati latar kartu + tepi `--input` (≥3:1, design/02-design-tokens.md §4), nonaktif latar
 * `--muted`; arti selalu juga disampaikan teks di dekatnya. Cincin fokus D-114.
 */
function Switch({
    checked,
    onCheckedChange,
    disabled,
    className,
    ...props
}: SwitchProps) {
    return (
        <button
            type="button"
            role="switch"
            aria-checked={checked}
            data-slot="switch"
            data-state={checked ? 'checked' : 'unchecked'}
            disabled={disabled}
            onClick={() => onCheckedChange?.(!checked)}
            className={cn(
                'inline-flex h-6 w-11 shrink-0 cursor-pointer items-center rounded-full border p-0.5 transition-colors duration-150 disabled:cursor-not-allowed disabled:border-input disabled:bg-muted',
                'outline-hidden focus-visible:outline-solid focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring',
                checked
                    ? 'border-primary bg-primary'
                    : 'border-input bg-card',
                className,
            )}
            {...props}
        >
            <span
                aria-hidden
                className={cn(
                    'size-4 rounded-full transition-transform duration-150',
                    checked
                        ? 'translate-x-5 bg-card'
                        : 'translate-x-0 bg-muted-foreground',
                    disabled && 'bg-muted-foreground',
                )}
            />
        </button>
    );
}

export { Switch };
