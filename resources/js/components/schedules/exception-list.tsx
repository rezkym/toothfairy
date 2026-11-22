import { CalendarX2 } from 'lucide-react';
import { ExpandableText } from '@/components/expandable-text';
import { formatExceptionDate } from '@/components/schedules/schedule-options';
import type {
    ScheduleDoctor,
    ScheduleException,
} from '@/components/schedules/schedule-options';
import { Button } from '@/components/ui/button';

/**
 * Daftar baris pengecualian jadwal (design/06 §4, design/04 §7.2; teks D-91): tanggal lengkap, lalu alasan · cabang · dokter
 * (dokter hanya bila lebih dari satu dokter; alasan panjang "Tampilkan selengkapnya"), dan "Ubah" per baris.
 * Urutan dari server (tanggal naik, id).
 */
export function ExceptionList({
    exceptions,
    doctors,
    onEdit,
}: {
    exceptions: ScheduleException[];
    doctors: ScheduleDoctor[];
    onEdit: (id: number) => void;
}) {
    const showDoctor = doctors.length > 1;

    return (
        <ul data-test="exception-list">
            {exceptions.map((exception) => {
                const date = formatExceptionDate(exception.date);
                const doctor = doctors.find(
                    (item) => item.id === exception.doctor_id,
                );
                const details = [
                    exception.reason ?? 'Tanpa alasan',
                    doctor?.branches.find(
                        (branch) => branch.id === exception.branch_id,
                    )?.name ?? '—',
                    ...(showDoctor ? [doctor?.display_name ?? '—'] : []),
                ].join(' · ');

                return (
                    <li
                        key={exception.id}
                        data-test={`exception-${exception.id}`}
                        className="flex min-h-16 items-center gap-3 border-b border-rule py-3"
                    >
                        <div className="flex size-10 shrink-0 items-center justify-center rounded-md bg-muted text-muted-foreground">
                            <CalendarX2 aria-hidden className="size-5" />
                        </div>
                        <div className="min-w-0 flex-1">
                            <p className="text-base font-semibold break-words">
                                {date}
                            </p>
                            <div className="text-sm text-muted-foreground">
                                <ExpandableText>{details}</ExpandableText>
                            </div>
                        </div>
                        <Button
                            type="button"
                            variant="outline"
                            aria-label={`Ubah pengecualian ${date}`}
                            data-test={`edit-exception-${exception.id}`}
                            className="h-11 md:h-10"
                            onClick={() => onEdit(exception.id)}
                        >
                            Ubah
                        </Button>
                    </li>
                );
            })}
        </ul>
    );
}
