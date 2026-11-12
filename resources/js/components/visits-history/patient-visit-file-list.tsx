import { Download, FileImage, FileText } from 'lucide-react';

import { CONTROL_SIZE } from '@/components/form-sheet';
import { fileTypeLabel } from '@/components/medical-files/medical-file';
import { Button } from '@/components/ui/button';
import type { PatientVisitFile } from '@/components/visits-history/patient-visit';
import { formatDateTimeWithZone } from '@/lib/format-date';
import { formatFileSize } from '@/lib/format-file-size';

/**
 * Lampiran terlihat pasien (design/06 §3 `patient/visits/show`, FILE-05, D-191 a, D-192 d/f): judul "Lampiran" + total,
 * baris kotak ikon netral, nama, "{JENIS} · {ukuran} · {tanggal jam zona cabang}" (pola D-187 d tanpa pengunggah dan tanpa
 * penanda visibilitas), ghost "Unduh" ke route unduh terotorisasi (D-185). Kosong: bingkai + kalimat (design/04 §10).
 */
export function PatientVisitFileList({
    files,
    timeZone,
}: {
    files: PatientVisitFile[];
    timeZone: string;
}) {
    return (
        <section
            data-test="patient-visit-files"
            aria-labelledby="patient-visit-files-title"
            className="rounded-2xl border border-border bg-card p-4 md:p-5"
        >
            <div className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                <h2
                    id="patient-visit-files-title"
                    className="text-base font-semibold"
                >
                    Lampiran
                </h2>
                {files.length > 0 && (
                    <p className="text-sm text-muted-foreground tabular-nums">
                        {`${files.length} lampiran`}
                    </p>
                )}
            </div>

            {files.length === 0 ? (
                <p className="mt-3 text-base text-muted-foreground">
                    Belum ada lampiran untuk kunjungan ini.
                </p>
            ) : (
                <ul className="mt-2 flex flex-col">
                    {files.map((file) => {
                        const Icon = file.mime_type.startsWith('image/')
                            ? FileImage
                            : FileText;

                        return (
                            <li
                                key={file.id}
                                data-test={`patient-visit-file-${file.id}`}
                                className="flex items-center gap-3 border-b border-rule py-3 last:border-b-0"
                            >
                                <div className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-muted text-foreground">
                                    <Icon aria-hidden className="size-5" />
                                </div>
                                <div className="min-w-0 flex-1 space-y-1">
                                    <p className="text-base font-semibold break-words">
                                        {file.name}
                                    </p>
                                    <p className="text-sm break-words text-muted-foreground tabular-nums">
                                        {[
                                            fileTypeLabel(file.mime_type),
                                            formatFileSize(file.size),
                                            formatDateTimeWithZone(
                                                file.created_at,
                                                timeZone,
                                            ),
                                        ].join(' · ')}
                                    </p>
                                </div>
                                <Button
                                    asChild
                                    variant="ghost"
                                    className={`${CONTROL_SIZE} shrink-0 rounded-lg px-3`}
                                >
                                    <a
                                        href={file.download_url}
                                        download
                                        aria-label={`Unduh ${file.name}`}
                                        data-test={`patient-visit-file-download-${file.id}`}
                                    >
                                        <Download aria-hidden />
                                        Unduh
                                    </a>
                                </Button>
                            </li>
                        );
                    })}
                </ul>
            )}
        </section>
    );
}
