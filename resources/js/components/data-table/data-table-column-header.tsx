import { FlexRender } from '@tanstack/react-table';
import type { Column, Header, RowData } from '@tanstack/react-table';
import { ArrowDown, ArrowUp, ChevronsUpDown } from 'lucide-react';
import { nextSort } from '@/components/data-table/data-table-query';
import type { ActiveSort } from '@/components/data-table/data-table-query';
import type { DataTableFeatures } from '@/components/data-table/data-table-features';
import { sortButtonLabel } from '@/components/data-table/data-table-text';
import { Button } from '@/components/ui/button';
import { TableHead } from '@/components/ui/table';
import { useTableLayout } from '@/components/ui/table-layout';
import { cn } from '@/lib/utils';

/** Tombol urut di judul dan teks judul ponsel menurut patokan lebar (D-330): literal utuh per layout. */
const SORT_BUTTON_HIDDEN_CLASS = {
    viewport: 'max-md:hidden',
    container: '@max-table:hidden',
} as const;
const SORT_TITLE_CLASS = {
    viewport: 'md:hidden',
    container: '@table:hidden',
} as const;

const ARIA_SORT = {
    asc: 'ascending',
    desc: 'descending',
    none: 'none',
} as const;

/** Judul kolom sebagai teks (kolom yang dapat diurutkan wajib ber-`header` string); id kolom bila bukan string. */
export function columnTitle<Row extends RowData>(
    column: Column<DataTableFeatures, Row>,
): string {
    const { header } = column.columnDef;

    return typeof header === 'string' ? header : column.id;
}

function SortIcon({
    direction,
}: {
    direction: ActiveSort['direction'] | false;
}) {
    const Icon =
        direction === 'asc'
            ? ArrowUp
            : direction === 'desc'
              ? ArrowDown
              : ChevronsUpDown;

    return <Icon aria-hidden />;
}

/**
 * `<th>` Data Table (D-265). Kolom yang dapat diurutkan: tombol berikon dan `aria-sort` pada `<th>`. Di ponsel `<thead>`
 * `sr-only`, jadi tombolnya disembunyikan (tombol tak terlihat yang bisa difokus melanggar WCAG 2.4.7) dan urut dipilih
 * lewat `DataTableSortSelect`.
 */
export function DataTableHeadCell<Row extends RowData>({
    header,
    sort,
    onSort,
}: {
    header: Header<DataTableFeatures, Row>;
    sort: ActiveSort | null;
    onSort: (next: ActiveSort | null) => void;
}) {
    const layout = useTableLayout();
    const { column } = header;
    const meta = column.columnDef.meta;
    const title = columnTitle(column);

    if (!column.getCanSort()) {
        const content = <FlexRender header={header} />;

        return (
            <TableHead className={meta?.head}>
                {meta?.hideHeader ? (
                    <span className="sr-only">{content}</span>
                ) : (
                    content
                )}
            </TableHead>
        );
    }

    // Dari `sort` (URL), bukan `column.getIsSorted()`: itu membaca atom TanStack yang baru diperbarui setelah render.
    const direction = sort?.column === column.id ? sort.direction : false;

    return (
        <TableHead
            className={meta?.head}
            aria-sort={ARIA_SORT[direction || 'none']}
        >
            <Button
                type="button"
                variant="ghost"
                size="sm"
                aria-label={sortButtonLabel(title)}
                className={cn('-ml-2', SORT_BUTTON_HIDDEN_CLASS[layout])}
                onClick={() => onSort(nextSort(sort, column.id))}
            >
                {title}
                <SortIcon direction={direction} />
            </Button>
            <span className={SORT_TITLE_CLASS[layout]}>{title}</span>
        </TableHead>
    );
}
