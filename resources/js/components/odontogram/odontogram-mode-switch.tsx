import { useRef } from 'react';

import { ODONTOGRAM_MODES } from '@/components/odontogram/odontogram-options';
import type { OdontogramMode } from '@/components/odontogram/odontogram-options';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { useSlidingIndicator } from '@/components/odontogram/use-sliding-indicator';
import { cn } from '@/lib/utils';

/**
 * Pengalih "Jenis gigi" Permanen/Susu/Campuran (PRD ODONTO-01, D-180 a): hanya tampilan. Kontrol SEKUNDER — teks tenang
 * tanpa isian, aktif = tinta tebal dengan garis bawah meluncur (bukan pil), agar tidak bersaing dengan pil tampilan/lapisan.
 * Target sentuh 44px di ponsel dan 40px mulai 768px (D-251 butir 4); pilihan aktif tidak bisa dikosongkan.
 */
export function OdontogramModeSwitch({
    mode,
    onChange,
    className,
}: {
    mode: OdontogramMode;
    onChange: (mode: OdontogramMode) => void;
    className?: string;
}) {
    const container = useRef<HTMLDivElement>(null);
    const indicator = useSlidingIndicator(container, mode, 'underline');

    return (
        <div
            ref={container}
            className={cn('relative w-max shrink-0', className)}
        >
            <span
                ref={indicator}
                aria-hidden="true"
                className="pointer-events-none absolute left-0 z-1 origin-left rounded-full bg-foreground opacity-0"
            />
            <ToggleGroup
                type="single"
                aria-label="Jenis gigi"
                data-test="odontogram-mode"
                value={mode}
                onValueChange={(value) => {
                    const next = ODONTOGRAM_MODES.find(
                        (item) => item.value === value,
                    );

                    if (next !== undefined) {
                        onChange(next.value);
                    }
                }}
                className="w-max"
            >
                {ODONTOGRAM_MODES.map((item) => (
                    <ToggleGroupItem
                        key={item.value}
                        value={item.value}
                        data-pill-active={item.value === mode}
                        className="h-11 rounded-full bg-transparent px-4 text-(length:--odo-text-label) font-medium text-muted-foreground shadow-none first:rounded-full last:rounded-full hover:bg-transparent hover:text-foreground focus:z-auto focus-visible:z-auto data-[state=on]:bg-transparent data-[state=on]:font-semibold data-[state=on]:text-foreground md:h-10"
                    >
                        {item.label}
                    </ToggleGroupItem>
                ))}
            </ToggleGroup>
        </div>
    );
}
