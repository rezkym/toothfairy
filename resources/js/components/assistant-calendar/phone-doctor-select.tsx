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
import { keepFocusMovedByUser } from '@/lib/select-focus';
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
 * Pemilih dokter di ponsel (<768px) tanpa pilihan "Semua dokter" (domains/08-assistant-calendar/ui.md §6.2, D-319 (7); tafsiran disetujui
 * orchestrator): satu dokter per layar. `DataTableFilterSelect` selalu memuat pilihan "Semua", jadi dipakai `ui/select`
 * dengan kelas pemicu/item yang sama; pemicu hanya menampilkan nama dokter (lebar sempit), nama aksesibel "Dokter".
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
                className={cn(
                    SELECT_TRIGGER,
                    'w-full min-w-0 *:data-[slot=select-value]:block! *:data-[slot=select-value]:truncate',
                )}
            >
                {/* Ponsel: hanya nama dokter agar terbaca di 390px; nama aksesibel tetap `label` (aria-label). */}
                <SelectValue>{current?.display_name}</SelectValue>
            </SelectTrigger>
            {/* D-785: memilih dokter lalu langsung membuka kalender tanggal-judul tidak menutup kalender itu. */}
            <SelectContent onCloseAutoFocus={keepFocusMovedByUser}>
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
