import { Link } from '@inertiajs/react';
import { useRef } from 'react';
import type { RefObject } from 'react';
import { NeedsAttentionAppointmentList } from '@/components/dashboard/needs-attention-appointment-list';
import { useNoShowDialog } from '@/components/dashboard/use-no-show-dialog';
import { NeedsAttentionSessionList } from '@/components/dashboard/needs-attention-session-list';
import {
    attentionTotal,
    needsAttentionText,
} from '@/components/dashboard/needs-attention-text';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { index as sessionsIndex } from '@/routes/staff/sessions';
import type { NeedsAttention } from '@/types/needs-attention';

/**
 * Kartu "Perlu ditangani" di `staff/dashboard` (domains/04-booking/ui.md §2.7, PK-26, D-529): Alert warning tepat di bawah Pengingat,
 * tanpa placeholder bila tidak ada baris. Tiap jenis kartu menjadi satu bagian di dalam Alert yang sama.
 */
export function NeedsAttentionCard({
    needsAttention,
    focusFallback,
}: {
    needsAttention: NeedsAttention;
    /**
     * Tujuan fokus setelah dialog Tandai Tidak Hadir ditutup bila kartunya sudah hilang karena baris terakhir ditangani (wadah isi halaman,
     * design/06-accessibility.md §Fokus keyboard). Kartu kosong tidak merender apa pun yang terlihat, tetapi dialognya tetap terpasang.
     */
    focusFallback?: RefObject<HTMLElement | null>;
}) {
    const { sessions, appointments } = needsAttention;
    const alertRef = useRef<HTMLDivElement>(null);
    const noShow = useNoShowDialog({
        fallback: () => alertRef.current ?? focusFallback?.current,
    });

    if (attentionTotal(needsAttention) === 0) {
        return <>{noShow.dialog}</>;
    }

    return (
        <Alert
            ref={alertRef}
            variant="warning"
            tabIndex={-1}
            className="outline-hidden"
            data-test="dashboard-needs-attention"
        >
            <AlertTitle>{needsAttentionText.title}</AlertTitle>
            <AlertDescription className="gap-4">
                {sessions !== undefined && sessions.total > 0 && (
                    <section className="w-full space-y-3">
                        <p className="text-xs font-medium">
                            {needsAttentionText.sessionsSubtitle}
                        </p>
                        <NeedsAttentionSessionList
                            sessions={sessions}
                            action={(row) => (
                                <Button
                                    asChild
                                    variant="outline"
                                    className="h-11 w-full shrink-0 md:h-10 md:w-auto"
                                >
                                    <Link
                                        href={sessionsIndex({
                                            query: {
                                                date: row.date,
                                                doctor_id: row.doctor_id,
                                                branch_id: row.branch_id,
                                            },
                                        })}
                                        data-test="dashboard-needs-attention-view"
                                    >
                                        {needsAttentionText.viewSession}
                                    </Link>
                                </Button>
                            )}
                        />
                    </section>
                )}
                {appointments !== undefined && appointments.total > 0 && (
                    <section className="w-full space-y-3">
                        <p className="text-xs font-medium">
                            {needsAttentionText.appointmentsSubtitle}
                        </p>
                        <NeedsAttentionAppointmentList
                            appointments={appointments}
                            onMarkNoShow={noShow.open}
                        />
                    </section>
                )}
            </AlertDescription>
            {noShow.dialog}
        </Alert>
    );
}
