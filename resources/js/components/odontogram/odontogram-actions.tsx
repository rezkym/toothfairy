import { CONTROL_SIZE } from '@/components/form-sheet';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';

const BUTTON = `${CONTROL_SIZE} w-full md:w-auto`;

/**
 * Satu tombol utama tab Odontogram (design/04 §12, D-180 f): "Simpan" bila boleh menyimpan, selain itu "Ajukan
 * perubahan"; rata kanan desktop, penuh lebar ponsel (pola form Pemeriksaan). Status draf "Ada perubahan yang belum
 * disimpan." dan alert "Tidak ada perubahan odontogram yang diajukan." (D-180 g).
 */
export function OdontogramActions({
    canSave,
    processing,
    dirty,
    noChanges,
    onSave,
    onRequest,
}: {
    canSave: boolean;
    processing: boolean;
    dirty: boolean;
    noChanges: boolean;
    onSave: () => void;
    onRequest: () => void;
}) {
    return (
        <div className="grid gap-3">
            {noChanges && (
                <Alert variant="danger" data-test="odontogram-request-empty">
                    <AlertDescription>
                        Tidak ada perubahan odontogram yang diajukan.
                    </AlertDescription>
                </Alert>
            )}
            <div className="flex flex-col gap-2 md:flex-row-reverse md:items-center md:justify-start md:gap-4">
                {canSave ? (
                    <Button
                        type="button"
                        disabled={processing}
                        data-test="save-odontogram-button"
                        className={BUTTON}
                        onClick={onSave}
                    >
                        {processing && <Spinner />}
                        Simpan
                    </Button>
                ) : (
                    <Button
                        type="button"
                        data-test="odontogram-request-change-button"
                        className={BUTTON}
                        onClick={onRequest}
                    >
                        Ajukan perubahan
                    </Button>
                )}
                {dirty && (
                    <p
                        data-test="odontogram-dirty"
                        className="text-sm text-muted-foreground"
                    >
                        Ada perubahan yang belum disimpan.
                    </p>
                )}
            </div>
        </div>
    );
}
