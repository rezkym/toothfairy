import type { RowData } from '@tanstack/react-table';
import { useId } from 'react';
import type { ReactNode } from 'react';
import { PAGE_SIZE_OPTIONS } from '@/components/data-table/data-table-pagination';
import { DataTableSortSelect } from '@/components/data-table/data-table-sort-select';
import {
    PAGE_SIZE_LABEL,
    rangeLabel,
} from '@/components/data-table/data-table-text';
import type { DataTableModel } from '@/components/data-table/use-data-table';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

type DataTableInfoBarProps<TData extends RowData> = {
    /** Model `useDataTable` yang membawa paginator (rentang dan "Baris per halaman" memakai fitur paginasi TanStack). */
    table: DataTableModel<TData>;
    /** Isi kiri, mis. ringkasan "N dari M baris dipilih" pada tabel berkolom pilih. */
    summary?: ReactNode;
    /** "Urutkan menurut" (hanya ponsel) di kiri; matikan pada tabel kedua yang berbagi urutan. */
    showSortSelect?: boolean;
    'data-test'?: string;
};

/**
 * Bar info tepat di atas tabel berpaginasi (keputusan user 25 Nov 2026): kanan "1–10 dari 46 · Baris per halaman [10]",
 * kiri ringkasan pilihan dan, di ponsel, "Urutkan menurut". Jumlah baris tidak lagi di bawah tabel sehingga tidak perlu
 * menggulir. Di ponsel bar turun baris, tidak ada yang disembunyikan. Tidak dirender tanpa paginator.
 */
export function DataTableInfoBar<TData extends RowData>({
    table,
    summary,
    showSortSelect = true,
    'data-test': testId,
}: DataTableInfoBarProps<TData>) {
    const pageSizeId = useId();
    const { instance, paginator } = table;

    if (!paginator) {
        return null;
    }

    const { pageSize } = instance.state.pagination;
    const { from, to, total } = paginator.meta;

    return (
        <div
            data-test={testId}
            className="flex flex-wrap items-center justify-between gap-x-4 gap-y-3"
        >
            <div className="flex w-full min-w-0 flex-col gap-3 empty:hidden md:w-auto md:flex-row md:items-center">
                {showSortSelect && <DataTableSortSelect table={table} />}
                {summary}
            </div>
            <div className="ml-auto flex flex-wrap items-center justify-end gap-x-3 gap-y-2 text-sm">
                <p
                    data-slot="pagination-range"
                    className="text-muted-foreground tabular-nums"
                >
                    {rangeLabel(from, to, total)}
                </p>
                <span aria-hidden className="text-muted-foreground">
                    ·
                </span>
                <div className="flex items-center gap-2">
                    <Label htmlFor={pageSizeId} className="font-medium">
                        {PAGE_SIZE_LABEL}
                    </Label>
                    <Select
                        value={String(pageSize)}
                        onValueChange={(value) =>
                            instance.setPageSize(Number(value))
                        }
                    >
                        <SelectTrigger
                            id={pageSizeId}
                            className="w-20 bg-card text-base tabular-nums md:text-sm"
                        >
                            <SelectValue placeholder={pageSize} />
                        </SelectTrigger>
                        <SelectContent>
                            {PAGE_SIZE_OPTIONS.map((option) => (
                                <SelectItem
                                    key={option}
                                    value={String(option)}
                                    className="min-h-11 text-base md:min-h-10 md:text-sm"
                                >
                                    {option}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
            </div>
        </div>
    );
}
