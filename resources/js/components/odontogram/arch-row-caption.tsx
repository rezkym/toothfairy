import { FlagLegendInline } from '@/components/odontogram/arch-flags';
import { ODONTOGRAM_MODES } from '@/components/odontogram/odontogram-options';
import type { OdontogramMode } from '@/components/odontogram/odontogram-options';

type Jaw = 'upper' | 'lower';

const jawText = (jaw: Jaw) =>
    jaw === 'upper' ? 'rahang atas' : 'rahang bawah';

const modeLabels = Object.fromEntries(
    ODONTOGRAM_MODES.map(({ value, label }) => [value, label]),
) as Record<OdontogramMode, string>;

/** Jenis gigi satu baris dari label mode (Permanen / Susu). */
const dentitionText = (primary: boolean) =>
    modeLabels[primary ? 'primary' : 'permanent'];

/** Label baris mode Campuran di kiri baris (desktop): jenis gigi + rahang, sejajar mahkota. */
export function RowCaption({ primary, jaw }: { primary: boolean; jaw: Jaw }) {
    return (
        <span
            data-test="odontogram-row-caption"
            className="pointer-events-none absolute top-1/2 right-full z-2 mr-3 hidden -translate-y-1/2 text-right text-xs leading-4 md:grid"
        >
            <span className="font-semibold text-foreground">
                {dentitionText(primary)}
            </span>
            <span className="text-muted-foreground">{jawText(jaw)}</span>
        </span>
    );
}

/**
 * Judul baris ponsel (bingkai bergulir): menempel di kiri saat digulir, menggantikan label kolom kiri. Memuat jenis gigi
 * (mode Campuran) dan/atau keterangan baris titik.
 */
export function RowCaptionMobile({
    primary,
    jaw,
    showDentition,
    showFlags,
}: {
    primary: boolean;
    jaw: Jaw;
    showDentition: boolean;
    showFlags: boolean;
}) {
    return (
        <div
            data-test="odontogram-row-caption-mobile"
            className="sticky left-3 flex w-max flex-wrap items-center gap-x-3 gap-y-1 text-xs leading-4 md:hidden"
        >
            {showDentition && (
                <span>
                    <span className="font-semibold">
                        {dentitionText(primary)}
                    </span>
                    <span className="text-muted-foreground">
                        {` · ${jawText(jaw)}`}
                    </span>
                </span>
            )}
            {showFlags && <FlagLegendInline />}
        </div>
    );
}
