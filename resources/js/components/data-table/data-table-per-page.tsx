import type { RowData } from '@tanstack/react-table';
import { useId } from 'react';
import { PAGE_SIZE_LABEL } from '@/components/data-table/data-table-text';
import type { DataTableModel } from '@/components/data-table/use-data-table';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useTableLayout } from '@/components/ui/table-layout';
import { cn } from '@/lib/utils';

/**
 * Pemilih selebar kotak label di atas ambang (rata kanan dengan bingkai, D-331 R4: tepi kanan pemilih = tepi kanan kolom) lalu
 * `w-20` setelah ambang (label sebaris). Literal utuh per layout.
 */
const TRIGGER_CLASS = {
    viewport: 'w-full md:w-20',
    container: 'w-full @table:w-20',
} as const;

/**
 * Label di atas pemilih (seperti "Urutkan menurut") selama di bawah ambang layar 768px, atau lebar kolom 35rem pada layout
 * container (D-330); label sebaris di kiri pemilih mulai ambang itu (D-331). Di bawah ambang wadah rata kanan baris kontrol
 * (`ml-auto`) walau tanpa "Urutkan menurut"; mulai ambang kembali ke kiri (`md:ml-0`/`@table:ml-0`, D-392 S6). Literal utuh
 * per layout agar Tailwind memindainya.
 */
const WRAPPER_CLASS = {
    viewport: 'ml-auto md:ml-0 md:flex md:items-center',
    container: 'ml-auto @table:ml-0 @table:flex @table:items-center',
} as const;

/**
 * Pilihan "Baris per halaman" bawaan shadcn (dipakai `DataTablePerPage`). Cermin backend `ListPagination::PER_PAGE_OPTIONS`
 * (`app/Support/ListPagination.php`): keduanya harus sama, ubah satu ubah keduanya. Nilai `per_page` di luar pilihan dijawab
 * server dengan bawaan (10), jadi pemilih selalu terisi. Terbesar = `ListPagination::MAX_PER_PAGE`.
 */
export const PAGE_SIZE_OPTIONS = [10, 20, 25, 30, 40, 50] as const;

type DataTablePerPageProps<TData extends RowData> = {
    /** Model `useDataTable` yang membawa paginator; mengganti nilai memakai `setPageSize` (kembali ke halaman 1). */
    table: DataTableModel<TData>;
};

/**
 * "Baris per halaman [10▾]" di baris atas tabel (keputusan user 2 Des 2026, D-331; sebelumnya di baris bawah, D-304).
 * Milik tabel (bukan halaman): tiap tabel di halaman multi-daftar punya pemilihnya sendiri dengan kunci `per_page` daftarnya
 * (`DataTableKeys.perPage`). Mengganti jumlah baris mengirim `per_page` lewat `onPaginationChange` `useDataTable` dan kembali
 * ke halaman 1; nilai bawaan (10) tidak ditulis ke URL. Tanpa paginator tidak dirender.
 */
export function DataTablePerPage<TData extends RowData>({
    table,
}: DataTablePerPageProps<TData>) {
    const pageSizeId = useId();
    const layout = useTableLayout();
    const { instance, paginator } = table;

    if (!paginator) {
        return null;
    }

    const { pageSize } = instance.state.pagination;

    return (
        <div
            data-slot="data-table-per-page"
            className={cn('grid shrink-0 gap-2', WRAPPER_CLASS[layout])}
        >
            <Label htmlFor={pageSizeId} className="font-medium">
                {PAGE_SIZE_LABEL}
            </Label>
            <Select
                value={String(pageSize)}
                onValueChange={(value) => instance.setPageSize(Number(value))}
            >
                <SelectTrigger
                    id={pageSizeId}
                    className={cn(
                        TRIGGER_CLASS[layout],
                        'bg-card text-base tabular-nums md:text-sm',
                    )}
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
    );
}
