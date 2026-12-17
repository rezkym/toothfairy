import { Fragment } from 'react';
import type { ReactNode } from 'react';

import { DateStrip } from '@/components/booking/date-strip';
import type {
    BookingWindow,
    DateStripDate,
} from '@/components/booking/date-strip';
import { DoctorChips } from '@/components/booking/doctor-chip';
import type { DoctorChipDoctor } from '@/components/booking/doctor-chip';
import { SessionCard } from '@/components/booking/session-card';
import type { SessionCardSession } from '@/components/booking/session-card';
import { useIsMobile } from '@/hooks/use-mobile';

export type SessionPickerSession = SessionCardSession;

type SessionPickerProps<S extends SessionPickerSession> = {
    dates: DateStripDate[];
    bookingWindow: BookingWindow;
    /** Tanggal terpilih `Y-m-d`. */
    date: string;
    onDateChange: (date: string) => void;
    doctors: DoctorChipDoctor[];
    branchName: string;
    doctorId: number | null;
    onDoctorChange: (id: number) => void;
    sessions: S[];
    selectedSessionId?: number | null;
    /** Tanpa callback ini kartu sesi hanya-baca (halaman publik, D-107 butir 2). */
    onSelectSession?: (id: number) => void;
    /** Nama pasien terpilih yang sudah terdaftar di sesi itu (state "Sudah terdaftar" domains/04-booking/ui.md §3.1, D-118 butir 4). */
    registeredPatientName?: (sessionId: number) => string | null;
    /** Isi tepat setelah kartu terpilih, di luar tombol kartu (indikator + live region sisa kuota booking, D-158). */
    selectedFooter?: ReactNode;
    /** Pengganti kartu bawaan per sesi (kartu publik ter-poll, D-158 butir 2). */
    renderSession?: (session: S) => ReactNode;
    /** Kalimat jadwal mundur untuk pasien di kartu bawaan [D-716]; walk-in petugas tidak memasangnya. */
    showDelay?: boolean;
};

/**
 * Pemilih sesi (domains/04-booking/ui.md §3.1): strip tanggal + chip dokter + daftar kartu sesi. Urutan DOM mengikuti urutan tampil
 * agar urutan fokus sama: ≥1024px strip lalu chip (domains/04-booking/ui.md §2), <1024px chip lalu strip (domains/04-booking/ui.md §2.1).
 */
export function SessionPicker<S extends SessionPickerSession>({
    dates,
    bookingWindow,
    date,
    onDateChange,
    doctors,
    branchName,
    doctorId,
    onDoctorChange,
    sessions,
    selectedSessionId = null,
    onSelectSession,
    registeredPatientName,
    selectedFooter,
    renderSession,
    showDelay = false,
}: SessionPickerProps<S>) {
    const isMobile = useIsMobile();

    const dateStrip = (
        <DateStrip
            key="dates"
            dates={dates}
            bookingWindow={bookingWindow}
            value={date}
            onChange={onDateChange}
        />
    );
    const doctorChips = (
        <DoctorChips
            key="doctors"
            doctors={doctors}
            branchName={branchName}
            value={doctorId}
            onChange={onDoctorChange}
        />
    );

    return (
        <div className="flex flex-col gap-4">
            {isMobile ? [doctorChips, dateStrip] : [dateStrip, doctorChips]}

            {sessions.length === 0 ? (
                <p
                    data-test="session-list"
                    className="text-base text-muted-foreground"
                >
                    Belum ada sesi pada tanggal ini.
                </p>
            ) : (
                <div
                    data-test="session-list"
                    role={onSelectSession ? 'radiogroup' : undefined}
                    aria-label={onSelectSession ? 'Pilih sesi' : undefined}
                    className="flex flex-col gap-3"
                >
                    {sessions.map((session) =>
                        renderSession ? (
                            <Fragment key={session.id}>
                                {renderSession(session)}
                            </Fragment>
                        ) : (
                            <Fragment key={session.id}>
                                <SessionCard
                                    session={session}
                                    selected={session.id === selectedSessionId}
                                    showDelay={showDelay}
                                    registeredPatientName={
                                        registeredPatientName?.(session.id) ??
                                        null
                                    }
                                    onSelect={
                                        onSelectSession
                                            ? () => onSelectSession(session.id)
                                            : undefined
                                    }
                                />
                                {session.id === selectedSessionId &&
                                    selectedFooter}
                            </Fragment>
                        ),
                    )}
                </div>
            )}
        </div>
    );
}
