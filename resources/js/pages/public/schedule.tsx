import { Head, Link, router } from '@inertiajs/react';

import { SessionPicker } from '@/components/appointments/session-picker';
import type { SessionPickerSession } from '@/components/appointments/session-picker';
import type {
    BookingWindow,
    DateStripDate,
} from '@/components/booking/date-strip';
import type { DoctorChipDoctor } from '@/components/booking/doctor-chip';
import { LiveSessionCard } from '@/components/booking/live-session-card';
import {
    SELECT_ITEM,
    SELECT_TRIGGER,
} from '@/components/schedules/practice-fields';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { login } from '@/routes';
import { schedule } from '@/routes/public';
import { Card } from '@/components/ui/card';

type Filters = {
    branch_id: number | null;
    doctor_id: number | null;
    date: string;
};

/** Props `public/schedule` (domains/03-schedule-sessions/backend.md §5, kontrak D-105). */
type Props = {
    branches: { id: number; name: string; timezone: string }[];
    doctors: DoctorChipDoctor[];
    filters: Filters;
    bookingWindow: BookingWindow;
    dates: DateStripDate[];
    sessions: (SessionPickerSession & {
        doctor_id: number;
        doctor_name: string;
        branch_id: number;
        queue_version: number;
    })[];
    server_time: string;
};

/** Kunjungan GET filter (D-107 butir 4): tanpa memindah scroll/fokus (design/04-components/05-overlays-feedback.md §8), mengganti entri riwayat. */
function visit(query: Partial<Record<keyof Filters, number | string>>): void {
    router.get(
        schedule({ query }).url,
        {},
        { preserveScroll: true, preserveState: true, replace: true },
    );
}

/**
 * `public/schedule` (domains/03-schedule-sessions/ui.md §2, BOOK-01, DL-43): kerangka publik, h1 "Jadwal dokter", pemilih cabang + session-picker
 * tanpa panel kanan, kartu sesi hanya-baca, tombol "Masuk untuk mendaftar" ke login (D-107 butir 2). Tanpa data pasien.
 * Sisa kuota tiap kartu ter-poll 2 dtk dengan indikator kesegaran per kartu (MT-T5.5-02, D-158 butir 2).
 */
export default function PublicSchedule({
    branches,
    doctors,
    filters,
    bookingWindow,
    dates,
    sessions,
}: Props) {
    const branchName =
        branches.find((branch) => branch.id === filters.branch_id)?.name ?? '';

    return (
        <>
            <Head title="Jadwal dokter" />

            <div className="space-y-6">
                <header className="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                    <h1 className="text-2xl font-semibold">Jadwal dokter</h1>
                    <Button asChild className="h-11 w-full md:h-10 md:w-auto">
                        <Link href={login()} data-test="login-to-book">
                            Masuk untuk mendaftar
                        </Link>
                    </Button>
                </header>

                <Card>
                    {branches.length > 0 && (
                        <div className="grid grid-cols-1 gap-2 md:max-w-sm">
                            <Label htmlFor="branch">Cabang</Label>
                            <Select
                                value={
                                    filters.branch_id === null
                                        ? undefined
                                        : String(filters.branch_id)
                                }
                                onValueChange={(value) =>
                                    visit({ branch_id: Number(value) })
                                }
                            >
                                <SelectTrigger
                                    id="branch"
                                    className={SELECT_TRIGGER}
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {branches.map((branch) => (
                                        <SelectItem
                                            key={branch.id}
                                            value={String(branch.id)}
                                            className={SELECT_ITEM}
                                        >
                                            {branch.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    )}

                    <SessionPicker
                        dates={dates}
                        bookingWindow={bookingWindow}
                        date={filters.date}
                        onDateChange={(date) =>
                            visit({ ...selection(filters), date })
                        }
                        doctors={doctors}
                        branchName={branchName}
                        doctorId={filters.doctor_id}
                        onDoctorChange={(doctorId) =>
                            visit({
                                ...selection(filters),
                                doctor_id: doctorId,
                            })
                        }
                        sessions={sessions}
                        renderSession={(session) => (
                            <LiveSessionCard session={session} />
                        )}
                    />
                </Card>
            </div>
        </>
    );
}

/** Filter efektif yang dikirim ulang saat dokter/tanggal berganti: `branch_id`, `doctor_id`, `date` bila ada. */
function selection(
    filters: Filters,
): Partial<Record<keyof Filters, number | string>> {
    return {
        ...(filters.branch_id !== null && { branch_id: filters.branch_id }),
        ...(filters.doctor_id !== null && { doctor_id: filters.doctor_id }),
        date: filters.date,
    };
}
