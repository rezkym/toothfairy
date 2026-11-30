import { useScheduleActions } from '@/components/schedules/schedule-context';
import {
    DAY_NAMES,
    formatExceptionDate,
    scheduleBranch,
    scheduleTimeText,
} from '@/components/schedules/schedule-options';
import type {
    PracticeSchedule,
    ScheduleException,
} from '@/components/schedules/schedule-options';
import { Button } from '@/components/ui/button';

const NO_VALUE = '—';

export function ScheduleTimeCell({ schedule }: { schedule: PracticeSchedule }) {
    const { doctors } = useScheduleActions();

    return scheduleTimeText(schedule, doctors);
}

/** Cabang jadwal atau pengecualian ("—" bila di luar pilihan). */
export function ScheduleBranchCell({
    item,
}: {
    item: PracticeSchedule | ScheduleException;
}) {
    const { doctors } = useScheduleActions();

    return scheduleBranch(item, doctors)?.name ?? NO_VALUE;
}

export function ScheduleDoctorCell({
    item,
}: {
    item: PracticeSchedule | ScheduleException;
}) {
    const { doctors } = useScheduleActions();

    return (
        doctors.find((doctor) => doctor.id === item.doctor_id)?.display_name ??
        NO_VALUE
    );
}

export function ScheduleEditCell({ schedule }: { schedule: PracticeSchedule }) {
    const { doctors, onEdit } = useScheduleActions();

    return (
        <Button
            type="button"
            variant="outline"
            aria-label={`Ubah jadwal ${DAY_NAMES[schedule.day_of_week]} ${scheduleTimeText(schedule, doctors)}`}
            data-test={`edit-schedule-${schedule.id}`}
            className="h-11 md:h-8"
            onClick={() => onEdit(schedule.id)}
        >
            Ubah
        </Button>
    );
}

export function ExceptionEditCell({
    exception,
}: {
    exception: ScheduleException;
}) {
    const { onEdit } = useScheduleActions();

    return (
        <Button
            type="button"
            variant="outline"
            aria-label={`Ubah pengecualian ${formatExceptionDate(exception.date)}`}
            data-test={`edit-exception-${exception.id}`}
            className="h-11 md:h-10"
            onClick={() => onEdit(exception.id)}
        >
            Ubah
        </Button>
    );
}
