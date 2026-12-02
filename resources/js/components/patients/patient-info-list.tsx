import type { ReactNode } from 'react';
import { accountText } from '@/components/patients/patient-options';
import type { StaffPatient } from '@/components/patients/patient-options';
import { formatShortDate } from '@/lib/format-date';
import { formatPhone } from '@/lib/format-phone';

type Item = { key: string; label: string; value: ReactNode };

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
                {items.map(({ key, label, value }) => (
                    <div key={key} className="space-y-0.5">
                        <dt className="text-sm text-muted-foreground">
                            {label}
                        </dt>
                        <dd
                            data-test={`patient-info-value-${key}`}
                            className="text-sm break-words text-foreground"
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
 * blok "Identitas" (NIK, Tanggal lahir, Jenis kelamin, Alamat) lalu "Kontak & akun" (Nomor HP, Akun keluarga).
 * Format nilai tidak berubah: HP berkelompok, tanggal lahir `d MMM yyyy`, pasien tanpa akun "Tanpa akun".
 */
export function PatientInfoList({ patient }: { patient: StaffPatient }) {
    return (
        <>
            <InfoBlock
                id="patient-info-identity"
                title="Identitas"
                items={[
                    { key: 'nik', label: 'NIK', value: patient.nik },
                    {
                        key: 'birth_date',
                        label: 'Tanggal lahir',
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
                    { key: 'address', label: 'Alamat', value: patient.address },
                ]}
            />
            <InfoBlock
                id="patient-info-contact"
                title="Kontak & akun"
                items={[
                    {
                        key: 'phone',
                        label: 'Nomor HP',
                        value:
                            patient.phone === null
                                ? null
                                : formatPhone(patient.phone),
                    },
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
        </>
    );
}
