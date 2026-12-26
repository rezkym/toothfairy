/**
 * Satu langkah skala jarak dalam px, salinan token `--spacing` Tailwind (`0.25rem`). Disalin karena aturan muat kalender
 * butuh px sebelum halaman digambar; kesamaannya dengan token dijaga `spacing-px.test.tsx`.
 */
const SPACING_STEP_PX = 4;

/** Ukuran dalam px dari banyak langkah skala jarak (`h-8` = 8 langkah). */
export function spacingPx(steps: number): number {
    return steps * SPACING_STEP_PX;
}

/** Bila ukuran tidak terbaca, gunakan dasar 16 px yang sama dengan spacingPx (satu langkah = 0,25 rem). */
export function rootFontScale(fontSize: string): number {
    const basePx = SPACING_STEP_PX / 0.25;
    const scale = Number(fontSize.replace(/px$/, '')) / basePx;
    return Number.isFinite(scale) && scale > 0 ? scale : 1;
}
