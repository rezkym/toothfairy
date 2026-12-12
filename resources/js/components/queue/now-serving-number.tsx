/**
 * Angka kanan header antrean "Sedang dilayani N" (domains/05-queue/ui.md §2, design/03-layout-navigation.md §5 butir 4, D-148, D-149 butir 2): label 14px
 * abu + nilai 24px/700 `tabular-nums`; belum ada pasien yang diperiksa = "—".
 */
export function NowServingNumber({ value }: { value: number | null }) {
    return (
        <div data-test="now-serving" className="md:text-right">
            <p className="text-sm text-muted-foreground">Sedang dilayani</p>
            <p
                data-test="now-serving-value"
                className="text-2xl font-bold tabular-nums"
            >
                {value ?? '—'}
            </p>
        </div>
    );
}
