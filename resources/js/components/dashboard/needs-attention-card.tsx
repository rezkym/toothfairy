import { Link } from '@inertiajs/react';
import { NeedsAttentionSessionList } from '@/components/dashboard/needs-attention-session-list';
import { needsAttentionText } from '@/components/dashboard/needs-attention-text';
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
}: {
    needsAttention: NeedsAttention;
}) {
    const { sessions } = needsAttention;

    if (sessions.total === 0) {
        return null;
    }

    return (
        <Alert variant="warning" data-test="dashboard-needs-attention">
            <AlertTitle>{needsAttentionText.title}</AlertTitle>
            <AlertDescription>
                <section className="space-y-3">
                    <h2 className="text-sm font-semibold">
                        {needsAttentionText.sessionsSubtitle}
                    </h2>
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
            </AlertDescription>
        </Alert>
    );
}
