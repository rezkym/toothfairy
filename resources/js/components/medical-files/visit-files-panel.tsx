import { router } from '@inertiajs/react';
import { useState } from 'react';

import MedicalFileController from '@/actions/App/Http/Controllers/Staff/MedicalFileController';
import type { StaffMedicalFile } from '@/components/medical-files/medical-file';
import {
    MedicalFileList,
    NoFilePermissionAlert,
} from '@/components/medical-files/medical-file-list';
import { MedicalFileUpload } from '@/components/medical-files/medical-file-upload';
import { Alert, AlertDescription } from '@/components/ui/alert';

/**
 * Tab Lampiran `staff/visits/show` (design/06 §4, FILE-02/05, D-185, D-186, D-187): kartu unggah + daftar lampiran dengan
 * switch visibilitas per file. Klik switch = PUT `staff.files.visibility.update` satu file, menunggu respons (tidak
 * optimistic); selama proses switch lain nonaktif; status baru dari props + toast server; galat 422 = alert danger
 * (pola D-183). Tanpa `can_manage_files`: alert info saja (D-187 b).
 */
export function VisitFilesPanel({
    visitId,
    branchTimezone,
    files,
    canManageFiles,
}: {
    visitId: number;
    branchTimezone: string;
    files: StaffMedicalFile[];
    canManageFiles: boolean;
}) {
    const [savingId, setSavingId] = useState<number | null>(null);
    const [error, setError] = useState<string | null>(null);

    if (!canManageFiles) {
        return <NoFilePermissionAlert />;
    }

    function toggle(fileId: number, visible: boolean) {
        if (savingId !== null) {
            return;
        }

        router.put(
            MedicalFileController.updateVisibility.url(fileId),
            { is_visible_to_patient: visible },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => {
                    setSavingId(fileId);
                    setError(null);
                },
                onError: (errors) => setError(Object.values(errors)[0] ?? null),
                onFinish: () => setSavingId(null),
            },
        );
    }

    return (
        <div data-test="visit-files-panel" className="grid gap-4">
            <MedicalFileUpload visitId={visitId} />
            {error !== null && (
                <Alert
                    variant="danger"
                    data-test="medical-file-visibility-error"
                >
                    <AlertDescription>{error}</AlertDescription>
                </Alert>
            )}
            <MedicalFileList
                variant="visit"
                heading="Lampiran kunjungan"
                emptyText="Belum ada lampiran untuk kunjungan ini."
                timeZone={branchTimezone}
                files={files}
                visibility={{ savingId, onToggle: toggle }}
            />
        </div>
    );
}
