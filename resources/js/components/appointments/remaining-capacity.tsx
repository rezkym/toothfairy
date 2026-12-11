type RemainingCapacityProps = {
    remaining: number;
    capacity: number;
};

/**
 * Sisa kuota kartu sesi (domains/04-booking/ui.md §3.1): "3 dari 5" 16px/600 `tabular-nums` + label "sisa kuota" 12px abu.
 * Sisa negatif (data terlanjur melebihi kapasitas, D-105) dijepit 0 hanya di tampilan [D-107 butir 3d].
 */
export function RemainingCapacity({
    remaining,
    capacity,
}: RemainingCapacityProps) {
    return (
        <span className="flex shrink-0 flex-col items-end text-right">
            <span className="text-base leading-6 font-semibold tabular-nums">
                {Math.max(remaining, 0)} dari {capacity}
            </span>
            <span className="text-xs leading-4 text-muted-foreground">
                sisa kuota
            </span>
        </span>
    );
}
