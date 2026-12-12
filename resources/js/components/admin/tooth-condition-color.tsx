import type { CSSProperties } from 'react';

/** Format `tooth_conditions.color` (domains/07-odontogram/data.md §1.1, D-215): hanya `#RRGGBB`; regex sama dengan server. */
const COLOR_PATTERN = /^#[0-9A-Fa-f]{6}$/;

export function isValidConditionColor(value: string): boolean {
    return COLOR_PATTERN.test(value);
}

/**
 * Kotak warna 16px. Warna kondisi adalah NILAI DATA klinik (D-12, domains/07-odontogram/ui.md §3.2), bukan gaya UI: satu-satunya nilai
 * tak-token adalah variabel CSS `--condition-color` dari DB, sudah divalidasi `#RRGGBB` di server dan dicek ulang di
 * sini oleh pemanggil (pengecualian terbatas aturan token, D-215). Tepi `border-input` menjaga warna pucat tetap terlihat.
 */
export function ToothConditionSwatch({ color }: { color: string }) {
    return (
        <span
            aria-hidden="true"
            data-test="tooth-condition-swatch"
            className="size-4 shrink-0 rounded-sm border border-input bg-(--condition-color)"
            style={{ '--condition-color': color } as CSSProperties}
        />
    );
}

/**
 * Sel warna tabel/daftar: kotak + nilai hex tertulis (warna tidak berdiri sendiri, WCAG 1.4.1); kosong = "Belum diatur"
 * (domains/07-odontogram/ui.md §3.9); nilai tidak sah hanya tampil sebagai teks tanpa kotak.
 */
export function ToothConditionColor({ color }: { color: string | null }) {
    if (!color) {
        return <span className="text-muted-foreground">Belum diatur</span>;
    }

    return (
        <span className="inline-flex items-center gap-2">
            {isValidConditionColor(color) && (
                <ToothConditionSwatch color={color} />
            )}
            <span className="tabular-nums">{color}</span>
        </span>
    );
}
