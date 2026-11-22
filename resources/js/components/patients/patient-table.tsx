import { Link } from '@inertiajs/react';
import { accountText } from '@/components/patients/patient-options';
import type { StaffPatientListItem } from '@/components/patients/patient-options';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatLongDate } from '@/lib/format-date';
import { formatPhone } from '@/lib/format-phone';
import { show } from '@/routes/staff/patients';

function lastVisitText(patient: StaffPatientListItem): string {
    return patient.last_visit
        ? formatLongDate(
              patient.last_visit.started_at,
              patient.last_visit.timezone,
          )
        : '—';
}

/**
 * Tabel pasien petugas (design/04 §7.1, design/06 §4, D-255): Pasien (nama + No. RM), Nomor HP, Akun (nama + hubungan,
 * baris 2 HP akun), Kunjungan terakhir (hanya bila `showLastVisit`, jawaban orchestrator Q2), aksi di kolom kanan. Ponsel:
 * daftar baris (design/03 §6), tidak ada field yang hilang. Baris `can_view_detail=false` tanpa tautan/tombol (D-132).
 */
export function PatientTable({
    patients,
    showLastVisit,
}: {
    patients: StaffPatientListItem[];
    showLastVisit: boolean;
}) {
    return (
        <Table data-test="patient-table">
            <TableHeader>
                <TableRow variant="head">
                    <TableHead>Pasien</TableHead>
                    <TableHead>Nomor HP</TableHead>
                    <TableHead>Akun</TableHead>
                    {showLastVisit && <TableHead>Kunjungan terakhir</TableHead>}
                    <TableHead>
                        <span className="sr-only">Aksi</span>
                    </TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {patients.map((patient) => (
                    <TableRow
                        key={patient.id}
                        data-test={`patient-${patient.id}`}
                    >
                        <TableCell className="col-start-1 row-start-1 min-w-0 md:w-1/3">
                            {patient.can_view_detail ? (
                                <Button
                                    asChild
                                    variant="link"
                                    className="h-auto justify-start p-0 text-left text-base font-semibold break-words whitespace-normal md:h-auto md:text-sm md:font-medium"
                                >
                                    <Link
                                        href={show(patient.id)}
                                        data-test={`patient-name-link-${patient.id}`}
                                    >
                                        {patient.name}
                                    </Link>
                                </Button>
                            ) : (
                                <span className="text-base font-semibold break-words md:text-sm md:font-medium">
                                    {patient.name}
                                </span>
                            )}
                            <p className="text-sm whitespace-nowrap text-muted-foreground tabular-nums">
                                {patient.medical_record_number}
                            </p>
                        </TableCell>
                        <TableCell className="col-start-1 row-start-2 text-sm text-muted-foreground tabular-nums">
                            <span className="md:hidden">HP </span>
                            {patient.phone === null
                                ? '—'
                                : formatPhone(patient.phone)}
                        </TableCell>
                        <TableCell className="col-span-2 col-start-1 min-w-0 text-sm">
                            <p className="break-words">
                                {accountText(patient)}
                            </p>
                            {patient.account_phone !== null && (
                                <p className="text-muted-foreground tabular-nums">
                                    {formatPhone(patient.account_phone)}
                                </p>
                            )}
                        </TableCell>
                        {showLastVisit && (
                            <TableCell className="col-span-2 col-start-1 text-sm text-muted-foreground">
                                <span className="md:hidden">
                                    Kunjungan terakhir{' '}
                                </span>
                                {lastVisitText(patient)}
                            </TableCell>
                        )}
                        <TableCell className="col-start-2 row-span-2 row-start-1 self-center text-right">
                            {patient.can_view_detail ? (
                                <Button
                                    asChild
                                    variant="outline"
                                    size="sm"
                                    className="h-11 md:h-8"
                                >
                                    <Link
                                        href={show(patient.id)}
                                        aria-label={`Lihat ${patient.name}`}
                                        data-test={`view-patient-${patient.id}`}
                                    >
                                        Lihat
                                    </Link>
                                </Button>
                            ) : (
                                <span
                                    data-test={`patient-no-detail-${patient.id}`}
                                    className="text-sm text-muted-foreground"
                                >
                                    Detail tidak tersedia
                                </span>
                            )}
                        </TableCell>
                    </TableRow>
                ))}
            </TableBody>
        </Table>
    );
}
