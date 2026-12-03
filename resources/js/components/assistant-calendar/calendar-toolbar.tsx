import { Link, router } from '@inertiajs/react';
import { CalendarDays, ChevronLeft, ChevronRight } from 'lucide-react';
import { DataTableFilterSelect } from '@/components/data-table/data-table-filter-select';
import { CalendarDateTitle } from '@/components/assistant-calendar/calendar-date-title';
import {
    CALENDAR_TEXT,
    nextLabel,
    pendingButtonLabel,
    pendingButtonText,
    previousLabel,
} from '@/components/assistant-calendar/calendar-text';
import {
    calendarUrl,
    shiftDate,
} from '@/components/assistant-calendar/calendar-url';
import { PhoneDoctorSelect } from '@/components/assistant-calendar/phone-doctor-select';
import { FreshnessIndicator } from '@/components/live/freshness-indicator';
import { Button } from '@/components/ui/button';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { useIsPhone } from '@/hooks/use-is-phone';
import {
    formatCalendarRange,
    formatLongCalendarDate,
    formatShortDate,
    formatWeekdayShort,
} from '@/lib/format-date';
import { cn } from '@/lib/utils';
import { index as approvals } from '@/routes/staff/approvals';
import type {
    AssistantCalendar,
    CalendarDoctor,
    CalendarFilters,
    CalendarView,
} from '@/types/assistant-calendar';

/** Segmen Hari/Minggu: item aktif `bg-tab-active` seperti filter periode laporan (design/04 §14.2, §1). */
const SEGMENT =
    'h-11 flex-1 rounded-full px-3 text-sm first:rounded-full last:rounded-full hover:bg-card hover:text-foreground data-[state=on]:bg-tab-active data-[state=on]:text-primary-foreground data-[state=on]:hover:bg-tab-active data-[state=on]:hover:text-primary-foreground md:h-10';

type CalendarToolbarProps = {
    calendar: AssistantCalendar;
    filters: CalendarFilters;
    doctors: CalendarDoctor[];
    lastUpdatedAt: string | null;
    isStale: boolean;
    onRetry: () => void;
    /** `pendingApprovalsReminderCount` (D-123): tombol "N menunggu", disembunyikan bila 0 (D-315). */
    pendingCount: number;
};

/** Judul tanggal ponsel (V5b N3, OQ-74): "Rab, 2 Des 2026" (Hari) atau rentang ringkas (Week); lengkap di aria-label. */
function shortDateTitle(
    calendar: AssistantCalendar,
    filters: CalendarFilters,
): string {
    if (filters.view === 'week') {
        return dateTitle(calendar, filters);
    }

    return `${formatWeekdayShort(filters.date)}, ${formatShortDate(filters.date)}`;
}

/** Judul tanggal: lengkap (Hari) atau rentang kolom (Week), design/04 §14.2. */
function dateTitle(
    calendar: AssistantCalendar,
    filters: CalendarFilters,
): string {
    const first = calendar.columns[0]?.date;
    const last = calendar.columns[calendar.columns.length - 1]?.date;

    if (filters.view === 'week' && first !== undefined && last !== undefined) {
        return formatCalendarRange(first, last);
    }

    return formatLongCalendarDate(filters.date);
}

/**
 * Toolbar kalender asisten (design/04 §14.2 v2, D-315, D-319): satu baris di ≥1280px (dua baris di bawahnya; ponsel urutan
 * sendiri §14.9), tanggal sebagai judul yang membuka pemilih tanggal, tombol "N menunggu", dan baris kesegaran kecil di
 * bawah toolbar (varian `inline`). Tiap perubahan = kunjungan Inertia ke `staff.dashboard` (`date`, `view`, `doctor_id`;
 * nilai bawaan tidak ditulis ke URL, D-286 (1), D-301) tanpa memindah scroll dan mengganti entri riwayat.
 */
export function CalendarToolbar({
    calendar,
    filters,
    doctors,
    lastUpdatedAt,
    isStale,
    onRetry,
    pendingCount,
}: CalendarToolbarProps) {
    const phone = useIsPhone();
    const firstDoctorId = doctors[0]?.id ?? null;
    const isWeek = filters.view === 'week';

    function visit(changes: Partial<CalendarFilters>): void {
        router.get(
            calendarUrl(filters, changes, {
                today: calendar.today,
                firstDoctorId,
            }),
            {},
            { preserveScroll: true, preserveState: true, replace: true },
        );
    }

    const fullTitle = dateTitle(calendar, filters);

    const count = (
        <p
            aria-live="polite"
            aria-atomic="true"
            data-test="calendar-count"
            className="flex items-baseline gap-1.5 whitespace-nowrap"
        >
            <span
                className={cn(
                    'tabular-nums',
                    phone ? 'text-sm font-semibold' : 'text-2xl font-bold',
                )}
            >
                {calendar.appointment_count}
            </span>{' '}
            <span className="text-sm text-muted-foreground">
                {CALENDAR_TEXT.appointmentsUnit}
            </span>
        </p>
    );

    const today = (
        <Button
            data-toolbar-item="today"
            type="button"
            variant="outline"
            className={cn('h-11 shrink-0 md:h-10', phone && 'px-2')}
            disabled={filters.date === calendar.today}
            onClick={() => visit({ date: calendar.today })}
        >
            {CALENDAR_TEXT.todayButton}
        </Button>
    );

    const arrows = (
        <div
            data-toolbar-item="arrows"
            className="flex shrink-0 items-center gap-1"
        >
            <Button
                type="button"
                variant="outline"
                size="icon"
                className="size-11 md:size-10"
                aria-label={previousLabel(filters.view)}
                onClick={() =>
                    visit({ date: shiftDate(filters.date, filters.view, -1) })
                }
            >
                <ChevronLeft aria-hidden="true" className="size-4" />
            </Button>
            <Button
                type="button"
                variant="outline"
                size="icon"
                className="size-11 md:size-10"
                aria-label={nextLabel(filters.view)}
                onClick={() =>
                    visit({ date: shiftDate(filters.date, filters.view, 1) })
                }
            >
                <ChevronRight aria-hidden="true" className="size-4" />
            </Button>
        </div>
    );

    const date = (
        <div
            data-toolbar-item="date"
            className="min-w-0 flex-1 xl:flex-initial xl:shrink-0"
        >
            <CalendarDateTitle
                title={phone ? shortDateTitle(calendar, filters) : fullTitle}
                fullTitle={fullTitle}
                compact={phone}
                value={filters.date}
                today={calendar.today}
                onChange={(next) => visit({ date: next })}
            />
        </div>
    );

    const pending = pendingCount > 0 && (
        <Button
            asChild
            variant="outline"
            size="sm"
            data-toolbar-item="pending"
            className="h-11 shrink-0 md:h-8"
        >
            <Link
                href={approvals.url()}
                data-test="calendar-pending-button"
                aria-label={pendingButtonLabel(pendingCount)}
            >
                <span
                    aria-hidden="true"
                    className="size-2 shrink-0 rounded-full bg-warning-solid"
                />
                <span className="tabular-nums">
                    {pendingButtonText(pendingCount)}
                </span>
            </Link>
        </Button>
    );

    const controls = (
        <div
            className={cn(
                'flex items-center',
                // Ponsel: baris 2 tanpa bungkus, dokter mengisi sisa lebar (D-319 (7), V5 B5).
                phone ? 'flex-nowrap gap-2' : 'flex-wrap gap-3',
                // ≥1280: kontrol kanan boleh menyusut (pemilih dokter lebih dulu) agar judul tanggal utuh (V5b N4).
                'min-w-0 xl:ml-auto xl:flex-nowrap',
            )}
        >
            <ToggleGroup
                type="single"
                data-toolbar-item="view"
                data-test="calendar-view"
                aria-label={CALENDAR_TEXT.viewGroupLabel}
                value={filters.view}
                onValueChange={(view) => {
                    if (view !== '') {
                        visit({ view: view as CalendarView });
                    }
                }}
                className="shrink-0 gap-1 rounded-full bg-muted"
            >
                <ToggleGroupItem
                    value="day"
                    className={cn(SEGMENT, phone && 'px-2')}
                >
                    {CALENDAR_TEXT.viewDay}
                </ToggleGroupItem>
                <ToggleGroupItem
                    value="week"
                    className={cn(SEGMENT, phone && 'px-2')}
                >
                    {CALENDAR_TEXT.viewWeek}
                </ToggleGroupItem>
            </ToggleGroup>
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
                        onChange={(doctorId) => visit({ doctor_id: doctorId })}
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
                            visit({
                                doctor_id:
                                    value === null
                                        ? isWeek
                                            ? firstDoctorId
                                            : null
                                        : Number(value),
                            })
                        }
                    />
                )}
            </div>
            {!phone && pending}
        </div>
    );

    const freshness = (
        <FreshnessIndicator
            variant="inline"
            lastUpdatedAt={lastUpdatedAt}
            isStale={isStale}
            timeZone={calendar.timezone}
            onRetry={onRetry}
        />
    );

    return (
        <div className="space-y-2">
            <div
                data-test="calendar-toolbar"
                className="flex flex-col gap-3 xl:flex-row xl:items-center"
            >
                {phone ? (
                    // D-329: `gap-1` + "Hari ini" `px-2` agar judul pendek terpanjang ("Kam, 20 Agu 2026") muat utuh di 390.
                    <div className="flex min-w-0 items-center gap-1">
                        {date}
                        {arrows}
                        {today}
                    </div>
                ) : (
                    <div className="flex min-w-0 flex-wrap items-center gap-3 xl:min-w-max xl:shrink-0 xl:flex-nowrap">
                        <div
                            data-toolbar-item="count"
                            className="flex shrink-0 items-center gap-3"
                        >
                            <span
                                data-test="calendar-count-icon"
                                className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-primary-soft text-primary"
                            >
                                <CalendarDays
                                    aria-hidden="true"
                                    className="size-5"
                                />
                            </span>
                            {count}
                        </div>
                        {today}
                        {arrows}
                        {date}
                    </div>
                )}
                {controls}
            </div>
            <div
                data-test="calendar-freshness"
                className={cn(
                    'flex min-h-5 items-center',
                    phone
                        ? 'flex-wrap justify-between gap-x-3 gap-y-1'
                        : 'justify-end gap-3',
                )}
            >
                {/* Ponsel (V5b N3, OQ-74): hitungan dan "N menunggu" di baris kecil agar toolbar 2 baris tetap lega. */}
                {phone && count}
                {phone && pending}
                {freshness}
            </div>
        </div>
    );
}
