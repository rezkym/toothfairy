import {
    isValidConditionColor,
    ToothConditionSwatch,
} from '@/components/admin/tooth-condition-color';
import { conditionAbbreviation } from '@/components/odontogram/odontogram-options';
import type { ToothConditionOption } from '@/components/odontogram/odontogram-options';

/**
 * Legenda "Keterangan" di bawah grafik (design/04 §12, D-12, D-180 b): singkatan + label lengkap semua kondisi aktif,
 * ditambah kondisi tidak tersedia yang masih tampil di grafik ("(tidak tersedia)", D-180 e). Warna klinik (D-220 (7), D-228 e):
 * kotak `ToothConditionSwatch` di depan singkatan untuk warna sah; slot `size-4` (kosong bila tanpa warna) hanya ada bila
 * minimal satu kondisi bewarna sah, agar kolom singkatan tetap sejajar. Kolom singkatan `w-12` (48px) agar simbol 4
 * karakter (D-227) tidak menempel ke label (D-230 butir 2).
 */
export function OdontogramLegend({
    conditions,
    inactiveLabels,
}: {
    conditions: ToothConditionOption[];
    inactiveLabels: string[];
}) {
    const items = [
        ...conditions.map((condition) => ({
            key: `active-${condition.id}`,
            abbreviation: conditionAbbreviation(condition),
            label: condition.label,
            color:
                condition.color && isValidConditionColor(condition.color)
                    ? condition.color
                    : null,
        })),
        ...inactiveLabels.map((label) => ({
            key: `inactive-${label}`,
            abbreviation: conditionAbbreviation({ label }),
            label: `${label} (tidak tersedia)`,
            color: null,
        })),
    ];
    const hasColor = items.some((item) => item.color !== null);

    return (
        <section data-test="odontogram-legend" className="grid gap-2">
            <h3 className="text-base font-semibold">Keterangan</h3>
            <ul className="grid gap-x-4 gap-y-1 text-sm sm:grid-cols-2 lg:grid-cols-3">
                {items.map((item) => (
                    <li key={item.key} className="flex gap-2">
                        {hasColor && (
                            <span
                                aria-hidden="true"
                                className="mt-0.5 flex size-4 shrink-0"
                            >
                                {item.color !== null && (
                                    <ToothConditionSwatch color={item.color} />
                                )}
                            </span>
                        )}
                        <span className="w-12 shrink-0 font-semibold">
                            {item.abbreviation}
                        </span>
                        <span className="min-w-0 break-words text-muted-foreground">
                            {item.label}
                        </span>
                    </li>
                ))}
            </ul>
        </section>
    );
}
