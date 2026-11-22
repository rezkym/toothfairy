import { Link } from '@inertiajs/react';
import { ClipboardList } from 'lucide-react';

import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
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
    total = visits.length,
}: {
    testId: string;
    heading: string;
    emptyText: string;
    visits: StaffVisitHistoryItem[];
    /** Jumlah seluruh kunjungan bila daftar berpaginasi (meta.total); bawaan = baris yang tampil. */
    total?: number;
}) {
    const titleId = `${testId}-title`;

    return (
        <Card role="region" data-test={testId} aria-labelledby={titleId}>
            <div className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                <h2 id={titleId} className="text-base font-semibold">
                    {heading}
                </h2>
                {visits.length > 0 && (
                    <p className="text-sm text-muted-foreground tabular-nums">
                        {`${total} kunjungan`}
                    </p>
                )}
            </div>

            {visits.length === 0 ? (
                <p className="text-base text-muted-foreground">{emptyText}</p>
            ) : (
                <ul className="flex flex-col">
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
                                    className="shrink-0 rounded-lg px-3"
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
        </Card>
    );
}
