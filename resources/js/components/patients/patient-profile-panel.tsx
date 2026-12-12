import { Link } from '@inertiajs/react';
import { EllipsisVertical } from 'lucide-react';
import { PatientInfoList } from '@/components/patients/patient-info-list';
import type { StaffPatient } from '@/components/patients/patient-options';
import { PatientTabs } from '@/components/patients/patient-tabs';
import type { PatientTab } from '@/components/patients/patient-tabs';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useInitials } from '@/hooks/use-initials';
import { formatPatientAge } from '@/lib/patient-age';
import { create as walkIn } from '@/routes/staff/walk-in';

/** Aksi menu "Lainnya" yang membuka dialog/sheet milik halaman (isinya tidak berubah dari header lama). */
export type PatientProfileAction = 'identity' | 'move' | 'link' | 'reset';

type Props = {
    patient: StaffPatient;
    /** Zona klinik untuk "hari ini" saat menghitung umur (shared prop `clinicTimezone`, D-73). */
    clinicTimezone: string;
    active: PatientTab;
    canViewClinical: boolean;
    /** Tombol utama hanya bagi yang boleh membuka walk-in (D-266); server tetap memeriksa. */
    canWalkIn: boolean;
    canMoveAccount: boolean;
    canLinkAccount: boolean;
    canResetPassword: boolean;
    onAction: (action: PatientProfileAction) => void;
};

const MENU_ITEM = 'min-h-11 text-base md:min-h-10';

/**
 * Panel kiri `staff/patients/show` (D-340, D-343, design/03-layout-navigation-tab.md §7a): SATU Card berisi profil (avatar inisial, nama h1 ≥1024px, meta
 * "umur · jenis kelamin", badge No. RM), aksi ("Lainnya" lalu tombol utama "Daftarkan ke sesi"), menu tegak bagian, dan blok
 * Identitas + Kontak & akun. Urutan DOM = urutan visual (design/06-accessibility.md §Fokus keyboard); izin dan isi menu "Lainnya" sama dengan header lama.
 */
export function PatientProfilePanel({
    patient,
    clinicTimezone,
    active,
    canViewClinical,
    canWalkIn,
    canMoveAccount,
    canLinkAccount,
    canResetPassword,
    onAction,
}: Props) {
    const getInitials = useInitials();
    const meta = [
        patient.birth_date === null
            ? null
            : formatPatientAge(patient.birth_date, clinicTimezone),
        patient.gender_label,
    ]
        .filter((part): part is string => part !== null)
        .join(' · ');

    return (
        <Card
            data-test="patient-profile-panel"
            className="min-w-0 gap-0 p-0 md:p-0 xl:w-80 xl:shrink-0"
        >
            {/* Seksi 1: profil + aksi. Tiap seksi memegang paddingnya sendiri agar garis seksi menyentuh tepi kartu (D-344 butir 1). */}
            <div className="flex flex-col gap-5 p-4 md:p-5">
                {/* Avatar di samping nama; di panel sempit (≥1280px) ditumpuk di atas nama agar nama panjang tidak terpecah (D-344 butir 2). */}
                <div className="flex items-start gap-3 xl:flex-col">
                    <Avatar
                        data-test="patient-avatar"
                        aria-hidden
                        className="size-14"
                    >
                        <AvatarFallback className="bg-muted text-base font-semibold text-foreground">
                            {getInitials(patient.name)}
                        </AvatarFallback>
                    </Avatar>
                    <div className="min-w-0 space-y-1">
                        {/* <1024px h1 ada di top bar (D-46); h1 ini hanya ≥1024px. */}
                        <h1 className="hidden text-2xl font-semibold break-words lg:block">
                            {patient.name}
                        </h1>
                        {/* <1024px nama juga di kotak profil (D-392 S4): bukan heading dan aria-hidden, karena h1 top bar sudah membacanya. */}
                        <p
                            data-test="patient-name-compact"
                            aria-hidden
                            className="text-xl font-semibold break-words lg:hidden"
                        >
                            {patient.name}
                        </p>
                        {meta !== '' && (
                            <p
                                data-test="patient-meta"
                                className="text-sm break-words text-muted-foreground"
                            >
                                {meta}
                            </p>
                        )}
                        <Badge
                            tone="neutral"
                            data-test="patient-rm-badge"
                            className="tabular-nums"
                        >
                            {patient.medical_record_number}
                        </Badge>
                    </div>
                </div>

                {/* Urutan DOM = urutan visual: "Lainnya" di kiri tombol utama (design/03-layout-navigation.md §5). */}
                <div className="flex gap-2 md:items-center">
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <Button
                                type="button"
                                variant="outline"
                                size="icon"
                                aria-label="Lainnya"
                                data-test="patient-menu"
                                className="size-11 shrink-0 md:size-10"
                            >
                                <EllipsisVertical
                                    aria-hidden
                                    className="size-5"
                                />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="start">
                            <DropdownMenuItem
                                className={MENU_ITEM}
                                onSelect={() => onAction('identity')}
                            >
                                Ubah identitas
                            </DropdownMenuItem>
                            {canMoveAccount && (
                                <DropdownMenuItem
                                    className={MENU_ITEM}
                                    onSelect={() => onAction('move')}
                                >
                                    Pindahkan ke akun lain
                                </DropdownMenuItem>
                            )}
                            {canLinkAccount && (
                                <DropdownMenuItem
                                    className={MENU_ITEM}
                                    onSelect={() => onAction('link')}
                                >
                                    Tautkan ke akun
                                </DropdownMenuItem>
                            )}
                            {/* Paling bawah (D-205); hanya bila server mengizinkan (pasien berakun + Policy D-204). */}
                            {canResetPassword && (
                                <DropdownMenuItem
                                    className={MENU_ITEM}
                                    onSelect={() => onAction('reset')}
                                >
                                    Reset password
                                </DropdownMenuItem>
                            )}
                        </DropdownMenuContent>
                    </DropdownMenu>
                    {canWalkIn && (
                        <Button asChild className="h-11 flex-1 md:h-10">
                            <Link
                                href={walkIn({
                                    query: { patient_id: patient.id },
                                })}
                                data-test="register-session-button"
                            >
                                Daftarkan ke sesi
                            </Link>
                        </Button>
                    )}
                </div>
            </div>

            <PatientTabs
                patientId={patient.id}
                active={active}
                canViewClinical={canViewClinical}
            />

            <PatientInfoList patient={patient} />
        </Card>
    );
}
