import type { ReactNode } from 'react';
import { accountText } from '@/components/patients/patient-options';
import type { StaffPatient } from '@/components/patients/patient-options';
import { formatShortDate } from '@/lib/format-date';
import { formatPhone } from '@/lib/format-phone';
import { cn } from '@/lib/utils';

type Item = {
    key: string;
    label: string;
    value: ReactNode;
    valueClassName?: string;
};

/**
 * Satu blok label–nilai di panel profil (design/04 §3 "Daftar label–nilai", D-340): judul h2 + `dl`, tidak bisa dilipat.
 * Nilai 14px berwarna teks utama, label abu; nilai kosong "—" (design/06 §4).
 */
function InfoBlock({
    id,
    title,
    items,
}: {
    id: string;
    title: string;
    items: Item[];
}) {
    return (
        <section data-test={id} className="space-y-3 border-t pt-4">
            <h2 className="text-base font-semibold">{title}</h2>
            <dl className="space-y-3">
                {items.map(({ key, label, value, valueClassName }) => (
                    <div
                        key={key}
                        className="flex items-start justify-between gap-4"
                    >
                        <dt className="shrink-0 text-sm text-muted-foreground">
                            {label}
                        </dt>
                        <dd
                            data-test={`patient-info-value-${key}`}
                            className={cn(
                                'min-w-0 text-right text-sm break-words text-foreground',
                                valueClassName,
                            )}
                        >
                            {value ?? '—'}
                        </dd>
                    </div>
                ))}
            </dl>
        </section>
    );
}

/**
 * Informasi pasien di panel kiri `staff/patients/show` (D-340, menggantikan enam kartu info D-133 butir 10 / D-144):
 * blok "Identitas" (NIK, Tanggal lahir, Jenis kelamin) lalu "Kontak & akun" (Nomor HP, Alamat, Akun keluarga).
 * Format nilai tidak berubah: HP berkelompok, tanggal lahir `d MMM yyyy`, pasien tanpa akun "Tanpa akun".
 */
export function PatientInfoList({ patient }: { patient: StaffPatient }) {
    return (
        <div className="grid gap-5 md:grid-cols-2 xl:grid-cols-1">
            <InfoBlock
                id="patient-info-identity"
                title="Identitas"
                items={[
                    {
                        key: 'nik',
                        label: 'NIK',
                        value: patient.nik,
                        valueClassName: 'tabular-nums',
                    },
                    {
                        key: 'birth_date',
                        label: 'Tanggal lahir',
                        valueClassName: 'tabular-nums',
                        value:
                            patient.birth_date === null
                                ? null
                                : formatShortDate(patient.birth_date),
                    },
                    {
                        key: 'gender',
                        label: 'Jenis kelamin',
                        value: patient.gender_label,
                    },
                ]}
            />
            <InfoBlock
                id="patient-info-contact"
                title="Kontak & akun"
                items={[
                    {
                        key: 'phone',
                        label: 'Nomor HP',
                        valueClassName: 'whitespace-nowrap',
                        value:
                            patient.phone === null
                                ? null
                                : formatPhone(patient.phone),
                    },
                    { key: 'address', label: 'Alamat', value: patient.address },
                    {
                        key: 'account',
                        label: 'Akun keluarga',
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
                ]}
            />
        </div>
    );
}
