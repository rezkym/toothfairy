import { usePage } from '@inertiajs/react';
import type { ColumnDef, RowData } from '@tanstack/react-table';
import { DataTable } from '@/components/data-table/data-table';
import type { DataTableRowProps } from '@/components/data-table/data-table';
import type { DataTableFeatures } from '@/components/data-table/data-table-features';
import { DataTableToolbar } from '@/components/data-table/data-table-toolbar';
import { useDataTable } from '@/components/data-table/use-data-table';
import type { Paginated } from '@/components/paginated';

/** `filters` daftar yang bisa dicari: `q` yang sedang berlaku, `null` bila belum mencari [D-255]. */
export type SearchFilter = { q: string | null };

type AdminListSectionProps<Row extends RowData> = {
    /** Awalan `data-test` kolom cari dan kalimat kosong, mis. `branch` → `branch-search`, `branch-empty`, `branch-pagination`. */
    id: string;
    'data-test': string;
    /** Kata benda pada kalimat tidak cocok, mis. "cabang". */
    noun: string;
    search: { label: string; placeholder: string };
    /** Alamat halaman daftar; pencarian dan paginasi dikirim ke sini. */
    url: string;
    q: string | null;
    list: Paginated<Row>;
    /** Dibuat dengan `createDataTableColumnHelper` di module scope (TanStack butuh referensi stabil). */
    columns: ColumnDef<DataTableFeatures, Row>[];
    getRowId: (row: Row) => string;
    /** Kalimat saat daftar kosong dan belum mencari. */
    emptyText: string;
    paginationLabel: string;
    rowProps?: (row: Row) => DataTableRowProps;
};

/**
 * Kerangka daftar admin berpaginasi dan bisa dicari (D-255, D-265, design/04-components/04-data-table.md §Pemakaian dan fitur, §Pola halaman daftar): kolom cari otomatis `q`
 * (`DataTableToolbar`) lalu Data Table dengan paginasi bawaan TanStack (`DataTablePagination`, jumlah baris per halaman
 * `per_page`). Tanpa teks jumlah. Tabel tidak hilang saat kosong (D-273): kalimat kosong ("Belum ada …" atau "Tidak ada …
 * yang cocok") dibuat di sini. Dipakai dokter, cabang, teks persetujuan, dan pengiriman WhatsApp; aksi baris lewat context
 * milik tabelnya masing-masing.
 */
export function AdminListSection<Row extends RowData>({
    id,
    'data-test': testId,
    noun,
    search,
    url,
    q,
    list,
    columns,
    getRowId,
    emptyText,
    paginationLabel,
    rowProps,
}: AdminListSectionProps<Row>) {
    const { errors } = usePage().props;
    const table = useDataTable({
        columns,
        rows: list.data,
        paginator: list,
        getRowId,
        url,
        selectable: false,
    });

    return (
        <DataTableToolbar
            url={url}
            search={{
                id: `${id}-search`,
                label: search.label,
                placeholder: search.placeholder,
                error: errors.q,
            }}
        >
            <section className="space-y-3">
                <DataTable
                    table={table}
                    data-test={testId}
                    emptyState={
                        <p data-test={`${id}-empty`}>
                            {q === null
                                ? emptyText
                                : `Tidak ada ${noun} yang cocok. Periksa kata kunci.`}
                        </p>
                    }
                    pagination={{
                        label: paginationLabel,
                        testId: `${id}-pagination`,
                    }}
                    rowProps={rowProps}
                />
            </section>
        </DataTableToolbar>
    );
}
