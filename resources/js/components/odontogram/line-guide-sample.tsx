import type { DetailLine } from '@/components/odontogram/line-guide-items';

const STROKE_WIDTH = 1.5;
const SCALE_STROKE_WIDTH = 1;
const SCALE_DASH = '3 3';

/** Bentuk sampel kecil per unsur (viewBox 28 × 14); kelas warna sama dengan gambar di gigi. */
const CURVES = {
    gum: { d: 'M1 4C8 4 9 10 14 10S20 4 27 4', className: 'odo-line-gum' },
    bone: { d: 'M1 3C7 3 8 12 14 12S21 3 27 3', className: 'odo-line-bone' },
} as const;

const BAND_PATH = 'M1 3C7 3 9 6 14 6S21 3 27 3C21 3 20 13 14 13S7 3 1 3Z';
const SCALE_LINES = ['M0 3H28', 'M0 8H28', 'M0 13H28'];

/** Sampel garis kecil yang sama dengan gambar di gigi (warna, ketebalan, putus-putus). */
export function LineSample({ line }: { line: DetailLine }) {
    return (
        <svg
            aria-hidden="true"
            viewBox="0 0 28 14"
            className="h-3.5 w-7 shrink-0 overflow-visible"
        >
            {(line === 'gum' || line === 'bone') && (
                <path
                    d={CURVES[line].d}
                    fill="none"
                    strokeWidth={STROKE_WIDTH}
                    strokeLinecap="round"
                    className={CURVES[line].className}
                />
            )}
            {line === 'band' && (
                <path d={BAND_PATH} className="fill-info-border/80" />
            )}
            {line === 'scale' && (
                <g
                    fill="none"
                    strokeWidth={SCALE_STROKE_WIDTH}
                    strokeDasharray={SCALE_DASH}
                    className="stroke-muted-foreground/45"
                >
                    {SCALE_LINES.map((d) => (
                        <path key={d} d={d} />
                    ))}
                </g>
            )}
        </svg>
    );
}
