import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import type { LatestChangeRequest } from '@/components/visits/staff-visit';

/**
 * Alert di atas form Pemeriksaan (domains/06-clinical-records/ui.md §2.1 baris `staff/visits/show`, design/04-components/02-cards-alerts-badges.md §3): info "Perubahan perlu persetujuan
 * dokter." untuk asisten tanpa hak simpan (D-177 a1), dan danger bila permintaan terakhir asisten berstatus `conflict`
 * (D-176, teks lang `change_request_conflict_notification`, judul D-177 a4).
 */
export function ChangeRequestAlerts({
    showInfo,
    latestChangeRequest,
    patientName,
}: {
    showInfo: boolean;
    latestChangeRequest: LatestChangeRequest | null;
    patientName: string;
}) {
    const conflict = latestChangeRequest?.status === 'conflict';

    if (!showInfo && !conflict) {
        return null;
    }

    return (
        <div className="grid gap-3">
            {conflict && (
                <Alert
                    variant="danger"
                    data-test="change-request-conflict-alert"
                >
                    <AlertTitle>Permintaan perubahan konflik</AlertTitle>
                    <AlertDescription>
                        {`Permintaan perubahan catatan medis untuk ${patientName} mengalami konflik. Silakan ajukan ulang berdasarkan catatan terbaru.`}
                    </AlertDescription>
                </Alert>
            )}
            {showInfo && (
                <Alert variant="info" data-test="request-change-info">
                    <AlertDescription>
                        Perubahan perlu persetujuan dokter.
                    </AlertDescription>
                </Alert>
            )}
        </div>
    );
}
