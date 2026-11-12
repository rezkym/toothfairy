import { ODONTOGRAM_MODES } from '@/components/odontogram/odontogram-options';
import type { OdontogramMode } from '@/components/odontogram/odontogram-options';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';

/**
 * Pengalih "Jenis gigi" Permanen/Susu/Campuran (segmented control kecil, design/04 §12, PRD ODONTO-01, D-180 a): hanya
 * tampilan, tidak disimpan; pilihan aktif tidak bisa dikosongkan.
 */
export function OdontogramModeSwitch({
    mode,
    onChange,
}: {
    mode: OdontogramMode;
    onChange: (mode: OdontogramMode) => void;
}) {
    return (
        <ToggleGroup
            type="single"
            variant="outline"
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
                    className="h-11 px-4 data-[state=on]:bg-primary-soft data-[state=on]:font-semibold data-[state=on]:text-foreground md:h-10"
                >
                    {item.label}
                </ToggleGroupItem>
            ))}
        </ToggleGroup>
    );
}
