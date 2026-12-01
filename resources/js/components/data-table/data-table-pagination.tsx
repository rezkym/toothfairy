import type { RowData } from '@tanstack/react-table';
import {
    ChevronLeft,
    ChevronRight,
    ChevronsLeft,
    ChevronsRight,
} from 'lucide-react';
import { useId } from 'react';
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
import { Pagination } from '@/components/ui/pagination';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useTableLayout } from '@/components/ui/table-layout';

/**
 * Pilihan "Baris per halaman" bawaan shadcn (dipakai `DataTablePagination`). Cermin backend `ListPagination::PER_PAGE_OPTIONS`
 * (`app/Support/ListPagination.php`): keduanya harus sama, ubah satu ubah keduanya. Nilai `per_page` di luar pilihan dijawab
 * server dengan bawaan (10), jadi pemilih selalu terisi. Terbesar = `ListPagination::MAX_PER_PAGE`.
 */
export const PAGE_SIZE_OPTIONS = [10, 20, 25, 30, 40, 50] as const;

/** Tombol ikon paginasi: 44px di ponsel, 32px mulai 768px, sama dengan tombol aksi baris tabel (D-297, D-304). */
const ICON_BUTTON_CLASS = 'md:size-8';

/** Tombol « dan » hanya mulai 768px (D-304). */
const EDGE_BUTTON_CLASS = `hidden md:inline-flex ${ICON_BUTTON_CLASS}`;

/**
 * Pola lebar baris bawah menurut layout (D-330): `viewport` = satu baris mulai 768px (D-304); `container` = selalu dua baris
 * (kolom berdampingan 336–544px tidak memuat satu baris ±640px), tombol « » tetap mulai layar 768px.
 */
const BAR_GROUP_CLASS = {
    viewport: 'contents md:flex md:items-center md:gap-x-6',
    container: 'contents',
} as const;
const NAV_CLASS = {
    viewport:
        'mx-0 w-full items-center justify-between gap-x-6 md:w-auto md:justify-end',
    container: 'mx-0 w-full items-center justify-between gap-x-6',
} as const;

type DataTablePaginationProps<TData extends RowData> = {
    /** Model `useDataTable` yang membawa paginator; tombol memakai fitur paginasi TanStack (`setPageIndex`, dst.). */
    table: DataTableModel<TData>;
    /** `aria-label` nav, mis. "Halaman daftar persetujuan". */
    label: string;
    'data-test'?: string;
};

/**
 * Baris bawah Data Table, pola bawaan Data Table shadcn (keputusan user 30 Nov 2026, D-304): kiri rentang "1–10 dari 46";
 * kanan "Baris per halaman [10]", "Halaman 2 dari 5", dan empat tombol ikon `« ‹ › »` (tanpa nomor halaman, tanpa elipsis).
 * Ponsel (<768px): dua baris, `1–10 dari 46 … Baris per halaman [10]` lalu `Halaman 2 dari 5 … [‹] [›]`; « dan » mulai 768px.
 * Halaman dibaca dari `meta` paginator server (`manualPagination`); perubahan dikirim lewat `onPaginationChange`
 * `useDataTable`. Selalu tampil, termasuk satu halaman dan nol baris (tombol nonaktif).
 */
export function DataTablePagination<TData extends RowData>({
    table,
    label,
    'data-test': testId,
}: DataTablePaginationProps<TData>) {
    const pageSizeId = useId();
    const layout = useTableLayout();
    const { instance, paginator } = table;

    if (!paginator) {
        return null;
    }

    const { pageSize, pageIndex } = instance.state.pagination;
    const { from, to, total } = paginator.meta;
    const current = pageIndex + 1;
    const pageCount = Math.max(instance.getPageCount(), 1);
    const canPrevious = instance.getCanPreviousPage();
    const canNext = instance.getCanNextPage();
    // Dari halaman di luar batas (mis. ?page=99) "Ke halaman terakhir" tetap aktif sebagai jalan kembali (design/04 §7.4, D-290).
    const canLast = current !== pageCount;

    return (
        <div
            data-test={testId}
            className="flex flex-wrap items-center justify-between gap-x-6 gap-y-3"
        >
            <p
                data-slot="pagination-range"
                className="text-sm text-muted-foreground tabular-nums"
            >
                {rangeLabel(from, to, total)}
            </p>
            <div className={BAR_GROUP_CLASS[layout]}>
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
                <Pagination aria-label={label} className={NAV_CLASS[layout]}>
                    <p
                        data-slot="pagination-page"
                        className="text-sm font-medium tabular-nums"
                    >
                        {pageOfLabel(current, pageCount)}
                    </p>
                    <div className="flex items-center gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            className={EDGE_BUTTON_CLASS}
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
                            className={ICON_BUTTON_CLASS}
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
                            className={ICON_BUTTON_CLASS}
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
                            className={EDGE_BUTTON_CLASS}
                            aria-label={LAST_PAGE_LABEL}
                            disabled={!canLast}
                            onClick={() => instance.lastPage()}
                        >
                            <ChevronsRight aria-hidden />
                        </Button>
                    </div>
                </Pagination>
            </div>
        </div>
    );
}
