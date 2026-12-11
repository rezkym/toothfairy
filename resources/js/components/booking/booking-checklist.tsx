import { Circle, CircleCheck, Info } from 'lucide-react';
import type { ReactNode } from 'react';
import { useId } from 'react';

import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';

type BookingChecklistProps = {
    /** Nama pasien terpilih; null bila belum ada pasien. */
    patientName: string | null;
    /** `bookingRules.self_cancellation_cutoff_minutes` dari server (D-117), bukan angka tetap di klien. */
    cutoffMinutes: number;
} & (
    | { variant?: 'patient' }
    | {
          /** Varian petugas (D-129 butir 1A): tanpa baris persetujuan, dengan checkbox wajib. */
          variant: 'staff';
          identityChecked: boolean;
          onIdentityCheckedChange: (checked: boolean) => void;
      }
);

/** `id` checkbox "Identitas pasien sudah dicek": satu checklist per halaman booking. */
export const IDENTITY_CHECKBOX_ID = 'booking-identity-verified';

/**
 * "Sebelum mendaftar" (domains/04-booking/ui.md §3.1 (booking-checklist), meniru "Before you book" MP4): baris 32px berikon 16px. Varian pasien:
 * pasien, persetujuan petugas, batas pembatalan. Varian petugas [domains/04-booking/spec.md §4.8, D-129 butir 1A]: pasien, batas pembatalan,
 * checkbox wajib "Identitas pasien sudah dicek".
 */
export function BookingChecklist(props: BookingChecklistProps) {
    const { patientName, cutoffMinutes } = props;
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
                {props.variant !== 'staff' && (
                    <ChecklistRow icon={<InfoIcon />}>
                        Pendaftaran perlu disetujui petugas. Nomor antrean
                        diberikan setelah disetujui
                    </ChecklistRow>
                )}
                <ChecklistRow icon={<InfoIcon />}>
                    Pembatalan paling lambat {cutoffMinutes} menit sebelum sesi
                    dimulai
                </ChecklistRow>
                {props.variant === 'staff' && (
                    <li className="flex min-h-8 items-center gap-2 py-1.5 text-sm leading-5">
                        <Checkbox
                            id={IDENTITY_CHECKBOX_ID}
                            required
                            checked={props.identityChecked}
                            onCheckedChange={(checked) =>
                                props.onIdentityCheckedChange(checked === true)
                            }
                        />
                        <Label
                            htmlFor={IDENTITY_CHECKBOX_ID}
                            className="cursor-pointer leading-5"
                        >
                            Identitas pasien sudah dicek
                        </Label>
                    </li>
                )}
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
