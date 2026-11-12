import { Link } from '@inertiajs/react';
import { ClipboardList } from 'lucide-react';

import { CONTROL_SIZE } from '@/components/form-sheet';
import { Button } from '@/components/ui/button';
import type { StaffVisitHistoryItem } from '@/components/visits-history/patient-visit';
import { formatLongDate } from '@/lib/format-date';
import { show } from '@/routes/staff/visits';

/**
 * Daftar kunjungan petugas (design/06 §4, design/04 §7.1/§7.2/§10, D-191 e, D-192 e/f): dipakai kartu "Riwayat kunjungan dari
 * dokter lain" di `staff/visits/show` (ACCESS-12) dan tab "Kunjungan" `staff/patients/show`. Judul + total "{n} kunjungan";
 * baris kotak ikon netral, tanggal lengkap zona cabang kunjungan, "dokter · cabang", ghost "Lihat kunjungan" →
 * `staff/visits/show`. Kosong: bingkai + `emptyText`.
 */
export function StaffVisitHistoryList({
    testId,
    heading,
    emptyText,
    visits,
}: {
    testId: string;
    heading: string;
    emptyText: string;
    visits: StaffVisitHistoryItem[];
}) {
    const titleId = `${testId}-title`;

    return (
        <section
            data-test={testId}
            aria-labelledby={titleId}
            className="rounded-2xl border border-border bg-card p-4 md:p-5"
        >
            <div className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                <h2 id={titleId} className="text-base font-semibold">
                    {heading}
                </h2>
                {visits.length > 0 && (
                    <p className="text-sm text-muted-foreground tabular-nums">
                        {`${visits.length} kunjungan`}
                    </p>
                )}
            </div>

            {visits.length === 0 ? (
                <p className="mt-3 text-base text-muted-foreground">
                    {emptyText}
                </p>
            ) : (
                <ul className="mt-2 flex flex-col">
                    {visits.map((visit) => {
                        const date = formatLongDate(
                            visit.started_at,
                            visit.branch_timezone,
                        );

                        return (
                            <li
                                key={visit.id}
                                data-test={`${testId}-${visit.id}`}
                                className="flex items-center gap-3 border-b border-rule py-3 last:border-b-0"
                            >
                                <div className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-muted text-foreground">
                                    <ClipboardList
                                        aria-hidden
                                        className="size-5"
                                    />
                                </div>
                                <div className="min-w-0 flex-1 space-y-1">
                                    <p className="text-base font-semibold break-words tabular-nums">
                                        {date}
                                    </p>
                                    <p className="text-sm break-words text-muted-foreground">
                                        {`${visit.doctor_name} · ${visit.branch_name}`}
                                    </p>
                                </div>
                                <Button
                                    asChild
                                    variant="ghost"
                                    className={`${CONTROL_SIZE} shrink-0 rounded-lg px-3`}
                                >
                                    <Link
                                        href={show(visit.id)}
                                        aria-label={`Lihat kunjungan ${date}`}
                                    >
                                        Lihat kunjungan
                                    </Link>
                                </Button>
                            </li>
                        );
                    })}
                </ul>
            )}
        </section>
    );
}
