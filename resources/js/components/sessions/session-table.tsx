import {
    filledText,
    formatSessionDate,
    formatSessionTime,
    isAffected,
    SESSION_STATE_TONE,
} from '@/components/sessions/session-options';
import type {
    Session,
    SessionDoctor,
} from '@/components/sessions/session-options';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

/**
 * Tabel sesi (design/06 §4, SCHED-06/08; teks D-102): tanggal, jam, dokter, cabang, terisi (rata kanan), badge status
 * (+ "Terdampak" bila daftar terdampak tidak kosong, SCHED-12), dan "Ubah" per baris. Ponsel: daftar dua baris (design/03 §6).
 */
export function SessionTable({
    sessions,
    doctors,
    onEdit,
}: {
    sessions: Session[];
    doctors: SessionDoctor[];
    onEdit: (id: number) => void;
}) {
    const doctorOf = (id: number) => doctors.find((doctor) => doctor.id === id);

    return (
        <Table data-test="session-table">
            <TableHeader>
                <TableRow variant="head">
                    <TableHead>Tanggal</TableHead>
                    <TableHead>Jam</TableHead>
                    <TableHead>Dokter</TableHead>
                    <TableHead>Cabang</TableHead>
                    <TableHead className="text-right">Terisi</TableHead>
                    <TableHead>Status</TableHead>
                    <TableHead>
                        <span className="sr-only">Aksi</span>
                    </TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {sessions.map((session) => {
                    const date = formatSessionDate(
                        session.starts_at,
                        session.branch_timezone,
                    );
                    const time = formatSessionTime(session);

                    return (
                        <TableRow
                            key={session.id}
                            data-test={`session-${session.id}`}
                        >
                            <TableCell className="col-start-1 row-start-1 min-w-0 text-base font-semibold tabular-nums md:text-sm md:font-medium md:whitespace-nowrap">
                                {date}
                            </TableCell>
                            <TableCell className="col-start-1 row-start-2 text-sm tabular-nums md:whitespace-nowrap">
                                {time}
                            </TableCell>
                            <TableCell className="col-span-2 col-start-1 min-w-0 text-sm break-words text-muted-foreground">
                                {doctorOf(session.doctor_id)?.display_name ??
                                    '—'}
                            </TableCell>
                            <TableCell className="col-span-2 col-start-1 min-w-0 text-sm break-words text-muted-foreground">
                                {doctorOf(session.doctor_id)?.branches.find(
                                    (branch) => branch.id === session.branch_id,
                                )?.name ?? '—'}
                            </TableCell>
                            <TableCell
                                data-test={`session-${session.id}-filled`}
                                className="col-span-2 col-start-1 text-sm tabular-nums md:text-right md:font-medium"
                            >
                                <span className="text-muted-foreground md:hidden">
                                    Terisi:{' '}
                                </span>
                                {filledText(session)}
                            </TableCell>
                            <TableCell className="col-start-2 row-start-1 text-right md:text-left">
                                <div className="flex flex-wrap justify-end gap-1 md:justify-start">
                                    <Badge
                                        tone={
                                            SESSION_STATE_TONE[session.state] ??
                                            'neutral'
                                        }
                                    >
                                        {session.state_label}
                                    </Badge>
                                    {isAffected(session) && (
                                        <Badge
                                            tone="warning"
                                            data-test={`session-${session.id}-affected`}
                                        >
                                            Terdampak
                                        </Badge>
                                    )}
                                </div>
                            </TableCell>
                            <TableCell className="col-start-2 row-start-2 self-center text-right">
                                <Button
                                    type="button"
                                    variant="outline"
                                    aria-label={`Ubah sesi ${date} ${time}`}
                                    data-test={`edit-session-${session.id}`}
                                    className="h-11 md:h-8"
                                    onClick={() => onEdit(session.id)}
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
