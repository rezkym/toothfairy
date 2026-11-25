import type { RowData } from '@tanstack/react-table';
import {
    ChevronLeft,
    ChevronRight,
    ChevronsLeft,
    ChevronsRight,
} from 'lucide-react';
import { useId } from 'react';
import type { ReactNode } from 'react';
import {
    FIRST_PAGE_LABEL,
    LAST_PAGE_LABEL,
    NEXT_PAGE_LABEL,
    PAGE_SIZE_LABEL,
    pageOfLabel,
    PREVIOUS_PAGE_LABEL,
    rangeLabel,
} from '@/components/data-table/data-table-text';
import type { DataTableModel } from '@/components/data-table/use-data-table';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

/**
 * Pilihan "Baris per halaman" bawaan shadcn. Cermin backend `ListPagination::PER_PAGE_OPTIONS` (`app/Support/ListPagination.php`):
 * keduanya harus sama, ubah satu ubah keduanya. Nilai `per_page` di luar pilihan dijawab server dengan bawaan (10), jadi pemilih
 * selalu terisi. Terbesar = `ListPagination::MAX_PER_PAGE`.
 */
export const PAGE_SIZE_OPTIONS = [10, 20, 25, 30, 40, 50] as const;

type DataTablePaginationProps<TData extends RowData> = {
    /** Model `useDataTable` yang membawa paginator; tombol dan pemilih memakai fitur paginasi TanStack. */
    table: DataTableModel<TData>;
    /** `aria-label` nav, mis. "Halaman daftar persetujuan". */
    label: string;
    'data-test'?: string;
    /** Isi kiri pengganti rentang "1–10 dari 32", mis. ringkasan baris dipilih pada tabel berkolom pilih. */
    summary?: ReactNode;
};

/**
 * Paginasi Data Table (pola `DataTablePagination` docs shadcn, MIT): ringkasan di kiri, "Baris per halaman",
 * "Halaman x dari y", dan tombol pertama/sebelumnya/berikutnya/terakhir. Halaman dan jumlah baris dibaca dari `meta`
 * paginator server (`manualPagination`); perubahan dikirim lewat `onPaginationChange` `useDataTable` (query string
 * Inertia). Selalu tampil, termasuk satu halaman dan nol baris (tombol nonaktif). Ponsel: dua baris tanpa gulir samping;
 * tombol pertama/terakhir hanya mulai lg, seperti shadcn.
 */
export function DataTablePagination<TData extends RowData>({
    table,
    label,
    'data-test': testId,
    summary,
}: DataTablePaginationProps<TData>) {
    const pageSizeId = useId();
    const { instance, paginator } = table;

    if (!paginator) {
        return null;
    }

    const { pageIndex, pageSize } = instance.state.pagination;
    const { from, to, total } = paginator.meta;
    const canPrevious = instance.getCanPreviousPage();
    const canNext = instance.getCanNextPage();

    return (
        <nav
            data-slot="pagination"
            data-test={testId}
            aria-label={label}
            className="flex flex-col gap-3 pt-2 md:flex-row md:items-center md:justify-between"
        >
            <div
                data-slot="pagination-range"
                className="text-sm text-muted-foreground tabular-nums md:flex-1"
            >
                {summary ?? rangeLabel(from, to, total)}
            </div>
            <div className="flex flex-wrap items-center justify-between gap-x-6 gap-y-3 lg:gap-x-8">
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
                            className="w-20 tabular-nums"
                        >
                            <SelectValue placeholder={pageSize} />
                        </SelectTrigger>
                        <SelectContent side="top">
                            {PAGE_SIZE_OPTIONS.map((option) => (
                                <SelectItem key={option} value={String(option)}>
                                    {option}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
                <p
                    data-slot="pagination-page"
                    className="text-sm font-medium tabular-nums"
                >
                    {pageOfLabel(
                        pageIndex + 1,
                        Math.max(instance.getPageCount(), 1),
                    )}
                </p>
                <div className="flex items-center gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        className="hidden lg:flex"
                        aria-label={FIRST_PAGE_LABEL}
                        disabled={!canPrevious}
                        onClick={() => instance.firstPage()}
                    >
                        <ChevronsLeft aria-hidden />
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        aria-label={PREVIOUS_PAGE_LABEL}
                        disabled={!canPrevious}
                        onClick={() => instance.previousPage()}
                    >
                        <ChevronLeft aria-hidden />
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        aria-label={NEXT_PAGE_LABEL}
                        disabled={!canNext}
                        onClick={() => instance.nextPage()}
                    >
                        <ChevronRight aria-hidden />
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        className="hidden lg:flex"
                        aria-label={LAST_PAGE_LABEL}
                        disabled={!canNext}
                        onClick={() => instance.lastPage()}
                    >
                        <ChevronsRight aria-hidden />
                    </Button>
                </div>
            </div>
        </nav>
    );
}
