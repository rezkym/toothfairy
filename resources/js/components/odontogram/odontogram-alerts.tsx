import { entryTestId } from '@/components/odontogram/odontogram-options';
import type { OdontogramDraftEntry } from '@/components/odontogram/odontogram-options';
import { Alert, AlertDescription } from '@/components/ui/alert';

/**
 * Alert tab Odontogram (design/04-components/02-cards-alerts-badges.md §3 + design/04-components/05-overlays-feedback.md §7, D-180 c/e): danger = galat 422 server; info = kondisi terakhir dipakai
 * sebagai titik awal (kalimat simpan hanya bila bisa diubah); warning = entri berkondisi tidak tersedia.
 */
export function OdontogramAlerts({
    error,
    startingPoint,
    editable,
    inactive,
}: {
    error: string | null;
    startingPoint: boolean;
    editable: boolean;
    inactive: OdontogramDraftEntry[];
}) {
    if (error === null && !startingPoint && inactive.length === 0) {
        return null;
    }

    return (
        <div className="grid gap-3">
            {error !== null && (
                <Alert variant="danger" data-test="odontogram-error">
                    <AlertDescription>{error}</AlertDescription>
                </Alert>
            )}
            {startingPoint && (
                <Alert variant="info">
                    <AlertDescription data-test="odontogram-starting-point">
                        {editable
                            ? 'Odontogram kunjungan ini belum disimpan. Grafik menampilkan kondisi terakhir dari kunjungan sebelumnya sebagai titik awal.'
                            : 'Grafik menampilkan kondisi terakhir dari kunjungan sebelumnya sebagai titik awal.'}
                    </AlertDescription>
                </Alert>
            )}
            {inactive.length > 0 && (
                <Alert variant="warning">
                    <AlertDescription data-test="odontogram-inactive">
                        {inactive.map((entry) => (
                            <p key={entryTestId('inactive', entry)}>
                                {`Kondisi ${entry.condition_label} pada gigi ${entry.tooth_number} sudah tidak tersedia. Ganti kondisinya sebelum menyimpan.`}
                            </p>
                        ))}
                    </AlertDescription>
                </Alert>
            )}
        </div>
    );
}
