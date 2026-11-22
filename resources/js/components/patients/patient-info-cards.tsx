import {
    CalendarDays,
    IdCard,
    MapPin,
    Phone,
    User,
    UsersRound,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { accountText } from '@/components/patients/patient-options';
import type { StaffPatient } from '@/components/patients/patient-options';
import { formatShortDate } from '@/lib/format-date';
import { formatPhone } from '@/lib/format-phone';
import { Card } from '@/components/ui/card';

type Card = {
    key: string;
    label: string;
    icon: LucideIcon;
    value: ReactNode;
};

/**
 * Kartu info identitas tab Ringkasan (design/04 §3 "Kartu info", design/06 §4, D-133 butir 10): kotak ikon netral 40px +
 * judul 16px/600 (label) + nilai 14px berwarna teks utama (varian kartu data, keputusan USER 11 Nov 2026, D-144), grid 2 kolom (1 di ponsel), kartu sebaris sama tinggi.
 * Nilai kosong "—" (design/06 §4); pasien tanpa akun "Tanpa akun". Nama dan No. RM ada di header halaman.
 */
export function PatientInfoCards({ patient }: { patient: StaffPatient }) {
    const cards: Card[] = [
        {
            key: 'phone',
            label: 'Nomor HP',
            icon: Phone,
            value: patient.phone === null ? null : formatPhone(patient.phone),
        },
        { key: 'nik', label: 'NIK', icon: IdCard, value: patient.nik },
        {
            key: 'birth_date',
            label: 'Tanggal lahir',
            icon: CalendarDays,
            value:
                patient.birth_date === null
                    ? null
                    : formatShortDate(patient.birth_date),
        },
        {
            key: 'gender',
            label: 'Jenis kelamin',
            icon: User,
            value: patient.gender_label,
        },
        {
            key: 'address',
            label: 'Alamat',
            icon: MapPin,
            value: patient.address,
        },
        {
            key: 'account',
            label: 'Akun keluarga',
            icon: UsersRound,
            // HP akun tidak dipotong di tengah angka saat membungkus di ponsel.
            value:
                patient.account_phone === null ? (
                    accountText(patient)
                ) : (
                    <>
                        {accountText(patient)} ·{' '}
                        <span className="whitespace-nowrap">
                            {formatPhone(patient.account_phone)}
                        </span>
                    </>
                ),
        },
    ];

    return (
        <ul className="grid gap-3 md:grid-cols-2 md:gap-4">
            {cards.map(({ key, label, icon: Icon, value }) => (
                <li key={key} className="flex">
                    <Card
                        data-test={`patient-info-${key}`}
                        className="flex-1 flex-row items-start gap-3"
                    >
                        <div className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-muted text-foreground">
                            <Icon aria-hidden className="size-5" />
                        </div>
                        <div className="min-w-0">
                            <h3 className="text-base font-semibold">{label}</h3>
                            <p
                                data-test={`patient-info-value-${key}`}
                                className="text-sm break-words text-foreground"
                            >
                                {value ?? '—'}
                            </p>
                        </div>
                    </Card>
                </li>
            ))}
        </ul>
    );
}
