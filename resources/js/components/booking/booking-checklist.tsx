import { Circle, CircleCheck, Info } from 'lucide-react';
import type { ReactNode } from 'react';
import { useId } from 'react';

type BookingChecklistProps = {
    /** Nama pasien terpilih; null bila belum ada pasien. */
    patientName: string | null;
    /** `bookingRules.self_cancellation_cutoff_minutes` dari server (D-117), bukan angka tetap di klien. */
    cutoffMinutes: number;
};

/**
 * "Sebelum mendaftar" varian pasien (design/05 §3.4 butir 4, meniru "Before you book" MP4): baris 32px berikon 16px.
 * Baris checkbox "Identitas pasien sudah dicek" milik varian petugas, ditambahkan di tiket walk-in.
 */
export function BookingChecklist({
    patientName,
    cutoffMinutes,
}: BookingChecklistProps) {
    const headingId = useId();

    return (
        <section data-test="booking-checklist" className="flex flex-col gap-1">
            <h3 id={headingId} className="text-sm font-semibold">
                Sebelum mendaftar
            </h3>
            <ul aria-labelledby={headingId} className="flex flex-col">
                <ChecklistRow
                    icon={
                        patientName === null ? (
                            <Circle
                                aria-hidden="true"
                                className="size-4 shrink-0 text-muted-foreground"
                            />
                        ) : (
                            <CircleCheck
                                aria-hidden="true"
                                className="size-4 shrink-0 text-success-solid"
                            />
                        )
                    }
                >
                    Pasien: {patientName ?? '—'}
                </ChecklistRow>
                <ChecklistRow icon={<InfoIcon />}>
                    Pendaftaran perlu disetujui petugas. Nomor antrean diberikan
                    setelah disetujui
                </ChecklistRow>
                <ChecklistRow icon={<InfoIcon />}>
                    Pembatalan paling lambat {cutoffMinutes} menit sebelum sesi
                    dimulai
                </ChecklistRow>
            </ul>
        </section>
    );
}

function InfoIcon() {
    return (
        <Info aria-hidden="true" className="size-4 shrink-0 text-info-solid" />
    );
}

function ChecklistRow({
    icon,
    children,
}: {
    icon: ReactNode;
    children: ReactNode;
}) {
    return (
        <li className="flex min-h-8 items-start gap-2 py-1.5 text-sm leading-5">
            <span className="flex h-5 items-center">{icon}</span>
            <span>{children}</span>
        </li>
    );
}
