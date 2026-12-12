import { Link } from '@inertiajs/react';
import { useId } from 'react';
import type { ReactNode } from 'react';
import { FOCUS_RING } from '@/components/patients/patient-link-styles';
import { sentenceEndingWithName } from '@/components/patients/patient-options';
import {
    APPOINTMENT_TONE_BORDER,
    appointmentStatusTone,
} from '@/components/sessions/session-options';
import type { StaffVisitHistoryItem } from '@/components/visits-history/patient-visit';
import TextLink from '@/components/text-link';
import { Badge } from '@/components/ui/badge';
import { Card } from '@/components/ui/card';
import {
    formatLongDate,
    formatShortDateInZone,
    formatTime,
    formatTimeWithZone,
} from '@/lib/format-date';
import { cn } from '@/lib/utils';
import { show as showAppointment } from '@/routes/staff/appointments';
import { show as showPatient } from '@/routes/staff/patients';
import { show as showVisit } from '@/routes/staff/visits';

/** Baris `summary.upcoming_appointments` (`StaffPatientUpcomingAppointmentResource`, D-341). */
export type UpcomingAppointment = {
    id: number;
    starts_at: string;
    ends_at: string;
    branch_timezone: string;
    doctor_name: string;
    branch_name: string;
    status: string;
    status_label: string;
    /** Gate `viewForStaff`: bila false baris tampil sebagai teks tanpa tautan. */
    can_view: boolean;
};

/** Prop `summary` `staff/patients/show` (hanya di tab Ringkasan); `recent_visits` `null` tanpa hak baca klinis. */
export type PatientSummaryData = {
    upcoming_appointments: UpcomingAppointment[];
    recent_visits: StaffVisitHistoryItem[] | null;
};

const ROW_LINK = cn(
    '-mx-2 block rounded-lg px-2 py-3 hover:bg-accent',
    FOCUS_RING,
);

function Row({ href, children }: { href: string | null; children: ReactNode }) {
    return href === null ? (
        <div className="py-3">{children}</div>
    ) : (
        <Link href={href} className={ROW_LINK}>
            {children}
        </Link>
    );
}

function UpcomingCard({
    appointments,
}: {
    appointments: UpcomingAppointment[];
}) {
    const headingId = useId();

    return (
        <Card
            data-test="patient-upcoming"
            className="gap-3"
            role="region"
            aria-labelledby={headingId}
        >
            <h2 id={headingId} className="text-base font-semibold">
                Pendaftaran mendatang
            </h2>

            {appointments.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    Belum ada pendaftaran mendatang.
                </p>
            ) : (
                <ul className="flex flex-col gap-2">
                    {appointments.map((appointment) => {
                        const tone = appointmentStatusTone(appointment.status);

                        return (
                            <li
                                key={appointment.id}
                                data-test={`patient-upcoming-${appointment.id}`}
                                className={cn(
                                    'rounded-lg border-l-4 bg-muted px-3',
                                    APPOINTMENT_TONE_BORDER[tone] ??
                                        'border-l-input',
                                )}
                            >
                                <Row
                                    href={
                                        appointment.can_view
                                            ? showAppointment(appointment.id)
                                                  .url
                                            : null
                                    }
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-x-3 gap-y-1">
                                        <div className="min-w-0 space-y-0.5">
                                            <p className="text-sm font-semibold break-words tabular-nums">
                                                {formatLongDate(
                                                    appointment.starts_at,
                                                    appointment.branch_timezone,
                                                )}{' '}
                                                ·{' '}
                                                <span className="whitespace-nowrap">
                                                    {formatTime(
                                                        appointment.starts_at,
                                                        appointment.branch_timezone,
                                                    )}
                                                    –
                                                    {formatTimeWithZone(
                                                        appointment.ends_at,
                                                        appointment.branch_timezone,
                                                    )}
                                                </span>
                                            </p>
                                            <p className="text-sm break-words text-muted-foreground">
                                                {appointment.doctor_name} ·{' '}
                                                {appointment.branch_name}
                                            </p>
                                        </div>
                                        <Badge tone={tone}>
                                            {appointment.status_label}
                                        </Badge>
                                    </div>
                                </Row>
                            </li>
                        );
                    })}
                </ul>
            )}
        </Card>
    );
}

function RecentVisitsCard({
    patientId,
    patientName,
    visits,
}: {
    patientId: number;
    patientName: string;
    visits: StaffVisitHistoryItem[];
}) {
    const headingId = useId();

    return (
        <Card
            data-test="patient-recent-visits"
            className="gap-3"
            role="region"
            aria-labelledby={headingId}
        >
            <h2 id={headingId} className="text-base font-semibold">
                Kunjungan terakhir
            </h2>

            {visits.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    {sentenceEndingWithName(
                        'Belum ada kunjungan untuk',
                        patientName,
                    )}
                </p>
            ) : (
                <>
                    <ul className="flex flex-col gap-2">
                        {visits.map((visit) => (
                            <li
                                key={visit.id}
                                data-test={`patient-recent-visit-${visit.id}`}
                                className="rounded-lg border-l-4 border-l-input bg-muted px-3"
                            >
                                <Row href={showVisit(visit.id).url}>
                                    <p className="text-sm font-semibold tabular-nums">
                                        {formatShortDateInZone(
                                            visit.started_at,
                                            visit.branch_timezone,
                                        )}
                                    </p>
                                    <p className="text-sm break-words text-muted-foreground">
                                        {visit.doctor_name} ·{' '}
                                        {visit.branch_name}
                                    </p>
                                </Row>
                            </li>
                        ))}
                    </ul>
                    <TextLink
                        href={showPatient(patientId, {
                            query: { tab: 'visits' },
                        })}
                        className="inline-flex min-h-11 items-center self-start text-sm font-medium lg:min-h-10"
                    >
                        Lihat semua kunjungan
                    </TextLink>
                </>
            )}
        </Card>
    );
}

/**
 * Isi tab Ringkasan `staff/patients/show` di kolom kanan (D-341, D-342): kartu "Pendaftaran mendatang" lalu "Kunjungan
 * terakhir" (3 terbaru, garis kiri `border-l-input`, "Lihat semua kunjungan" → `?tab=visits`). Tanpa hak baca klinis
 * (`recent_visits` null) kartu kunjungan tidak dirender. Status = teks + warna badge (design/04-components/02-cards-alerts-badges.md §8.1).
 */
export function PatientSummary({
    patientId,
    patientName,
    summary,
}: {
    patientId: number;
    patientName: string;
    summary: PatientSummaryData;
}) {
    return (
        <div className="space-y-4">
            <UpcomingCard appointments={summary.upcoming_appointments} />
            {summary.recent_visits !== null && (
                <RecentVisitsCard
                    patientId={patientId}
                    patientName={patientName}
                    visits={summary.recent_visits}
                />
            )}
        </div>
    );
}
