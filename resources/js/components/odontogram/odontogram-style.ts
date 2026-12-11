import type { CSSProperties } from 'react';

/** Cincin fokus design/06-accessibility.md §Fokus keyboard (2px `--ring` berjarak 2px, D-114) untuk kontrol native odontogram. */
export const FOCUS_RING =
    'outline-hidden focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring focus-visible:outline-solid';

/** Cincin fokus untuk `<label>` yang membungkus input radio/checkbox tersembunyi (fokus ada di input). */
export const FOCUS_RING_WITHIN =
    'has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-ring has-focus-visible:outline-solid';

/** Warna seleksi sementara (koral lembut berdenyut), token `--odo-pending` di odontogram.css. */
export const PENDING_COLOR = 'var(--odo-pending)';

/** Batas wadah dan latar panel di dalam kartu panggung (token `--odo-surface-border`, dua isyarat: batas + latar). */
export const PANEL_BORDER = 'border border-(--odo-surface-border)';

/** Jeda animasi masuk (`odo-enter`) lewat variabel CSS `--odo-delay` (pengecualian `style`, D-261). */
export function enterDelay(milliseconds: number): CSSProperties {
    return { '--odo-delay': `${milliseconds}ms` } as CSSProperties;
}

/** Warna klinik atau token sebagai variabel `--condition-color` untuk kelas `bg-(--condition-color)` (D-228). */
export function conditionColorStyle(color: string): CSSProperties {
    return { '--condition-color': color } as CSSProperties;
}

/** Kembalikan fokus ke tombol gigi grafik (`data-test="tooth-<n>"`). */
export function focusToothButton(tooth: number): void {
    document
        .querySelector<HTMLElement>(`[data-test="tooth-${tooth}"]`)
        ?.focus();
}
