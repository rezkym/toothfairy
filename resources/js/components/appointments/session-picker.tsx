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

type SessionPickerProps = {
    dates: DateStripDate[];
    bookingWindow: BookingWindow;
    /** Tanggal terpilih `Y-m-d`. */
    date: string;
    onDateChange: (date: string) => void;
    doctors: DoctorChipDoctor[];
    branchName: string;
    doctorId: number | null;
    onDoctorChange: (id: number) => void;
    sessions: SessionPickerSession[];
    selectedSessionId?: number | null;
    /** Tanpa callback ini kartu sesi hanya-baca (halaman publik, D-107 butir 2). */
    onSelectSession?: (id: number) => void;
    /** Nama pasien terpilih yang sudah terdaftar di sesi itu (state "Sudah terdaftar" design/05 §3.3, D-118 butir 4). */
    registeredPatientName?: (sessionId: number) => string | null;
};

/**
 * Pemilih sesi (design/04 §11): strip tanggal + chip dokter + daftar kartu sesi. Urutan DOM mengikuti urutan tampil
 * agar urutan fokus sama: ≥1024px strip lalu chip (design/05 §2), <1024px chip lalu strip (design/05 §7).
 */
export function SessionPicker({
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
}: SessionPickerProps) {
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
                    {sessions.map((session) => (
                        <SessionCard
                            key={session.id}
                            session={session}
                            selected={session.id === selectedSessionId}
                            registeredPatientName={
                                registeredPatientName?.(session.id) ?? null
                            }
                            onSelect={
                                onSelectSession
                                    ? () => onSelectSession(session.id)
                                    : undefined
                            }
                        />
                    ))}
                </div>
            )}
        </div>
    );
}
