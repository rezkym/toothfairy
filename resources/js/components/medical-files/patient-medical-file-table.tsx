import { Link, usePage } from '@inertiajs/react';
import { Download, FileImage, FileText } from 'lucide-react';
import type { ReactNode } from 'react';
import { DataTable } from '@/components/data-table/data-table';
import { createDataTableColumnHelper } from '@/components/data-table/data-table-features';
import { useDataTable } from '@/components/data-table/use-data-table';
import { fileTypeLabel } from '@/components/medical-files/medical-file';
import type {
    StaffMedicalFile,
    StaffPatientMedicalFile,
} from '@/components/medical-files/medical-file';
import type { Paginated } from '@/components/paginated';
import { Button } from '@/components/ui/button';
import { VisibilityBadge } from '@/components/visits/visibility-badge';
import { formatDateTimeWithZone, formatLongDate } from '@/lib/format-date';
import { formatFileSize } from '@/lib/format-file-size';
import { show as showPatient } from '@/routes/staff/patients';
import { show } from '@/routes/staff/visits';

const columnHelper = createDataTableColumnHelper<StaffPatientMedicalFile>();

const DETAIL_CELL =
    'col-start-1 min-w-0 text-sm break-words text-muted-foreground';

/** Sel "Berkas" (ikon, nama, jenis · ukuran); dipakai juga tabel lampiran `staff/visits/show` (`MedicalFileList`). */
export function FileNameCell({ file }: { file: StaffMedicalFile }) {
    const Icon = file.mime_type.startsWith('image/') ? FileImage : FileText;

    return (
        <>
            <p className="flex items-start gap-2 text-base font-semibold break-words md:text-sm md:font-medium">
                <Icon aria-hidden className="mt-0.5 size-4 shrink-0" />
                <span className="min-w-0">{file.name}</span>
            </p>
            <p className="text-sm text-muted-foreground tabular-nums">
                {[
                    fileTypeLabel(file.mime_type),
                    formatFileSize(file.size),
                ].join(' · ')}
            </p>
        </>
    );
}

/** "tanggal jam zona · pengunggah"; pengunggah null dilewati (D-187 d). */
function FileUploadedCell({ file }: { file: StaffPatientMedicalFile }) {
    const { clinicTimezone } = usePage().props;

    return [
        formatDateTimeWithZone(file.created_at, clinicTimezone),
        file.uploaded_by_name,
    ]
        .filter((part): part is string => part !== null)
        .join(' · ');
}

function FileVisitCell({ file }: { file: StaffPatientMedicalFile }) {
    const { clinicTimezone } = usePage().props;

    return `Kunjungan ${formatLongDate(file.visit_started_at, clinicTimezone)} · ${file.doctor_name}`;
}

function FileActionsCell({ file }: { file: StaffPatientMedicalFile }) {
    const { clinicTimezone } = usePage().props;
    const visitDate = formatLongDate(file.visit_started_at, clinicTimezone);

    return (
        <div className="flex flex-wrap items-center justify-end gap-2">
            <Button asChild variant="outline" size="sm" className="h-11 md:h-8">
                <a
                    href={file.download_url}
                    download
                    aria-label={`Unduh ${file.name}`}
                    data-test={`medical-file-download-${file.id}`}
                >
                    <Download aria-hidden />
                    Unduh
                </a>
            </Button>
            <Button asChild variant="outline" size="sm" className="h-11 md:h-8">
                <Link
                    href={show(file.visit_id, { query: { tab: 'files' } })}
                    aria-label={`Lihat kunjungan ${visitDate}`}
                    data-test={`medical-file-visit-${file.id}`}
                >
                    Lihat kunjungan
                </Link>
            </Button>
        </div>
    );
}

/**
 * Kolom tab Lampiran `staff/patients/show` (design/04-components/04-data-table.md §Pemakaian dan fitur, FILE-02/05; D-186, D-187, D-255, D-265), diturunkan dari daftar
 * baris lama: nama + jenis dan ukuran, status "Terlihat pasien"/"Tersembunyi" (D-168), tanggal unggah dan pengunggah, kunjungan
 * dan dokternya, "Unduh" (`<a download>` ke route unduh terotorisasi D-185) dan "Lihat kunjungan". Hanya-baca; tanpa urut kolom.
 */
const fileColumns = columnHelper.columns([
    columnHelper.accessor('name', {
        id: 'name',
        header: 'Berkas',
        cell: ({ row }) => <FileNameCell file={row.original} />,
        meta: { cell: 'col-start-1 row-start-1 min-w-0' },
    }),
    columnHelper.accessor('visible_to_patient', {
        id: 'visibility',
        header: 'Status',
        cell: ({ row }) => (
            <VisibilityBadge
                id={`medical-file-status-${row.original.id}`}
                visible={row.original.visible_to_patient}
                data-test={`medical-file-status-${row.original.id}`}
            />
        ),
        meta: { cell: 'col-start-1 row-start-2' },
    }),
    columnHelper.display({
        id: 'uploaded',
        header: 'Diunggah',
        cell: ({ row }) => <FileUploadedCell file={row.original} />,
        meta: { cell: `${DETAIL_CELL} row-start-3 tabular-nums` },
    }),
    columnHelper.display({
        id: 'visit',
        header: 'Kunjungan',
        cell: ({ row }) => <FileVisitCell file={row.original} />,
        meta: { cell: `${DETAIL_CELL} row-start-4` },
    }),
    columnHelper.display({
        id: 'actions',
        header: 'Aksi',
        cell: ({ row }) => <FileActionsCell file={row.original} />,
        meta: {
            hideHeader: true,
            cell: 'col-span-2 col-start-1 row-start-5 md:col-span-1',
        },
    }),
]);

/**
 * Tab Lampiran `staff/patients/show` (D-255, D-265): Data Table dengan paginasi bawaan TanStack (`per_page`, kunci `page`) di
 * bawah judul "Lampiran" tanpa teks jumlah. Tanpa baris, tabel tetap tampil dan `emptyState` ada di dalamnya (D-273).
 */
export function PatientMedicalFileTable({
    patientId,
    files,
    emptyState,
    withToolbar,
}: {
    patientId: number;
    files: Paginated<StaffPatientMedicalFile>;
    emptyState: ReactNode;
    /**
     * Membungkus tabel dengan bar atas (kolom cari) DI DALAM `<section>`, sesudah judul: di ponsel urutan tampilan menjadi
     * judul → cari → tabel (D-392 S5). Tanpa ini hanya judul dan tabel.
     */
    withToolbar?: (dataTable: ReactNode) => ReactNode;
}) {
    const table = useDataTable({
        columns: fileColumns,
        rows: files.data,
        paginator: files,
        getRowId: (file) => String(file.id),
        url: showPatient(patientId).url,
        selectable: false,
    });

    const dataTable = (
        <DataTable
            table={table}
            data-test="medical-file-table"
            emptyState={emptyState}
            pagination={{
                label: 'Halaman lampiran pasien',
                testId: 'medical-file-pagination',
            }}
            rowProps={(file) => ({
                'data-test': `medical-file-${file.id}`,
            })}
        />
    );

    return (
        <section
            data-test="medical-file-list"
            aria-labelledby="medical-file-list-title"
            className="space-y-3"
        >
            <h2
                id="medical-file-list-title"
                className="text-base font-semibold"
            >
                Lampiran
            </h2>
            {withToolbar === undefined ? dataTable : withToolbar(dataTable)}
        </section>
    );
}
