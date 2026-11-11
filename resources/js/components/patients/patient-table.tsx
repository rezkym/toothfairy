import { Link } from '@inertiajs/react';
import { accountText } from '@/components/patients/patient-options';
import type { StaffPatientListItem } from '@/components/patients/patient-options';
import { Button } from '@/components/ui/button';
import { formatPhone } from '@/lib/format-phone';
import { show } from '@/routes/staff/patients';

const CELL = 'md:table-cell md:h-12 md:px-2 md:py-3 md:align-middle lg:px-3';
const HEAD = 'h-10 px-2 text-left font-medium text-muted-foreground lg:px-3';
const ROW =
    'grid min-h-16 grid-cols-[minmax(0,1fr)_auto] items-start gap-x-3 gap-y-1 border-b border-rule py-3 hover:bg-accent md:table-row md:py-0';
const FOCUS_RING =
    'rounded-sm outline-hidden focus-visible:outline-solid focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring';

/**
 * Tabel hasil cari pasien (design/04 §7.1, design/06 §4, D-133 butir 6/7): Pasien (nama + No. RM), Nomor HP, Akun
 * (nama + hubungan, baris 2 HP akun), aksi di kolom kanan. Ponsel: daftar baris (design/03 §6), tidak ada field yang
 * hilang. Baris `can_view_detail=false` tanpa tautan/tombol (D-132). Kolom "kunjungan terakhir" menunggu T6.9.
 */
export function PatientTable({
    patients,
}: {
    patients: StaffPatientListItem[];
}) {
    return (
        <table
            data-test="patient-table"
            className="block w-full text-sm md:table"
        >
            <thead className="sr-only md:not-sr-only md:table-header-group">
                <tr className="md:table-row">
                    <th className={HEAD}>Pasien</th>
                    <th className={HEAD}>Nomor HP</th>
                    <th className={HEAD}>Akun</th>
                    <th className={HEAD}>
                        <span className="sr-only">Aksi</span>
                    </th>
                </tr>
            </thead>
            <tbody className="block md:table-row-group">
                {patients.map((patient) => (
                    <tr
                        key={patient.id}
                        data-test={`patient-${patient.id}`}
                        className={ROW}
                    >
                        <td
                            className={`col-start-1 row-start-1 min-w-0 md:w-1/3 ${CELL}`}
                        >
                            {patient.can_view_detail ? (
                                <Link
                                    href={show(patient.id)}
                                    data-test={`patient-name-link-${patient.id}`}
                                    className={`text-base font-semibold break-words md:text-sm md:font-medium ${FOCUS_RING}`}
                                >
                                    {patient.name}
                                </Link>
                            ) : (
                                <span className="text-base font-semibold break-words md:text-sm md:font-medium">
                                    {patient.name}
                                </span>
                            )}
                            <p className="text-sm whitespace-nowrap text-muted-foreground tabular-nums">
                                {patient.medical_record_number}
                            </p>
                        </td>
                        <td
                            className={`col-start-1 row-start-2 text-sm text-muted-foreground tabular-nums ${CELL}`}
                        >
                            <span className="md:hidden">HP </span>
                            {patient.phone === null
                                ? '—'
                                : formatPhone(patient.phone)}
                        </td>
                        <td
                            className={`col-span-2 col-start-1 min-w-0 text-sm ${CELL}`}
                        >
                            <p className="break-words">
                                {accountText(patient)}
                            </p>
                            {patient.account_phone !== null && (
                                <p className="text-muted-foreground tabular-nums">
                                    {formatPhone(patient.account_phone)}
                                </p>
                            )}
                        </td>
                        <td
                            className={`col-start-2 row-span-2 row-start-1 self-center text-right ${CELL}`}
                        >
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
                        </td>
                    </tr>
                ))}
            </tbody>
        </table>
    );
}
