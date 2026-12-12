import { usePage } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { DataTable } from '@/components/data-table/data-table';
import { createDataTableColumnHelper } from '@/components/data-table/data-table-features';
import { useDataTable } from '@/components/data-table/use-data-table';
import type { StaffMedicalFile } from '@/components/medical-files/medical-file';
import {
    MedicalFileListProvider,
    useMedicalFileList,
} from '@/components/medical-files/medical-file-list-context';
import { FileNameCell } from '@/components/medical-files/patient-medical-file-table';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { VisibilityBadge } from '@/components/visits/visibility-badge';
import { formatDateTimeWithZone } from '@/lib/format-date';

/** Pengaturan visibilitas per baris (D-187 c): baris yang sedang disimpan + pemicu PUT. */
export type FileVisibilityControl = {
    savingId: number | null;
    onToggle: (fileId: number, visible: boolean) => void;
};

type Props = {
    heading: string;
    emptyText: string;
    timeZone: string;
    files: StaffMedicalFile[];
    visibility?: FileVisibilityControl;
};

const columnHelper = createDataTableColumnHelper<StaffMedicalFile>();

/** "tanggal jam zona · pengunggah" menurut zona cabang kunjungan; pengunggah null dilewati (D-187 d). */
function FileUploadedCell({ file }: { file: StaffMedicalFile }) {
    const { timeZone } = useMedicalFileList();

    return [
        formatDateTimeWithZone(file.created_at, timeZone),
        file.uploaded_by_name,
    ]
        .filter((part): part is string => part !== null)
        .join(' · ');
}

/** Sakelar visibilitas (bila diberi) + "Unduh"; baris yang disimpan tetap fokus (aria-disabled), yang lain nonaktif (D-183 b). */
function FileActionsCell({ file }: { file: StaffMedicalFile }) {
    const { visibility } = useMedicalFileList();
    const statusId = `medical-file-status-${file.id}`;
    const saving = visibility?.savingId === file.id;

    return (
        <div className="flex flex-wrap items-center justify-end gap-2">
            {visibility !== undefined && (
                <div className="mr-1 flex items-center gap-2">
                    {saving && (
                        <Spinner
                            aria-hidden
                            className="text-muted-foreground"
                        />
                    )}
                    <Switch
                        checked={file.visible_to_patient}
                        aria-label={`Tampilkan ${file.name} ke pasien`}
                        aria-describedby={statusId}
                        disabled={visibility.savingId !== null && !saving}
                        aria-disabled={saving || undefined}
                        aria-busy={saving || undefined}
                        data-test={`medical-file-switch-${file.id}`}
                        onCheckedChange={(visible) =>
                            visibility.onToggle(file.id, visible)
                        }
                    />
                </div>
            )}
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
        </div>
    );
}

/**
 * Kolom tab Lampiran `staff/visits/show` (design/04-components/04-data-table.md §Pemakaian dan fitur, FILE-02/05; D-186, D-187, D-265), diturunkan dari daftar baris
 * lama: berkas (ikon PDF/gambar, nama, jenis · ukuran), status "Terlihat pasien"/"Tersembunyi" (D-168), tanggal unggah dan
 * pengunggah, lalu sakelar visibilitas (pola D-183) dan "Unduh" (`<a download>` ke route unduh terotorisasi D-185). Sel
 * "Berkas" dipakai bersama tab Lampiran `staff/patients/show`. Tanpa urut kolom.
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
        meta: {
            cell: 'col-start-1 row-start-3 min-w-0 text-sm break-words text-muted-foreground tabular-nums',
        },
    }),
    columnHelper.display({
        id: 'actions',
        header: 'Aksi',
        cell: ({ row }) => <FileActionsCell file={row.original} />,
        meta: {
            hideHeader: true,
            cell: 'col-span-2 col-start-1 row-start-4 md:col-span-1',
        },
    }),
]);

/**
 * Tabel lampiran tab Lampiran `staff/visits/show` (design/04-components/03-tables-lists.md §Tabel dan bingkai gulir, design/04-components/05-overlays-feedback.md §8, FILE-02/05; D-186, D-187, D-265, D-273): judul + Data
 * Table bergaris tanpa cari dan tanpa paginasi (dimuat utuh), tanpa teks jumlah. Tanpa baris, tabel tetap tampil dan
 * `emptyText` ada di dalamnya. Tab Lampiran `staff/patients/show` adalah Data Table berpaginasi (`PatientMedicalFileTable`).
 */
export function MedicalFileList({
    heading,
    emptyText,
    timeZone,
    files,
    visibility,
}: Props) {
    const { url } = usePage();
    const table = useDataTable({
        columns: fileColumns,
        rows: files,
        getRowId: (file) => String(file.id),
        url,
        selectable: false,
    });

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
                {heading}
            </h2>
            <MedicalFileListProvider value={{ timeZone, visibility }}>
                <DataTable
                    table={table}
                    data-test="medical-file-table"
                    emptyState={emptyText}
                    rowProps={(file) => ({
                        'data-test': `medical-file-${file.id}`,
                    })}
                />
            </MedicalFileListProvider>
        </section>
    );
}

/**
 * Pengguna tanpa hak kelola lampiran (`can_manage_files = false`, D-186 c): tab tetap tampil dengan alert info saja,
 * tanpa teks "Belum ada lampiran" yang bisa menyesatkan (D-187 b).
 */
export function NoFilePermissionAlert() {
    return (
        <Alert variant="info" data-test="medical-files-no-permission">
            <AlertDescription>
                Anda belum punya izin melihat atau mengelola lampiran medis.
            </AlertDescription>
        </Alert>
    );
}
