import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';

/**
 * Rekomendasi Tidak Hadir di bawah baris `late` (domains/05-queue/ui.md §3, domains/05-queue/spec.md §3 QUEUE-12 (dulu Q44); teks D-151): alert `warning` kecil
 * tanpa angka menit (props baris tidak memuat batas) + tombol `outline` "Tandai Tidak Hadir" **hanya bila** `onMarkNoShow`
 * dipasang. Aksi dan dialog konfirmasi = MT-T5.3-01/03; sistem sebatas merekomendasikan, status berubah setelah petugas
 * mengonfirmasi.
 */
export function LateRecommendation({
    appointmentId,
    patientName,
    onMarkNoShow,
}: {
    appointmentId: number;
    patientName: string;
    onMarkNoShow?: () => void;
}) {
    return (
        <Alert
            variant="warning"
            data-test={`late-recommendation-${appointmentId}`}
            className="py-2"
        >
            <AlertDescription className="flex flex-wrap items-center gap-x-3 gap-y-2">
                <span>
                    Belum check-in setelah batas toleransi. Tandai tidak hadir?
                </span>
                {onMarkNoShow && (
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        aria-label={`Tandai Tidak Hadir ${patientName}`}
                        data-test={`mark-no-show-${appointmentId}`}
                        className="h-11 md:h-8"
                        onClick={onMarkNoShow}
                    >
                        Tandai Tidak Hadir
                    </Button>
                )}
            </AlertDescription>
        </Alert>
    );
}
