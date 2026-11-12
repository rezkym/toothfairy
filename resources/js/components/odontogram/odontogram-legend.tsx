import { conditionAbbreviation } from '@/components/odontogram/odontogram-options';
import type { ToothConditionOption } from '@/components/odontogram/odontogram-options';

/**
 * Legenda "Keterangan" di bawah grafik (design/04 §12, D-12, D-180 b): singkatan + label lengkap semua kondisi aktif,
 * ditambah kondisi tidak tersedia yang masih tampil di grafik ("(tidak tersedia)", D-180 e). Warna klinik tidak dipakai.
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
        })),
        ...inactiveLabels.map((label) => ({
            key: `inactive-${label}`,
            abbreviation: conditionAbbreviation({ label }),
            label: `${label} (tidak tersedia)`,
        })),
    ];

    return (
        <section data-test="odontogram-legend" className="grid gap-2">
            <h3 className="text-base font-semibold">Keterangan</h3>
            <ul className="grid gap-x-4 gap-y-1 text-sm sm:grid-cols-2 lg:grid-cols-3">
                {items.map((item) => (
                    <li key={item.key} className="flex gap-2">
                        <span className="w-9 shrink-0 font-semibold">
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
