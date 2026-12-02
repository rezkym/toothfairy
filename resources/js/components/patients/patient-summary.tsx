import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { appointmentStatusTone } from '@/components/sessions/session-options';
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

const ROW_LINK =
    '-mx-2 block rounded-lg px-2 py-3 outline-hidden hover:bg-accent focus-visible:outline-solid focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring';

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
    return (
        <Card data-test="patient-upcoming" className="gap-3">
            <h2 className="text-base font-semibold">Pendaftaran mendatang</h2>

            {appointments.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    Belum ada pendaftaran mendatang.
                </p>
            ) : (
                <ul className="flex flex-col divide-y">
                    {appointments.map((appointment) => (
                        <li
                            key={appointment.id}
                            data-test={`patient-upcoming-${appointment.id}`}
                        >
                            <Row
                                href={
                                    appointment.can_view
                                        ? showAppointment(appointment.id).url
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
                                    <Badge
                                        tone={appointmentStatusTone(
                                            appointment.status,
                                        )}
                                    >
                                        {appointment.status_label}
                                    </Badge>
                                </div>
                            </Row>
                        </li>
                    ))}
                </ul>
            )}
        </Card>
    );
}

function RecentVisitsCard({
    patientId,
    visits,
}: {
    patientId: number;
    visits: StaffVisitHistoryItem[];
}) {
    return (
        <Card data-test="patient-recent-visits" className="gap-3">
            <h2 className="text-base font-semibold">Kunjungan terakhir</h2>

            {visits.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    Belum ada kunjungan.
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
                        className="inline-flex min-h-11 items-center self-start text-sm font-medium lg:min-h-8"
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
 * (`recent_visits` null) kartu kunjungan tidak dirender. Status = teks + warna badge (design/04 §5.1).
 */
export function PatientSummary({
    patientId,
    summary,
}: {
    patientId: number;
    summary: PatientSummaryData;
}) {
    return (
        <div className="space-y-4">
            <UpcomingCard appointments={summary.upcoming_appointments} />
            {summary.recent_visits !== null && (
                <RecentVisitsCard
                    patientId={patientId}
                    visits={summary.recent_visits}
                />
            )}
        </div>
    );
}
