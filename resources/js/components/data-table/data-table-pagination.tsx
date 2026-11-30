import type { RowData } from '@tanstack/react-table';
import { ChevronsLeft, ChevronsRight } from 'lucide-react';
import {
    FIRST_PAGE_LABEL,
    LAST_PAGE_LABEL,
    NEXT_PAGE_LABEL,
    pageLinkLabel,
    pageOfLabel,
    PREVIOUS_PAGE_LABEL,
} from '@/components/data-table/data-table-text';
import type { DataTableModel } from '@/components/data-table/use-data-table';
import {
    Pagination,
    PaginationContent,
    PaginationEllipsis,
    PaginationItem,
    PaginationLink,
    PaginationNext,
    PaginationPrevious,
} from '@/components/ui/pagination';

/**
 * Pilihan "Baris per halaman" bawaan shadcn (dipakai `DataTableInfoBar`). Cermin backend `ListPagination::PER_PAGE_OPTIONS`
 * (`app/Support/ListPagination.php`): keduanya harus sama, ubah satu ubah keduanya. Nilai `per_page` di luar pilihan dijawab
 * server dengan bawaan (10), jadi pemilih selalu terisi. Terbesar = `ListPagination::MAX_PER_PAGE`.
 */
export const PAGE_SIZE_OPTIONS = [10, 20, 25, 30, 40, 50] as const;

export type PageItem = number | 'ellipsis-start' | 'ellipsis-end';

/**
 * Nomor halaman yang tampil (mulai 1): halaman pertama dan terakhir selalu, ditambah `siblings` tetangga halaman aktif;
 * celah lebih dari satu halaman menjadi elipsis, celah tepat satu halaman diisi nomornya. Mis. 5 dari 12 →
 * `1 … 4 5 6 … 12`; 2 dari 5 → `1 2 3 4 5` (celah tepat satu halaman diisi).
 */
export function pageItems(
    current: number,
    count: number,
    siblings = 1,
): PageItem[] {
    const pages = new Set([1, count]);

    for (let page = current - siblings; page <= current + siblings; page++) {
        if (page >= 1 && page <= count) {
            pages.add(page);
        }
    }

    const sorted = [...pages].sort((a, b) => a - b);
    const items: PageItem[] = [];

    sorted.forEach((page, index) => {
        const previous = sorted[index - 1];

        if (previous !== undefined && page - previous === 2) {
            items.push(previous + 1);
        } else if (previous !== undefined && page - previous > 2) {
            items.push(previous === 1 ? 'ellipsis-start' : 'ellipsis-end');
        }

        items.push(page);
    });

    return items;
}

type DataTablePaginationProps<TData extends RowData> = {
    /** Model `useDataTable` yang membawa paginator; tombol memakai fitur paginasi TanStack (`setPageIndex`, dst.). */
    table: DataTableModel<TData>;
    /** `aria-label` nav, mis. "Halaman daftar persetujuan". */
    label: string;
    'data-test'?: string;
};

/**
 * Paginasi bawah Data Table bernomor (primitif Pagination shadcn, keputusan user 25 Nov 2026): `« ‹ 1 … 4 [5] 6 … 12 › »`,
 * halaman aktif `aria-current="page"`. Ponsel (<640px): `‹ Halaman 5 dari 12 ›` tanpa nomor agar tidak bergulir samping;
 * pertama/terakhir mulai 768px. Halaman dibaca dari `meta` paginator server (`manualPagination`); perubahan dikirim lewat
 * `onPaginationChange` `useDataTable`. Selalu tampil, termasuk satu halaman dan nol baris (tombol nonaktif). Rentang dan
 * "Baris per halaman" ada di `DataTableInfoBar` di atas tabel.
 */
export function DataTablePagination<TData extends RowData>({
    table,
    label,
    'data-test': testId,
}: DataTablePaginationProps<TData>) {
    const { instance, paginator } = table;

    if (!paginator) {
        return null;
    }

    const current = instance.state.pagination.pageIndex + 1;
    const pageCount = Math.max(instance.getPageCount(), 1);
    const canPrevious = instance.getCanPreviousPage();
    const canNext = instance.getCanNextPage();
    // Dari halaman di luar batas (mis. ?page=99) "Ke halaman terakhir" tetap aktif sebagai jalan kembali (design/04 §7.4, D-290).
    const canLast = current !== pageCount;

    return (
        <Pagination data-test={testId} aria-label={label} className="pt-1">
            <PaginationContent className="flex-wrap justify-center">
                <PaginationItem className="hidden md:block">
                    <PaginationLink
                        aria-label={FIRST_PAGE_LABEL}
                        disabled={!canPrevious}
                        onClick={() => instance.firstPage()}
                    >
                        <ChevronsLeft aria-hidden />
                    </PaginationLink>
                </PaginationItem>
                <PaginationItem>
                    <PaginationPrevious
                        aria-label={PREVIOUS_PAGE_LABEL}
                        disabled={!canPrevious}
                        onClick={() => instance.previousPage()}
                    />
                </PaginationItem>
                <PaginationItem className="sm:hidden">
                    <p
                        data-slot="pagination-page"
                        className="px-2 text-sm font-medium tabular-nums"
                    >
                        {pageOfLabel(current, pageCount)}
                    </p>
                </PaginationItem>
                {pageItems(current, pageCount).map((item) => (
                    <PaginationItem key={item} className="hidden sm:block">
                        {typeof item === 'number' ? (
                            <PaginationLink
                                isActive={item === current}
                                aria-label={pageLinkLabel(item)}
                                onClick={() => {
                                    if (item !== current) {
                                        instance.setPageIndex(item - 1);
                                    }
                                }}
                            >
                                {item}
                            </PaginationLink>
                        ) : (
                            <PaginationEllipsis />
                        )}
                    </PaginationItem>
                ))}
                <PaginationItem>
                    <PaginationNext
                        aria-label={NEXT_PAGE_LABEL}
                        disabled={!canNext}
                        onClick={() => instance.nextPage()}
                    />
                </PaginationItem>
                <PaginationItem className="hidden md:block">
                    <PaginationLink
                        aria-label={LAST_PAGE_LABEL}
                        disabled={!canLast}
                        onClick={() => instance.lastPage()}
                    >
                        <ChevronsRight aria-hidden />
                    </PaginationLink>
                </PaginationItem>
            </PaginationContent>
        </Pagination>
    );
}
