import { CALENDAR_TEXT } from '@/components/assistant-calendar/calendar-text';
import { PhoneDoctorSelect } from '@/components/assistant-calendar/phone-doctor-select';
import { DataTableFilterSelect } from '@/components/data-table/data-table-filter-select';
import { cn } from '@/lib/utils';
import type {
    CalendarDoctor,
    CalendarFilters,
} from '@/types/assistant-calendar';

/**
 * Pemilih dokter toolbar (domains/08-assistant-calendar/ui.md §2.2, §6.2): ponsel = `PhoneDoctorSelect` tanpa "Semua dokter"; lainnya = filter
 * bersama dengan "Semua dokter". Minggu wajib satu dokter: "Semua dokter" kembali ke dokter bawaan server (dokter pertama).
 */
export function ToolbarDoctorFilter({
    filters,
    doctors,
    phone,
    onChange,
}: {
    filters: CalendarFilters;
    doctors: CalendarDoctor[];
    phone: boolean;
    onChange: (doctorId: number | null) => void;
}) {
    const firstDoctorId = doctors[0]?.id ?? null;
    const isWeek = filters.view === 'week';

    return (
        <div
            data-toolbar-item="doctor"
            className={cn(
                // Sejak D-334 kit Select sendiri memasang `min-w-0 truncate` pada nilai (tanpa `flex`), jadi nilai sudah
                // berelipsis; `block!`/`truncate` di sini tetap karena dikunci test D-327 (V5c N9; D-388, OQ-110).
                'min-w-0 shrink **:data-[slot=select-value]:block! **:data-[slot=select-value]:truncate',
                phone && 'flex-1',
            )}
        >
            {phone && firstDoctorId !== null ? (
                <PhoneDoctorSelect
                    label={CALENDAR_TEXT.doctorLabel}
                    doctors={doctors}
                    value={filters.doctor_id ?? firstDoctorId}
                    onChange={onChange}
                />
            ) : (
                <DataTableFilterSelect
                    id="calendar-doctor"
                    data-test="calendar-filter-doctor"
                    label={CALENDAR_TEXT.doctorLabel}
                    allLabel={CALENDAR_TEXT.allDoctors}
                    value={
                        filters.doctor_id === null
                            ? null
                            : String(filters.doctor_id)
                    }
                    options={doctors.map((doctor) => ({
                        value: String(doctor.id),
                        label: doctor.display_name,
                    }))}
                    // Minggu wajib satu dokter: "Semua dokter" kembali ke dokter bawaan server (dokter pertama).
                    onChange={(value) =>
                        onChange(
                            value === null
                                ? isWeek
                                    ? firstDoctorId
                                    : null
                                : Number(value),
                        )
                    }
                />
            )}
        </div>
    );
}
