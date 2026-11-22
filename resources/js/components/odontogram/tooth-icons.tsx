import type { CSSProperties } from 'react';

import { cn } from '@/lib/utils';

export type ToothIconVariant =
    | 'reset'
    | 'missing'
    | 'pathology'
    | 'restoration'
    | 'healthy'
    | 'other'
    | 'condition';

const TOOTH =
    'M7 3C4.8 3 3 4.8 3 7.3c0 2.2.8 3.6 1.5 5.4.6 1.6.7 3.4 1.2 5.6.3 1.4.9 2.7 1.9 2.7 1.3 0 1.4-2.2 1.8-4 .3-1.4.8-2.5 2.6-2.5s2.3 1.1 2.6 2.5c.4 1.8.5 4 1.8 4 1 0 1.6-1.3 1.9-2.7.5-2.2.6-4 1.2-5.6.7-1.8 1.5-3.2 1.5-5.4C21 4.8 19.2 3 17 3c-1.9 0-2.9 1-5 1S8.9 3 7 3Z';

/**
 * Ikon garis gigi buatan sendiri untuk kartu panel. Varian menambah tanda kecil: kilau
 * (kosongkan), centang (hilang), garis gusi (patologi), tambalan (restorasi). `color` = isian lembut warna kondisi.
 */
export type ToothIconProps = {
    variant: ToothIconVariant;
    color?: string;
    className?: string;
};

export function ToothIcon({ variant, color, className }: ToothIconProps) {
    return (
        <svg
            aria-hidden="true"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth="1.5"
            strokeLinecap="round"
            strokeLinejoin="round"
            className={cn('size-7 shrink-0', className)}
        >
            <path
                d={TOOTH}
                strokeDasharray={variant === 'missing' ? '2.2 2.2' : undefined}
                className={color ? 'odo-icon-fill' : undefined}
                style={
                    color
                        ? ({ '--condition-color': color } as CSSProperties)
                        : undefined
                }
            />
            {variant === 'reset' && <path d="M19.5 .8v3.4M17.8 2.5h3.4" />}
            {variant === 'missing' && <path d="M8.5 9.5l2.4 2.4 4.6-4.6" />}
            {variant === 'pathology' && (
                <path d="M1.5 13c1.8 0 2.7-1.8 4.5-1.8S8.7 13 10.5 13s2.7-1.8 4.5-1.8 2.7 1.8 4.5 1.8 1.8-.6 3-1" />
            )}
            {variant === 'restoration' && (
                <path d="M6.5 6.2c1.6.9 3.5 1.3 5.5 1.3s3.9-.4 5.5-1.3" />
            )}
            {variant === 'healthy' && (
                <path d="M7.5 6.5c.5-1 1.3-1.5 2.3-1.6" />
            )}
            {variant === 'other' && (
                <path d="M9 8.5h.01M12 8.5h.01M15 8.5h.01" strokeWidth="2.2" />
            )}
        </svg>
    );
}
