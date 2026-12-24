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
 * Tab Lampiran `staff/visits/show` (domains/06-clinical-records/ui.md §2.2, FILE-02/05, D-185, D-186, D-187): kartu unggah + daftar lampiran dengan
 * switch visibilitas per file. Klik switch = PUT `staff.files.visibility.update` satu file, menunggu respons (tidak
 * optimistic); selama proses switch lain nonaktif; status baru dari props + toast server; galat 422 = alert danger
 * (pola D-183). Tanpa `can_view_files`: alert info saja (D-187 b). Berhak melihat tanpa `can_manage_files`: daftar tanpa
 * kartu unggah dan switch.
 */
export function VisitFilesPanel({
    visitId,
    branchTimezone,
    files,
    canViewFiles,
    canManageFiles,
}: {
    visitId: number;
    branchTimezone: string;
    files: StaffMedicalFile[];
    canViewFiles: boolean;
    canManageFiles: boolean;
}) {
    const [savingId, setSavingId] = useState<number | null>(null);
    const [error, setError] = useState<string | null>(null);

    if (!canViewFiles) {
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
            {canManageFiles && <MedicalFileUpload visitId={visitId} />}
            {error !== null && (
                <Alert
                    variant="danger"
                    data-test="medical-file-visibility-error"
                >
                    <AlertDescription>{error}</AlertDescription>
                </Alert>
            )}
            <MedicalFileList
                heading="Lampiran kunjungan"
                emptyText="Belum ada lampiran untuk kunjungan ini."
                timeZone={branchTimezone}
                files={files}
                visibility={
                    canManageFiles ? { savingId, onToggle: toggle } : undefined
                }
            />
        </div>
    );
}
