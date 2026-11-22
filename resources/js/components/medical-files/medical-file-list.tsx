import { Link } from '@inertiajs/react';
import { Download, FileImage, FileText } from 'lucide-react';

import type {
    StaffMedicalFile,
    StaffPatientMedicalFile,
} from '@/components/medical-files/medical-file';
import { fileTypeLabel } from '@/components/medical-files/medical-file';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { VisibilityBadge } from '@/components/visits/visibility-badge';
import { formatDateTimeWithZone, formatLongDate } from '@/lib/format-date';
import { formatFileSize } from '@/lib/format-file-size';
import { show } from '@/routes/staff/visits';

/** Pengaturan visibilitas per baris (D-187 c): baris yang sedang disimpan + pemicu PUT. */
export type FileVisibilityControl = {
    savingId: number | null;
    onToggle: (fileId: number, visible: boolean) => void;
};

type Props = {
    heading: string;
    emptyText: string;
    /** Jumlah seluruh lampiran bila daftar berpaginasi (meta.total); bawaan = baris yang tampil. */
    total?: number;
    timeZone: string;
} & (
    | {
          variant: 'visit';
          files: StaffMedicalFile[];
          visibility?: FileVisibilityControl;
      }
    | { variant: 'patient'; files: StaffPatientMedicalFile[] }
);

/** Deskripsi baris "{JENIS} · {ukuran} · {tanggal jam zona} · {pengunggah}"; pengunggah null dilewati (D-187 d). */
function fileMeta(file: StaffMedicalFile, timeZone: string): string {
    return [
        fileTypeLabel(file.mime_type),
        formatFileSize(file.size),
        formatDateTimeWithZone(file.created_at, timeZone),
        file.uploaded_by_name,
    ]
        .filter((part): part is string => part !== null)
        .join(' · ');
}

const ACTION_CLASS = 'rounded-lg px-3';

/**
 * Daftar lampiran (design/04 §7.2 daftar baris, §7.1 total, §10 kosong; FILE-02/05; D-186, D-187): per baris kotak ikon
 * netral (PDF/gambar), nama + deskripsi abu, status "Terlihat pasien"/"Tersembunyi" (D-168), "Unduh" (`<a download>` ke
 * route unduh terotorisasi D-185). `variant="visit"`: + switch visibilitas bila `visibility` diberi (pola D-183).
 * `variant="patient"`: + baris kunjungan dan "Lihat kunjungan" ke tab Lampiran kunjungan, hanya-baca.
 */
export function MedicalFileList(props: Props) {
    const { heading, emptyText, timeZone, files } = props;
    const total = props.total ?? files.length;

    return (
        <Card
            role="region"
            data-test="medical-file-list"
            aria-labelledby="medical-file-list-title"
        >
            <div className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                <h2
                    id="medical-file-list-title"
                    className="text-base font-semibold"
                >
                    {heading}
                </h2>
                {files.length > 0 && (
                    <p className="text-sm text-muted-foreground tabular-nums">
                        {`${total} lampiran`}
                    </p>
                )}
            </div>

            {files.length === 0 ? (
                <p className="text-base text-muted-foreground">{emptyText}</p>
            ) : (
                <ul className="flex flex-col">
                    {files.map((file) => {
                        const Icon = file.mime_type.startsWith('image/')
                            ? FileImage
                            : FileText;
                        const statusId = `medical-file-status-${file.id}`;
                        const visibility =
                            props.variant === 'visit'
                                ? props.visibility
                                : undefined;
                        const saving = visibility?.savingId === file.id;
                        const visitDate =
                            'visit_started_at' in file
                                ? formatLongDate(
                                      file.visit_started_at,
                                      timeZone,
                                  )
                                : null;

                        return (
                            <li
                                key={file.id}
                                data-test={`medical-file-${file.id}`}
                                className="flex items-start gap-3 border-b border-rule py-3 last:border-b-0"
                            >
                                <div className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-muted text-foreground">
                                    <Icon aria-hidden className="size-5" />
                                </div>

                                <div className="grid min-w-0 flex-1 gap-3 md:grid-cols-[minmax(0,1fr)_auto] md:items-center">
                                    <div className="min-w-0 space-y-1">
                                        <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                            <p className="text-base font-semibold break-words">
                                                {file.name}
                                            </p>
                                            <VisibilityBadge
                                                id={statusId}
                                                visible={
                                                    file.visible_to_patient
                                                }
                                                data-test={statusId}
                                            />
                                        </div>
                                        <p className="text-sm break-words text-muted-foreground tabular-nums">
                                            {fileMeta(file, timeZone)}
                                        </p>
                                        {'visit_started_at' in file && (
                                            <p className="text-sm break-words text-muted-foreground">
                                                {`Kunjungan ${visitDate} · ${file.doctor_name}`}
                                            </p>
                                        )}
                                    </div>

                                    <div className="flex flex-wrap items-center gap-2">
                                        {visibility !== undefined && (
                                            <div className="mr-1 flex items-center gap-2">
                                                {saving && (
                                                    <Spinner
                                                        aria-hidden
                                                        className="text-muted-foreground"
                                                    />
                                                )}
                                                <Switch
                                                    checked={
                                                        file.visible_to_patient
                                                    }
                                                    aria-label={`Tampilkan ${file.name} ke pasien`}
                                                    aria-describedby={statusId}
                                                    // Switch yang disimpan tetap fokus (aria-disabled), yang lain nonaktif (D-183 b).
                                                    disabled={
                                                        visibility.savingId !==
                                                            null && !saving
                                                    }
                                                    aria-disabled={
                                                        saving || undefined
                                                    }
                                                    aria-busy={
                                                        saving || undefined
                                                    }
                                                    data-test={`medical-file-switch-${file.id}`}
                                                    onCheckedChange={(
                                                        visible,
                                                    ) =>
                                                        visibility.onToggle(
                                                            file.id,
                                                            visible,
                                                        )
                                                    }
                                                />
                                            </div>
                                        )}
                                        <Button
                                            asChild
                                            variant="ghost"
                                            className={ACTION_CLASS}
                                        >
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
                                        {'visit_id' in file && (
                                            <Button
                                                asChild
                                                variant="ghost"
                                                className={ACTION_CLASS}
                                            >
                                                <Link
                                                    href={show(file.visit_id, {
                                                        query: {
                                                            tab: 'files',
                                                        },
                                                    })}
                                                    aria-label={`Lihat kunjungan ${visitDate}`}
                                                    data-test={`medical-file-visit-${file.id}`}
                                                >
                                                    Lihat kunjungan
                                                </Link>
                                            </Button>
                                        )}
                                    </div>
                                </div>
                            </li>
                        );
                    })}
                </ul>
            )}
        </Card>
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
