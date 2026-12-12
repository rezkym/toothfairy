import { ChevronDown, Download } from 'lucide-react';
import { reportQuery } from '@/components/reports/report-filters';
import type { ReportFilterValues } from '@/components/reports/report-filters';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { exportMethod } from '@/routes/staff/reports';

export type ReportExportFormat = 'pdf' | 'xlsx' | 'csv';

/** Kata baku design/05-ux-writing.md §4, urutan PDF → XLSX → CSV (domains/10-reports-audit/ui.md §4.1 [D-211]). */
const FORMATS: { format: ReportExportFormat; label: string }[] = [
    { format: 'pdf', label: 'Ekspor PDF' },
    { format: 'xlsx', label: 'Ekspor Excel (XLSX)' },
    { format: 'csv', label: 'Ekspor CSV' },
];

/**
 * URL unduhan: filter TERPAKAI dengan aturan yang sama dengan URL halaman (D-210 b: rentang manual = `date_from` +
 * `date_to` tanpa `period`; pilihan Periode = `period` saja; null tidak dikirim), ditambah `format` (D-211, D-212 b).
 */
export function exportUrl(
    filters: ReportFilterValues,
    manualRange: boolean,
    format: ReportExportFormat,
): string {
    return exportMethod({
        query: { ...reportQuery(filters, manualRange), format },
    }).url;
}

/**
 * Menu "Ekspor" halaman laporan (domains/10-reports-audit/ui.md §3.1, D-212): tombol utama (satu per halaman) yang membuka tiga tautan unduh.
 * Respons ekspor berupa berkas (`attachment`), jadi item memakai tautan biasa `<a href download>`, bukan kunjungan
 * Inertia (domains/10-reports-audit/backend.md §3.2). `href` dihitung dari prop `filters` sehingga selalu mengikuti filter terpakai. Hanya
 * dipasang halaman bila `auth.user.permissions` memuat `reports.export`; server tetap memeriksa izin.
 */
export function ReportExportMenu({
    filters,
    manualRange,
}: {
    filters: ReportFilterValues;
    manualRange: boolean;
}) {
    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    type="button"
                    data-test="report-export"
                    className="h-11 w-full md:h-10 md:w-auto"
                >
                    <Download aria-hidden />
                    Ekspor
                    <ChevronDown aria-hidden />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                {FORMATS.map(({ format, label }) => (
                    <DropdownMenuItem
                        key={format}
                        asChild
                        className="min-h-11 text-base md:min-h-10"
                    >
                        <a
                            href={exportUrl(filters, manualRange, format)}
                            download
                            data-test={`report-export-${format}`}
                        >
                            {label}
                        </a>
                    </DropdownMenuItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
