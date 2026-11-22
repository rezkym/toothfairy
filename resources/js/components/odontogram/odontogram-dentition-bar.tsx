import { dentitionBasisText } from '@/components/odontogram/dentition';
import type { DentitionBasis } from '@/components/odontogram/dentition';
import { JawSwitch } from '@/components/odontogram/odontogram-jaw-switch';
import type { ArchJaw } from '@/components/odontogram/odontogram-arch';
import { OdontogramModeSwitch } from '@/components/odontogram/odontogram-mode-switch';
import type { OdontogramMode } from '@/components/odontogram/odontogram-options';
import { Button } from '@/components/ui/button';

/**
 * Baris kontrol sekunder: rahang di kiri, jenis gigi di kanan — teks tenang, bukan pil. Pengalih jenis gigi tetap kontrol
 * terakhir sebelum gigi (urutan Tab).
 */
export function OdontogramDentitionBar({
    jaw,
    mode,
    basis,
    ageYears,
    canSave,
    onJawChange,
    onModeChange,
    onReset,
}: {
    jaw: ArchJaw;
    mode: OdontogramMode;
    basis: DentitionBasis;
    ageYears: number | null;
    /** Pilihan manual disimpan per pasien; tanpa hak, hanya untuk tampilan ini. */
    canSave: boolean;
    onJawChange: (jaw: ArchJaw) => void;
    onModeChange: (mode: OdontogramMode) => void;
    onReset: () => void;
}) {
    const manual = basis === 'manual';

    return (
        <div
            data-test="odontogram-dentition"
            className="flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-border pt-3"
        >
            <JawSwitch jaw={jaw} onChange={onJawChange} />
            <div className="flex min-w-0 flex-wrap items-center gap-x-2 md:ml-auto">
                <p className="min-w-0 text-(length:--odo-text-label) text-muted-foreground">
                    <span className="font-semibold text-foreground">
                        Jenis gigi
                    </span>
                    {` · ${dentitionBasisText(basis, ageYears)}`}
                    {manual && !canSave && ' (tidak disimpan)'}
                </p>
                {manual && canSave && (
                    <Button
                        type="button"
                        variant="link"
                        onClick={onReset}
                        className="rounded-full px-2 text-(length:--odo-text-label)"
                    >
                        Kembali otomatis
                    </Button>
                )}
                <OdontogramModeSwitch mode={mode} onChange={onModeChange} />
            </div>
        </div>
    );
}
