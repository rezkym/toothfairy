import type { ReactNode } from 'react';
import { DAY_NAMES } from '@/components/schedules/schedule-options';
import type {
    PracticeSchedule,
    ScheduleDoctor,
} from '@/components/schedules/schedule-options';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatTimeRange } from '@/lib/format-date';

const COLUMN_COUNT = 7;

/**
 * Tabel jadwal rutin (design/06 §4, SCHED-03; teks D-91): hari, jam, durasi sesi, cabang, dokter (hanya bila lebih dari satu
 * dokter), kuota default (rata kanan), badge status, dan "Ubah" per baris. Urutan dari server (hari, jam mulai, id).
 * Ponsel: daftar dua baris (design/03 §6). Tanpa baris tabel tetap tampil dan `emptyState` berada di satu baris yang
 * menjangkau semua kolom (D-273).
 */
export function ScheduleTable({
    schedules,
    doctors,
    emptyState,
    onEdit,
}: {
    schedules: PracticeSchedule[];
    doctors: ScheduleDoctor[];
    emptyState: ReactNode;
    onEdit: (id: number) => void;
}) {
    const showDoctor = doctors.length > 1;
    const doctorOf = (id: number) => doctors.find((doctor) => doctor.id === id);

    return (
        <Table data-test="schedule-table">
            <TableHeader>
                <TableRow variant="head">
                    <TableHead>Hari</TableHead>
                    <TableHead>Jam</TableHead>
                    <TableHead>Durasi sesi</TableHead>
                    <TableHead>Cabang</TableHead>
                    {showDoctor && <TableHead>Dokter</TableHead>}
                    <TableHead className="text-right">Kuota default</TableHead>
                    <TableHead>Status</TableHead>
                    <TableHead>
                        <span className="sr-only">Aksi</span>
                    </TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {schedules.length === 0 && (
                    <TableEmpty
                        columnCount={COLUMN_COUNT + (showDoctor ? 1 : 0)}
                    >
                        {emptyState}
                    </TableEmpty>
                )}
                {schedules.map((schedule) => {
                    const doctor = doctorOf(schedule.doctor_id);
                    const branch = doctor?.branches.find(
                        (item) => item.id === schedule.branch_id,
                    );
                    const day = DAY_NAMES[schedule.day_of_week];
                    const time = formatTimeRange(
                        schedule.start_time,
                        schedule.end_time,
                        branch?.timezone ?? '',
                    );

                    return (
                        <TableRow
                            key={schedule.id}
                            data-test={`schedule-${schedule.id}`}
                        >
                            <TableCell className="col-start-1 row-start-1 min-w-0 text-base font-semibold md:text-sm md:font-medium">
                                {day}
                            </TableCell>
                            <TableCell className="col-start-1 row-start-2 text-sm tabular-nums">
                                {time}
                            </TableCell>
                            <TableCell className="col-span-2 col-start-1 text-sm text-muted-foreground tabular-nums">
                                <span className="md:hidden">Durasi sesi: </span>
                                {`${schedule.session_duration_minutes} menit`}
                            </TableCell>
                            <TableCell className="col-span-2 col-start-1 min-w-0 text-sm break-words text-muted-foreground">
                                {branch?.name ?? '—'}
                            </TableCell>
                            {showDoctor && (
                                <TableCell className="col-span-2 col-start-1 min-w-0 text-sm break-words text-muted-foreground">
                                    {doctor?.display_name ?? '—'}
                                </TableCell>
                            )}
                            <TableCell
                                data-test={`schedule-${schedule.id}-capacity`}
                                className="col-span-2 col-start-1 text-sm tabular-nums md:text-right md:font-medium"
                            >
                                <span className="text-muted-foreground md:hidden">
                                    Kuota default:{' '}
                                </span>
                                {schedule.default_capacity}
                            </TableCell>
                            <TableCell className="col-start-2 row-start-1 text-right md:text-left">
                                <Badge
                                    tone={
                                        schedule.is_active
                                            ? 'success'
                                            : 'neutral'
                                    }
                                >
                                    {schedule.is_active ? 'Aktif' : 'Nonaktif'}
                                </Badge>
                            </TableCell>
                            <TableCell className="col-start-2 row-start-2 self-center text-right">
                                <Button
                                    type="button"
                                    variant="outline"
                                    aria-label={`Ubah jadwal ${day} ${time}`}
                                    data-test={`edit-schedule-${schedule.id}`}
                                    className="h-11 md:h-8"
                                    onClick={() => onEdit(schedule.id)}
                                >
                                    Ubah
                                </Button>
                            </TableCell>
                        </TableRow>
                    );
                })}
            </TableBody>
        </Table>
    );
}
