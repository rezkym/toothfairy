import { useId } from 'react';
import type { ReactNode } from 'react';

import { patientDelayText } from '@/components/appointments/queue-today';
import type { MyAppointmentStatus } from '@/components/appointments/queue-today';
import { FreshnessIndicator } from '@/components/live/freshness-indicator';
import { appointmentStatusTone } from '@/components/sessions/session-options';
import { Badge } from '@/components/ui/badge';
import { Skeleton } from '@/components/ui/skeleton';
import { POLLING_INTERVAL_FAST_MS, usePolling } from '@/hooks/use-polling';
import type { PollingResult } from '@/hooks/use-polling';
import { show } from '@/routes/polling/my-appointments';
import { Card } from '@/components/ui/card';

/** Data props yang dimiliki halaman sebelum respons polling pertama. */
export type QueueTodayAppointment = {
    id: number;
    patient_name: string;
    branch_timezone: string;
    status: string;
    status_label: string;
    /** Detail pendaftaran punya nomor di props; Beranda tidak (undefined = skeleton sampai respons pertama). */
    queue_number?: number | null;
};

/** Nomor besar portal pasien: 32px/40px 700 (design/02-design-tokens.md §6.2, satu-satunya ukuran > 24px), dari fungsi spasi tema [D-158 butir 7]. */
const BIG_NUMBER =
    'text-[length:--spacing(8)] leading-10 font-bold tabular-nums';

function numberText(value: number | null): string {
    return value === null ? '—' : String(value);
}

/** Balok skeleton seukuran angka 32px (design/04-components/05-overlays-feedback.md §8), tanpa lompat layout. */
function NumberSkeleton() {
    return <Skeleton className="h-10 w-12 bg-muted" />;
}

/** Seksi "Antrean hari ini" (domains/05-queue/ui.md §3) di Beranda dan detail pendaftaran. */
export function QueueTodaySection({ children }: { children: ReactNode }) {
    const titleId = useId();

    return (
        <section
            data-test="queue-today"
            aria-labelledby={titleId}
            className="flex flex-col gap-3"
        >
            <h2 id={titleId} className="text-lg font-semibold">
                Antrean hari ini
            </h2>
            {children}
        </section>
    );
}

/**
 * Kartu "Antrean hari ini" (domains/05-queue/ui.md §3, QUEUE-03/09, D-158): latar `--brand-pink-soft` tanpa border/bayangan, nama
 * pasien + badge status, "Nomor Anda" dan "Sedang dilayani" 32px/700, indikator kesegaran di kaki (design/04-components/02-cards-alerts-badges.md §9). Nilai
 * dari `polling.my-appointments.show`; hanya "Sedang dilayani" yang live region (design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis). Bila sesi punya jadwal mundur aktif, kalimat baku jadwal mundur
 * tampil di bawah angka, hanya dari polling [D-716]. Tanpa identitas pasien lain.
 */
export function QueueTodayCard({
    appointment,
    polling,
}: {
    appointment: QueueTodayAppointment;
    polling: PollingResult<MyAppointmentStatus>;
}) {
    const { data } = polling;
    const status = data?.status ?? appointment.status;
    const statusLabel = data?.status_label ?? appointment.status_label;
    const queueNumber =
        data === null ? appointment.queue_number : data.queue_number;
    const id = appointment.id;

    return (
        <Card
            data-test={`queue-today-card-${id}`}
            className="border-0 bg-brand-pink-soft"
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <p className="min-w-0 text-base font-semibold break-words">
                    {appointment.patient_name}
                </p>
                <Badge tone={appointmentStatusTone(status)}>
                    {statusLabel}
                </Badge>
            </div>

            <dl className="grid grid-cols-2 gap-4">
                <div className="min-w-0">
                    <dt className="text-sm text-muted-foreground">
                        Nomor Anda
                    </dt>
                    <dd
                        data-test={`queue-today-number-${id}`}
                        className={BIG_NUMBER}
                    >
                        {queueNumber === undefined ? (
                            <NumberSkeleton />
                        ) : (
                            numberText(queueNumber)
                        )}
                    </dd>
                </div>
                <div className="min-w-0">
                    <dt className="text-sm text-muted-foreground">
                        Sedang dilayani
                    </dt>
                    <dd
                        data-test={`queue-today-serving-${id}`}
                        aria-live="polite"
                        className={BIG_NUMBER}
                    >
                        {data === null ? (
                            <NumberSkeleton />
                        ) : (
                            numberText(data.current_queue_number)
                        )}
                    </dd>
                </div>
            </dl>

            {data?.delay_minutes != null && (
                <p data-test={`queue-today-delay-${id}`} className="text-sm">
                    {patientDelayText(data.delay_minutes)}
                </p>
            )}

            <FreshnessIndicator
                lastUpdatedAt={polling.lastUpdatedAt}
                isStale={polling.isStale}
                timeZone={appointment.branch_timezone}
                onRetry={polling.refresh}
            />
        </Card>
    );
}

/** Polling status pendaftaran milik akun tiap 2 dtk (02-architecture.md §Polling); `enabled` false = tanpa request. */
export function useMyAppointmentStatus(
    appointmentId: number,
    enabled = true,
): PollingResult<MyAppointmentStatus> {
    return usePolling<MyAppointmentStatus>(
        show.url(appointmentId),
        POLLING_INTERVAL_FAST_MS,
        { enabled },
    );
}

/** Kartu Beranda: satu polling per pendaftaran hari ini (keluarga bisa > 1). */
export function LiveQueueTodayCard({
    appointment,
}: {
    appointment: QueueTodayAppointment;
}) {
    const polling = useMyAppointmentStatus(appointment.id);

    return <QueueTodayCard appointment={appointment} polling={polling} />;
}
