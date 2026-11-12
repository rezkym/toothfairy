import { useRef, useState } from 'react';
import type { KeyboardEvent } from 'react';

import { odontogramLayout } from '@/components/odontogram/odontogram-options';
import type {
    OdontogramDraftEntry,
    OdontogramMode,
    ToothConditionOption,
} from '@/components/odontogram/odontogram-options';
import { ToothButton } from '@/components/odontogram/tooth-button';
import { TooltipProvider } from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';

/**
 * Grafik odontogram (design/04 §12, D-180 a): baris FDI per mode, tiap baris dua kuadran berlabel dipisah garis tengah;
 * bingkai bergulir horizontal sendiri di ponsel (ODONTO-08). Keyboard: roving tabindex — satu gigi masuk urutan Tab,
 * panah kiri/kanan berpindah gigi dalam urutan visual baris demi baris (design/07 §5).
 */
export function OdontogramChart({
    mode,
    entries,
    conditions,
    invalidTeeth = [],
    readOnly = false,
    onOpenTooth,
}: {
    mode: OdontogramMode;
    entries: OdontogramDraftEntry[];
    conditions: ToothConditionOption[];
    invalidTeeth?: number[];
    /** Hanya-baca (portal pasien, D-192 d): gigi tidak membuka dialog; tooltip dan navigasi panah tetap. */
    readOnly?: boolean;
    onOpenTooth?: (tooth: number) => void;
}) {
    const rows = odontogramLayout(mode);
    const order = rows.flatMap((row) =>
        row.quadrants.flatMap((quadrant) => quadrant.teeth),
    );
    const [active, setActive] = useState(order[0]);
    const current = order.includes(active) ? active : order[0];
    const buttons = useRef(new Map<number, HTMLButtonElement>());

    function move(event: KeyboardEvent<HTMLButtonElement>, tooth: number) {
        const step = { ArrowRight: 1, ArrowLeft: -1 }[event.key];

        if (step === undefined) {
            return;
        }

        event.preventDefault();
        const next = order[order.indexOf(tooth) + step];

        if (next !== undefined) {
            setActive(next);
            buttons.current.get(next)?.focus();
        }
    }

    return (
        <TooltipProvider>
            <div
                role="group"
                aria-label="Grafik odontogram"
                data-test="odontogram-chart"
                className="overflow-x-auto py-1"
            >
                <div className="mx-auto grid w-max gap-3">
                    {rows.map((row) => (
                        <div key={row.quadrants[0].teeth[0]} className="flex">
                            {row.quadrants.map((quadrant, side) => (
                                <div
                                    key={quadrant.label}
                                    role="group"
                                    aria-label={quadrant.label}
                                    className={cn(
                                        'flex flex-1 gap-1 md:gap-0.5',
                                        side === 0
                                            ? 'justify-end border-r border-input pr-1.5'
                                            : 'justify-start pl-1.5',
                                    )}
                                >
                                    {quadrant.teeth.map((tooth) => (
                                        <ToothButton
                                            key={tooth}
                                            ref={(element) => {
                                                if (element === null) {
                                                    buttons.current.delete(
                                                        tooth,
                                                    );
                                                } else {
                                                    buttons.current.set(
                                                        tooth,
                                                        element,
                                                    );
                                                }
                                            }}
                                            toothNumber={tooth}
                                            jaw={row.jaw}
                                            entries={entries.filter(
                                                (entry) =>
                                                    entry.tooth_number ===
                                                    tooth,
                                            )}
                                            conditions={conditions}
                                            invalid={invalidTeeth.includes(
                                                tooth,
                                            )}
                                            tabIndex={
                                                tooth === current ? 0 : -1
                                            }
                                            readOnly={readOnly}
                                            onOpen={(number) => {
                                                setActive(number);
                                                onOpenTooth?.(number);
                                            }}
                                            onKeyDown={(event) =>
                                                move(event, tooth)
                                            }
                                        />
                                    ))}
                                </div>
                            ))}
                        </div>
                    ))}
                </div>
            </div>
        </TooltipProvider>
    );
}
