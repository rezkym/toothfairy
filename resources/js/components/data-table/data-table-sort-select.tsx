import type { RowData } from '@tanstack/react-table';
import { useId } from 'react';
import { columnTitle } from '@/components/data-table/data-table-column-header';
import type { DataTableModel } from '@/components/data-table/use-data-table';
import type { ActiveSort } from '@/components/data-table/data-table-query';
import {
    DEFAULT_ORDER_LABEL,
    SORT_BY_LABEL,
    sortOptionLabel,
} from '@/components/data-table/data-table-text';
import { Label } from '@/components/ui/label';
import { useTableLayout } from '@/components/ui/table-layout';
import { cn } from '@/lib/utils';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

const DEFAULT_VALUE = 'default';

/** Hanya di bawah ambang (layar 768px, atau lebar kolom 35rem pada layout container, D-330). */
const SORT_SELECT_CLASS = {
    viewport: 'md:hidden',
    container: '@table:hidden',
} as const;

type SortOption = { value: string; label: string; sort: ActiveSort | null };

const DIRECTIONS: ActiveSort['direction'][] = ['asc', 'desc'];

/**
 * Pengganti tombol urut di ponsel (<768px, `<thead>` sr-only): satu pilihan "Urutkan menurut" berisi urutan bawaan dan
 * tiap kolom yang dapat diurutkan, menaik dan menurun. Memakai mekanisme urut yang sama dengan tombol judul kolom.
 */
export function DataTableSortSelect<Row extends RowData>({
    table,
}: {
    table: DataTableModel<Row>;
}) {
    const triggerId = useId();
    const layout = useTableLayout();
    const options: SortOption[] = [
        { value: DEFAULT_VALUE, label: DEFAULT_ORDER_LABEL, sort: null },
        ...table.instance
            .getAllColumns()
            .filter((column) => column.getCanSort())
            .flatMap((column) =>
                DIRECTIONS.map((direction) => ({
                    value: `${column.id}:${direction}`,
                    label: sortOptionLabel(columnTitle(column), direction),
                    sort: { column: column.id, direction },
                })),
            ),
    ];

    if (options.length === 1) {
        return null;
    }

    const current = table.sort
        ? `${table.sort.column}:${table.sort.direction}`
        : DEFAULT_VALUE;

    return (
        <div
            className={cn(
                'grid min-w-0 flex-1 gap-2',
                SORT_SELECT_CLASS[layout],
            )}
        >
            <Label htmlFor={triggerId}>{SORT_BY_LABEL}</Label>
            <Select
                value={current}
                onValueChange={(value) =>
                    table.sortBy(
                        options.find((option) => option.value === value)
                            ?.sort ?? null,
                    )
                }
            >
                <SelectTrigger id={triggerId} className="w-full">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    {options.map(({ value, label }) => (
                        <SelectItem key={value} value={value}>
                            {label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </div>
    );
}
