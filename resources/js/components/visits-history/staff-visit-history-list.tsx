import { usePage } from '@inertiajs/react';
import { DataTable } from '@/components/data-table/data-table';
import { useDataTable } from '@/components/data-table/use-data-table';
import type { StaffVisitHistoryItem } from '@/components/visits-history/patient-visit';
import { visitColumns } from '@/components/visits-history/staff-visit-history-table';

/**
 * Tabel kunjungan petugas (domains/06-clinical-records/ui.md §2.1, design/04-components/03-tables-lists.md §Tabel dan bingkai gulir, design/04-components/05-overlays-feedback.md §8, D-191 e, D-192 e/f, D-265, D-273): kartu "Riwayat kunjungan
 * dari dokter lain" di `staff/visits/show` (ACCESS-12). Judul + Data Table bergaris tanpa cari dan tanpa paginasi (dimuat
 * utuh), tanpa teks jumlah; kolom sama dengan tab Kunjungan `staff/patients/show` (`visitColumns`): tanggal lengkap zona
 * cabang kunjungan, dokter, cabang, dan "Lihat kunjungan" → `staff/visits/show`. Tanpa baris, tabel tetap tampil dan
 * `emptyText` ada di dalamnya.
 */
export function StaffVisitHistoryList({
    testId,
    heading,
    emptyText,
    visits,
}: {
    testId: string;
    heading: string;
    emptyText: string;
    visits: StaffVisitHistoryItem[];
}) {
    const titleId = `${testId}-title`;
    const { url } = usePage();
    const table = useDataTable({
        columns: visitColumns,
        rows: visits,
        getRowId: (visit) => String(visit.id),
        url,
        selectable: false,
    });

    return (
        <section
            data-test={testId}
            aria-labelledby={titleId}
            className="space-y-3"
        >
            <h2 id={titleId} className="text-base font-semibold">
                {heading}
            </h2>
            <DataTable
                table={table}
                data-test={`${testId}-table`}
                emptyState={emptyText}
                rowProps={(visit) => ({ 'data-test': `${testId}-${visit.id}` })}
            />
        </section>
    );
}
