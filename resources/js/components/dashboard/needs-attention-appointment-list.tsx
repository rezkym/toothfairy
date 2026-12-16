import { Link } from '@inertiajs/react';
import {
    appointmentRowMeta,
    needsAttentionText,
    queueNumberText,
    remainingText,
} from '@/components/dashboard/needs-attention-text';
import type { MarkNoShowTarget } from '@/components/queue/mark-no-show-dialog';
import { appointmentStatusTone } from '@/components/sessions/session-options';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { create as createWalkIn } from '@/routes/staff/walk-in';
import type { NeedsAttention } from '@/types/needs-attention';

/** Pemicu di daftar = outline bertuliskan merah, bukan isi merah (pola layar Antrean, `queue-selected-actions.tsx`). */
const DANGER_OUTLINE = 'text-danger-foreground hover:text-danger-foreground';
const ACTION_SIZE = 'h-11 w-full md:h-10 md:w-auto';

type Props = {
    appointments: NonNullable<NeedsAttention['appointments']>;
    /** Kelas tambahan tiap baris (panel kalender memberi permukaan netral seperti baris panel lain). */
    rowClassName?: string;
    /** Klik "Tandai Tidak Hadir" pada baris; pemilik daftar membuka dialognya (`useNoShowDialog`). */
    onMarkNoShow: (target: MarkNoShowTarget, trigger: HTMLElement) => void;
};

/**
 * Daftar baris "perlu ditangani" jenis 2: pasien Terdaftar, Terlambat, atau Menunggu yang tersisa setelah sesi lewat (domains/04-booking/ui.md §2.7,
 * PK-38, D-698, D-699), dipakai kartu dashboard dan panel kalender. Dua aksi saja: "Pindah jadwal" (tautan ke halaman ubah jadwal petugas, bila
 * `can_reschedule`) dan "Tandai Tidak Hadir" (dialog dengan kalimat akibat dari server). Dialognya dimiliki pemilik daftar (`use-no-show-dialog.tsx`).
 */
export function NeedsAttentionAppointmentList({
    appointments,
    rowClassName,
    onMarkNoShow,
}: Props) {
    const remaining = appointments.total - appointments.rows.length;

    return (
        <div className="space-y-3">
            <ul className="space-y-3">
                {appointments.rows.map((row) => (
                    <li
                        key={row.appointment_id}
                        className={cn(
                            // Dua tombol di samping teks hanya muat di ≥1280 px; di bawahnya teks diberi lebar penuh dan tombol di bawahnya (di 768 px teks terjepit).
                            'flex flex-col gap-2 xl:flex-row xl:items-center xl:justify-between xl:gap-4',
                            rowClassName,
                        )}
                    >
                        <div className="min-w-0 space-y-1">
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="text-sm font-medium break-words">
                                    {row.patient_name}
                                </span>
                                <span className="text-sm tabular-nums">
                                    {queueNumberText(row.queue_number)}
                                </span>
                                <Badge tone={appointmentStatusTone(row.status)}>
                                    {row.status_label}
                                </Badge>
                            </div>
                            <p className="text-sm">{appointmentRowMeta(row)}</p>
                        </div>
                        <div className="flex flex-col gap-2 md:flex-row">
                            {row.can_reschedule && (
                                <Button
                                    asChild
                                    variant="outline"
                                    className={ACTION_SIZE}
                                >
                                    <Link
                                        href={createWalkIn({
                                            query: {
                                                reschedule_appointment_id:
                                                    row.appointment_id,
                                            },
                                        })}
                                    >
                                        {needsAttentionText.reschedule}
                                    </Link>
                                </Button>
                            )}
                            <Button
                                type="button"
                                variant="outline"
                                className={cn(ACTION_SIZE, DANGER_OUTLINE)}
                                onClick={(event) => {
                                    onMarkNoShow(
                                        {
                                            id: row.appointment_id,
                                            patientName: row.patient_name,
                                            notice: appointments.no_show_notice,
                                        },
                                        event.currentTarget,
                                    );
                                }}
                            >
                                {needsAttentionText.markNoShow}
                            </Button>
                        </div>
                    </li>
                ))}
            </ul>
            {remaining > 0 && (
                <p className="text-sm text-muted-foreground">
                    {remainingText(remaining)}
                </p>
            )}
        </div>
    );
}
