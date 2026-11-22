import type { CSSProperties, KeyboardEvent } from 'react';

import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { FOCUS_RING } from '@/components/odontogram/odontogram-style';

const ARROW_STEP: Record<string, number> = {
    ArrowDown: 1,
    ArrowRight: 1,
    ArrowUp: -1,
    ArrowLeft: -1,
};

/** Opasitas angka terjauh dan pengurangan per langkah jarak dari gigi aktif. */
const MIN_OPACITY = 0.3;
const OPACITY_STEP = 0.07;

/**
 * Skala nomor gigi: kolom angka kecil berjarak sama, gigi aktif dalam lingkaran putih berbayang dan selalu di tengah (daftar
 * bergeser halus); gigi berkondisi cukup angkanya lebih tegas. Vertikal di desktop, horizontal di layar sempit. Panah/klik
 * pindah gigi.
 */
export function ToothScale({
    teeth,
    active,
    recorded,
    style,
    onSelect,
}: {
    teeth: number[];
    active: number;
    recorded: Set<number>;
    style?: CSSProperties;
    onSelect: (tooth: number, focus: boolean) => void;
}) {
    const index = Math.max(0, teeth.indexOf(active));

    function onKeyDown(event: KeyboardEvent<HTMLButtonElement>, tooth: number) {
        const step = ARROW_STEP[event.key];

        if (step === undefined) {
            return;
        }

        event.preventDefault();
        const next = teeth[teeth.indexOf(tooth) + step];

        if (next !== undefined) {
            onSelect(next, true);
        }
    }

    return (
        <nav
            aria-label="Pilih gigi"
            className="odo-scale odo-enter relative h-14 overflow-hidden lg:h-full"
            style={{ ...style, '--odo-i': index } as CSSProperties}
        >
            <span
                aria-hidden="true"
                className="absolute top-1/2 left-1/2 size-10 -translate-x-1/2 -translate-y-1/2 rounded-full bg-card shadow-soft"
            />
            <ol className="odo-scale-list absolute flex lg:flex-col">
                {teeth.map((tooth, position) => (
                    <li key={tooth} className="size-11 shrink-0">
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            data-test={`tooth-scale-${tooth}`}
                            aria-current={tooth === active ? 'true' : undefined}
                            aria-label={`Gigi ${tooth}${recorded.has(tooth) ? ', ada kondisi' : ''}`}
                            tabIndex={tooth === active ? 0 : -1}
                            onClick={() => onSelect(tooth, false)}
                            onKeyDown={(event) => onKeyDown(event, tooth)}
                            style={{
                                opacity:
                                    tooth === active
                                        ? 1
                                        : Math.max(
                                              MIN_OPACITY,
                                              1 -
                                                  Math.abs(position - index) *
                                                      OPACITY_STEP,
                                          ),
                            }}
                            className={cn(
                                'relative size-11 rounded-full p-0 font-normal tabular-nums transition-[opacity,color] duration-500 hover:bg-transparent md:size-11',
                                FOCUS_RING,
                                tooth === active &&
                                    'text-sm font-semibold text-primary',
                                tooth !== active &&
                                    recorded.has(tooth) &&
                                    'text-xs font-semibold text-muted-foreground hover:text-foreground',
                                tooth !== active &&
                                    !recorded.has(tooth) &&
                                    'text-xs text-muted-foreground/55 hover:text-foreground',
                            )}
                        >
                            {tooth}
                        </Button>
                    </li>
                ))}
            </ol>
        </nav>
    );
}
