import InputError from '@/components/input-error';
import {
    entryTestId,
    isInactiveCondition,
    sortEntries,
} from '@/components/odontogram/odontogram-options';
import type {
    OdontogramDraftEntry,
    ToothConditionOption,
} from '@/components/odontogram/odontogram-options';
import { Badge } from '@/components/ui/badge';
import { formatLongDate } from '@/lib/format-date';

/**
 * Daftar baris "Entri kunjungan ini" (design/04-components/03-tables-lists.md §Daftar baris dan ringkasan + domains/07-odontogram/ui.md §3.6, D-180 d): kotak nomor gigi, "Gigi 36 · permukaan", kondisi,
 * catatan, asal "Kondisi terakhir · {tanggal}" untuk titik awal (D-180 c), badge "Tidak tersedia" untuk kondisi nonaktif
 * dan galat 422 server per baris (D-180 e).
 */
export function OdontogramEntryList({
    entries,
    conditions,
    errors,
    timeZone,
}: {
    entries: OdontogramDraftEntry[];
    conditions: ToothConditionOption[];
    errors: Record<string, string>;
    timeZone: string;
}) {
    return (
        <section className="grid gap-2">
            <h3 className="text-base font-semibold">Entri kunjungan ini</h3>
            {entries.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    Belum ada kondisi gigi yang dicatat.
                </p>
            ) : (
                <ul className="grid gap-x-6 md:grid-cols-2 xl:grid-cols-3">
                    {sortEntries(entries).map((entry) => {
                        const testId = entryTestId('odontogram-entry', entry);

                        return (
                            <li
                                key={testId}
                                data-test={testId}
                                className="flex min-h-12 items-start gap-3 border-b border-rule py-2"
                            >
                                <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-muted text-sm font-semibold tabular-nums">
                                    {entry.tooth_number}
                                </span>
                                <div className="grid min-w-0 flex-1 gap-0.5">
                                    <p className="text-sm font-semibold break-words">
                                        Gigi {entry.tooth_number} ·{' '}
                                        {entry.surface_label}
                                    </p>
                                    <p className="text-sm break-words text-muted-foreground">
                                        {entry.condition_label}
                                        {entry.note !== null &&
                                            ` · ${entry.note}`}
                                    </p>
                                    {entry.recorded_on !== null && (
                                        <p className="text-sm text-muted-foreground">
                                            {`Kondisi terakhir · ${formatLongDate(entry.recorded_on, timeZone)}`}
                                        </p>
                                    )}
                                    <InputError
                                        id={`${testId}-error`}
                                        data-test={`${testId}-error`}
                                        message={errors[testId]}
                                    />
                                </div>
                                {isInactiveCondition(entry, conditions) && (
                                    <Badge tone="warning">Tidak tersedia</Badge>
                                )}
                            </li>
                        );
                    })}
                </ul>
            )}
        </section>
    );
}
