import { CalendarCheck } from 'lucide-react';

import type { StaffAppointmentDetail } from '@/components/appointments/staff-appointment-detail';
import { appointmentStatusTone } from '@/components/sessions/session-options';
import { Badge } from '@/components/ui/badge';

/**
 * Header objek `staff/appointments/show` (domains/04-booking/ui.md §2.4, design/03-layout-navigation.md §5, D-142): kotak ikon netral, h1 "Pendaftaran {nomor
 * BK}" + badge `status_label` (tone design/04-components/02-cards-alerts-badges.md §8.1) dan angka kanan "Nomor antrean" ("—" bila belum disetujui). Keputusan
 * USER (b) 11 Nov 2026: <1024px judul ada di top bar ("Pendaftaran", D-46) dan nomor BK lengkap tampil sebagai paragraf
 * tepat di bawahnya, tanpa dipotong; ≥1024px h1 ada di sini dan paragraf itu disembunyikan.
 */
export function StaffAppointmentDetailHeader({
    appointment,
}: {
    appointment: StaffAppointmentDetail;
}) {
    return (
        <header
            data-test="appointment-detail-header"
            className="flex flex-col gap-4 md:flex-row md:items-start md:justify-between"
        >
            <div className="flex min-w-0 items-start gap-3">
                <div className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-muted text-foreground">
                    <CalendarCheck aria-hidden className="size-5" />
                </div>
                <div className="min-w-0 space-y-1">
                    <p
                        data-test="appointment-reference"
                        className="text-lg font-semibold break-all tabular-nums lg:hidden"
                    >
                        {appointment.reference_number}
                    </p>
                    <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <h1 className="hidden text-2xl font-semibold break-words lg:block">
                            Pendaftaran {appointment.reference_number}
                        </h1>
                        <Badge tone={appointmentStatusTone(appointment.status)}>
                            {appointment.status_label}
                        </Badge>
                    </div>
                </div>
            </div>

            {/* Ponsel: di bawah judul (design/03-layout-navigation.md §5 butir 5); ≥768px: kanan header, rata kanan. */}
            <div data-test="queue-number" className="md:text-right">
                <p className="text-sm text-muted-foreground">Nomor antrean</p>
                <p
                    data-test="queue-number-value"
                    className="text-2xl font-bold tabular-nums"
                >
                    {appointment.queue_number ?? '—'}
                </p>
            </div>
        </header>
    );
}
