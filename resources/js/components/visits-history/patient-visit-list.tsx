import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';

import type { PatientVisitListItem } from '@/components/visits-history/patient-visit';
import { HISTORY_FOCUS_RING } from '@/components/visits-history/patient-history-tabs';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Card } from '@/components/ui/card';
import { useInitials } from '@/hooks/use-initials';
import { formatLongDate } from '@/lib/format-date';
import { cn } from '@/lib/utils';
import { show } from '@/routes/patient/visits';

/**
 * Daftar `patient/visits/index` (design/06 §3, design/04 §7.2, MED-11, D-191 a, D-192 f): kartu dasar berbingkai, baris
 * dalam urutan server — avatar inisial, nama pasien (selalu disebut, design/07 §6), tanggal lengkap zona cabang, "dokter ·
 * cabang"; seluruh baris tautan ke detail. Kosong: "Belum ada riwayat kunjungan." (design/04 §10).
 */
export function PatientVisitList({
    visits,
    emptyText = 'Belum ada riwayat kunjungan.',
}: {
    visits: PatientVisitListItem[];
    emptyText?: string;
}) {
    const getInitials = useInitials();

    return (
        <Card
            role="region"
            data-test="patient-visits"
            aria-label="Daftar riwayat kunjungan"
        >
            {visits.length === 0 ? (
                <p className="text-base text-muted-foreground">{emptyText}</p>
            ) : (
                <ul className="-my-1 flex flex-col">
                    {visits.map((visit) => {
                        const date = formatLongDate(
                            visit.started_at,
                            visit.branch_timezone,
                        );

                        return (
                            <li
                                key={visit.id}
                                data-test={`patient-visit-${visit.id}`}
                                className="group/row"
                            >
                                <Link
                                    href={show(visit.id)}
                                    aria-label={`Lihat kunjungan ${visit.patient_name} ${date}`}
                                    className={cn(
                                        '-mx-2 flex items-center gap-3 rounded-lg px-2 hover:bg-accent',
                                        HISTORY_FOCUS_RING,
                                    )}
                                >
                                    <Avatar className="size-10 shrink-0">
                                        <AvatarFallback className="bg-muted text-sm font-semibold text-foreground">
                                            {getInitials(visit.patient_name)}
                                        </AvatarFallback>
                                    </Avatar>
                                    <div className="flex min-h-16 min-w-0 flex-1 items-center gap-3 border-b border-rule py-3 group-last/row:border-b-0">
                                        <div className="min-w-0 flex-1 space-y-1">
                                            <p className="text-base font-semibold break-words">
                                                {visit.patient_name}
                                            </p>
                                            <p className="text-sm break-words text-foreground tabular-nums">
                                                {date}
                                            </p>
                                            <p className="text-sm break-words text-muted-foreground">
                                                {`${visit.doctor_name} · ${visit.branch_name}`}
                                            </p>
                                        </div>
                                        <ChevronRight
                                            aria-hidden
                                            className="size-5 shrink-0 text-muted-foreground"
                                        />
                                    </div>
                                </Link>
                            </li>
                        );
                    })}
                </ul>
            )}
        </Card>
    );
}
