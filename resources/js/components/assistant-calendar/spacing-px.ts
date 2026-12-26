/**
 * Satu langkah skala jarak dalam px, salinan token `--spacing` Tailwind (`0.25rem`). Disalin karena aturan muat kalender
 * butuh px sebelum halaman digambar; kesamaannya dengan token dijaga `spacing-px.test.tsx`.
 */
const SPACING_STEP_PX = 4;

/** Ukuran dalam px dari banyak langkah skala jarak (`h-8` = 8 langkah). */
export function spacingPx(steps: number): number {
    return steps * SPACING_STEP_PX;
}
