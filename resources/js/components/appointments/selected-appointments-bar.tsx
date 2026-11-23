import type { ReactNode } from 'react';
import {
    SELECTED_BAR_LABEL,
    selectedCountText,
} from '@/components/appointments/selected-appointments-text';
import { Card } from '@/components/ui/card';

/**
 * Bilah aksi massal (D-271): tampil hanya bila ada baris terpilih; "{n} dipilih" dan tombol aksi dari pemanggil. Bukan
 * live region: polling antrean tidak boleh memicu pengumuman (D-158).
 */
export function SelectedAppointmentsBar({
    count,
    children,
}: {
    count: number;
    children: ReactNode;
}) {
    if (count === 0) {
        return null;
    }

    return (
        <Card
            role="region"
            aria-label={SELECTED_BAR_LABEL}
            data-test="selected-appointments-bar"
            className="flex-col gap-3 p-3 md:flex-row md:items-center md:justify-between md:p-3"
        >
            <p className="text-sm font-medium tabular-nums">
                {selectedCountText(count)}
            </p>
            <div className="flex flex-col gap-2 md:flex-row">{children}</div>
        </Card>
    );
}
