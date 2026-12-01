import { filterTriggerLabel } from '@/components/data-table/data-table-text';
import {
    SELECT_ITEM,
    SELECT_TRIGGER,
} from '@/components/schedules/practice-fields';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { cn } from '@/lib/utils';
import type { CalendarDoctor } from '@/types/assistant-calendar';

type PhoneDoctorSelectProps = {
    label: string;
    doctors: CalendarDoctor[];
    /** Dokter yang tampil (terpilih, atau dokter pertama). */
    value: number;
    onChange: (doctorId: number) => void;
};

/**
 * Pemilih dokter di ponsel (<768px) tanpa pilihan "Semua dokter" (design/04 §14.9, D-319 (7); tafsiran disetujui
 * orchestrator): satu dokter per layar. `DataTableFilterSelect` selalu memuat pilihan "Semua", jadi dipakai `ui/select`
 * dengan kelas pemicu/item yang sama dan label di dalam pemicu ("Dokter: drg. Rina").
 */
export function PhoneDoctorSelect({
    label,
    doctors,
    value,
    onChange,
}: PhoneDoctorSelectProps) {
    const current = doctors.find((doctor) => doctor.id === value);

    return (
        <Select
            value={String(value)}
            onValueChange={(next) => onChange(Number(next))}
        >
            <SelectTrigger
                id="calendar-doctor"
                data-test="calendar-filter-doctor"
                aria-label={label}
                className={cn(SELECT_TRIGGER, 'w-full min-w-0')}
            >
                <SelectValue>
                    {filterTriggerLabel(label, current?.display_name ?? '')}
                </SelectValue>
            </SelectTrigger>
            <SelectContent>
                {doctors.map((doctor) => (
                    <SelectItem
                        key={doctor.id}
                        value={String(doctor.id)}
                        className={SELECT_ITEM}
                    >
                        {doctor.display_name}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}
