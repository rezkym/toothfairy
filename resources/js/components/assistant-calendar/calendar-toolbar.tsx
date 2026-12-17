import { router } from '@inertiajs/react';
import { CalendarDays } from 'lucide-react';
import { CalendarDateTitle } from '@/components/assistant-calendar/calendar-date-title';
import {
    calendarUrl,
    shiftDate,
} from '@/components/assistant-calendar/calendar-url';
import { ToolbarArrows } from '@/components/assistant-calendar/toolbar-arrows';
import { ToolbarCount } from '@/components/assistant-calendar/toolbar-count';
import {
    dateTitle,
    shortDateTitle,
} from '@/components/assistant-calendar/toolbar-date-title';
import { ToolbarDoctorFilter } from '@/components/assistant-calendar/toolbar-doctor-filter';
import { ToolbarAttentionButton } from '@/components/assistant-calendar/toolbar-attention-button';
import { ToolbarPendingButton } from '@/components/assistant-calendar/toolbar-pending-button';
import { ToolbarTodayButton } from '@/components/assistant-calendar/toolbar-today-button';
import { ToolbarViewToggle } from '@/components/assistant-calendar/toolbar-view-toggle';
import { FreshnessIndicator } from '@/components/live/freshness-indicator';
import { useIsPhone } from '@/hooks/use-is-phone';
import { useIsXl } from '@/hooks/use-is-xl';
import { cn } from '@/lib/utils';
import type {
    AssistantCalendar,
    CalendarDoctor,
    CalendarFilters,
} from '@/types/assistant-calendar';

type CalendarToolbarProps = {
    calendar: AssistantCalendar;
    filters: CalendarFilters;
    doctors: CalendarDoctor[];
    lastUpdatedAt: string | null;
    isStale: boolean;
    onRetry: () => void;
    /** `pendingApprovalsReminderCount` (D-123): tombol "N menunggu", disembunyikan bila 0 (D-315). */
    pendingCount: number;
    /** Jumlah `needsAttention.sessions.total` dan `needsAttention.appointments.total` (PK-26, PK-38): tombol "N perlu ditangani", disembunyikan bila 0 atau tanpa prop. */
    attentionCount?: number;
    /** Klik tombol "N perlu ditangani"; menerima tombolnya sebagai pemicu fokus-kembali. */
    onOpenAttention?: (trigger: HTMLElement) => void;
};

/**
 * Toolbar kalender asisten (domains/08-assistant-calendar/ui.md §2.2, D-315, D-319): satu baris di ≥1280px (dua baris di bawahnya; ponsel urutan
 * sendiri domains/08-assistant-calendar/ui.md §6.2), tanggal sebagai judul yang membuka pemilih tanggal, tombol "N menunggu", dan baris kesegaran kecil di
 * bawah toolbar (varian `inline`). Tombol "N perlu ditangani" (PK-26, D-694): ≥1280px di baris kesegaran, 768–1279px di kontrol kanan, ponsel di baris kecil. Tiap perubahan = kunjungan Inertia ke `staff.dashboard` (`date`, `view`, `doctor_id`;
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
    attentionCount = 0,
    onOpenAttention,
}: CalendarToolbarProps) {
    const phone = useIsPhone();
    const xl = useIsXl();
    const firstDoctorId = doctors[0]?.id ?? null;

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
        <ToolbarCount count={calendar.appointment_count} phone={phone} />
    );
    const today = (
        <ToolbarTodayButton
            phone={phone}
            disabled={filters.date === calendar.today}
            onClick={() => visit({ date: calendar.today })}
        />
    );
    const arrows = (
        <ToolbarArrows
            view={filters.view}
            onShift={(direction) =>
                visit({
                    date: shiftDate(filters.date, filters.view, direction),
                })
            }
        />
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
        <ToolbarPendingButton count={pendingCount} />
    );
    const attention = attentionCount > 0 && onOpenAttention !== undefined && (
        <ToolbarAttentionButton
            count={attentionCount}
            onOpen={onOpenAttention}
            // ≥1280: tombol 32px di baris kesegaran (min-h-5) tanpa menambah tingginya; margin negatif menjaga grid tidak bergeser
            // (-mt-1 dan -mb-2 = 12px: tombol 32px dalam baris 20px; jarak ke pemilih dokter 4px dan ke grid 8px, tanpa menindih keduanya).
            className="xl:-mt-1 xl:-mb-2"
        />
    );
    // Satu tombol di DOM; letaknya mengikuti lebar (domains/08-assistant-calendar/ui.md §2.2, §2.11, §6.1):
    // ≥1280 di baris kesegaran, 768–1279 di kontrol kanan, ponsel di baris kecil.
    const attentionInRow = xl && !phone;
    const bothButtons = phone && pending && attention;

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
                <div
                    className={cn(
                        'flex items-center',
                        // Ponsel: baris 2 tanpa bungkus, dokter mengisi sisa lebar (D-319 (7), V5 B5).
                        phone ? 'flex-nowrap gap-2' : 'flex-wrap gap-3',
                        // ≥1280: kontrol kanan boleh menyusut (pemilih dokter lebih dulu) agar judul tanggal utuh (V5b N4).
                        'min-w-0 xl:ml-auto xl:flex-nowrap',
                    )}
                >
                    <ToolbarViewToggle
                        view={filters.view}
                        onChange={(view) => visit({ view })}
                    />
                    <ToolbarDoctorFilter
                        filters={filters}
                        doctors={doctors}
                        phone={phone}
                        onChange={(doctorId) => visit({ doctor_id: doctorId })}
                    />
                    {!phone && pending}
                    {!phone && !attentionInRow && attention}
                </div>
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
                {/* Ponsel (V5b N3, OQ-74): hitungan dan tombol di baris kecil agar toolbar 2 baris tetap lega. Bila kedua tombol tampil,
                    keduanya sebaris dan hitungan pindah ke baris kesegaran supaya grid tidak turun dibanding hanya "N menunggu" (PK-26). */}
                {bothButtons ? (
                    <>
                        <div className="flex basis-full items-center gap-2">
                            {pending}
                            {attention}
                        </div>
                        {/* Tinggi baris 16px seperti indikator kesegaran, agar baris ini tidak lebih tinggi dari susunan "N menunggu" saja. */}
                        <ToolbarCount
                            count={calendar.appointment_count}
                            phone
                            className="[&>span]:leading-4"
                        />
                    </>
                ) : (
                    <>
                        {phone && count}
                        {phone && pending}
                        {phone && attention}
                    </>
                )}
                {attentionInRow && attention}
                <FreshnessIndicator
                    variant="inline"
                    lastUpdatedAt={lastUpdatedAt}
                    isStale={isStale}
                    timeZone={calendar.timezone}
                    onRetry={onRetry}
                />
            </div>
        </div>
    );
}
