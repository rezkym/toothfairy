import { Head, setLayoutProps, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { EnumOption } from '@/components/family-members/family-member-sheets';
import type { StaffPatientFollowUp } from '@/components/follow-ups/follow-up';
import { focusTrigger } from '@/components/form-sheet';
import type { StaffPatientMedicalFile } from '@/components/medical-files/medical-file';
import type { Paginated } from '@/components/paginated';
import { ManualResetDialog } from '@/components/password-reset/manual-reset-dialog';
import { LinkAccountDialog } from '@/components/patients/link-account-dialog';
import { MoveAccountDialog } from '@/components/patients/move-account-dialog';
import { PatientIdentitySheet } from '@/components/patients/patient-identity-sheet';
import type { StaffPatient } from '@/components/patients/patient-options';
import { PatientProfilePanel } from '@/components/patients/patient-profile-panel';
import type { PatientProfileAction } from '@/components/patients/patient-profile-panel';
import { PatientSummary } from '@/components/patients/patient-summary';
import type { PatientSummaryData } from '@/components/patients/patient-summary';
import { PatientTabContent } from '@/components/patients/patient-tab-content';
import { patientTab } from '@/components/patients/patient-tabs';
import { TemporaryAccountNotice } from '@/components/patients/temporary-account-notice';
import type { StaffVisitHistoryItem } from '@/components/visits-history/patient-visit';
import { index, show } from '@/routes/staff/patients';
import { store as passwordReset } from '@/routes/staff/patients/password-reset';

/** Props `staff/patients/show` (domains/01-auth-account/backend.md §5, domains/06-clinical-records/backend.md §5.2, D-132, D-186, D-189, D-191 e). */
type Props = {
    patient: StaffPatient;
    genders: EnumOption[];
    relationships: EnumOption[];
    /** Kata cari tab aktif (D-255). */
    filters: { q: string | null };
    /** Daftar hanya dimuat untuk tab aktif (berpaginasi, D-255); tab lain `null`. */
    files: Paginated<StaffPatientMedicalFile> | null;
    can_manage_files: boolean;
    /** D-244 butir 4: tab klinis (Kunjungan, Lampiran, Kontrol) hanya bila server mengizinkan; Admin dan Superadmin tidak. */
    can_view_clinical: boolean;
    /** D-205: pasien berakun dan PatientPolicy::resetPasswordForStaff mengizinkan (D-204). */
    can_reset_password: boolean;
    follow_ups: Paginated<StaffPatientFollowUp> | null;
    visits: Paginated<StaffVisitHistoryItem> | null;
    /** D-341: isi tab Ringkasan (pendaftaran mendatang, kunjungan terakhir); hanya dimuat di tab Ringkasan, tab lain `null`. */
    summary: PatientSummaryData | null;
};

/**
 * `staff/patients/show` (domains/01-auth-account/ui.md §2, AUTH-18, D-28, D-132, teks & pola D-133, tata letak dua kolom D-340, D-343): panel kiri
 * (`PatientProfilePanel`: profil, menu tegak bagian, Identitas, Kontak & akun) dan kolom kanan isi bagian. Menu "Lainnya" →
 * "Ubah identitas" (sheet), "Pindahkan ke akun lain" / "Tautkan ke akun" (dialog, D-134/D-135), tombol utama "Daftarkan ke
 * sesi" (→ walk-in dengan `patient_id`). Tab Ringkasan (D-341): kartu "Pendaftaran mendatang" + "Kunjungan terakhir". Tab Lampiran (`?tab=files`, D-187): daftar lampiran pasien lintas kunjungan dalam scope, hanya-baca
 * (pengaturan lewat "Lihat kunjungan"). Tab Kontrol (`?tab=follow-ups`, D-189, D-190): jadwal kontrol lintas kunjungan dalam
 * scope, hanya-baca (ubah lewat "Lihat kunjungan" ke tab Kontrol kunjungan). Tab Kunjungan (`?tab=visits`, D-191 e, D-192 e):
 * kunjungan pasien dalam scope petugas → `staff/visits/show`. Item "Reset password" (paling bawah, hanya bila
 * `can_reset_password`) membuka dialog kode reset sekali tampil (D-24, D-204, D-205); tidak ada tab Odontogram [D-36].
 */
export default function PatientShow({
    patient,
    genders,
    relationships,
    filters,
    files,
    can_manage_files,
    can_view_clinical,
    can_reset_password,
    follow_ups,
    visits,
    summary,
}: Props) {
    const page = usePage();
    const { auth, clinicTimezone } = page.props;
    const tab = patientTab(page.url, can_view_clinical);
    const [identityOpen, setIdentityOpen] = useState(false);
    const [moveOpen, setMoveOpen] = useState(false);
    const [linkOpen, setLinkOpen] = useState(false);
    const [resetOpen, setResetOpen] = useState(false);
    // Tombol utama hanya bagi yang boleh membuka walk-in; kemampuan dihitung server (D-266) dan server tetap memeriksa.
    const canWalkIn = auth.user.can_walk_in;
    // Item menu akun (D-134 kewajiban UI, D-135 butir A): pindah = izin + sudah punya akun, tautkan = belum punya akun.
    // Izin `patients.manage` sudah menjadi syarat halaman; server tetap memeriksa.
    const canMoveAccount =
        auth.user.permissions.includes('patients.move-account') &&
        patient.account_user_id !== null;
    const canLinkAccount = patient.account_user_id === null;

    // Breadcrumb "Pasien › {nama}"; h1 <1024px di top bar = judul breadcrumb terakhir (D-46).
    setLayoutProps({
        breadcrumbs: [
            { title: 'Pasien', href: index() },
            { title: patient.name, href: show(patient.id) },
        ],
    });

    const openAction = (action: PatientProfileAction) => {
        const setters = {
            identity: setIdentityOpen,
            move: setMoveOpen,
            link: setLinkOpen,
            reset: setResetOpen,
        };

        setters[action](true);
    };

    return (
        <>
            <Head title={patient.name} />

            <div className="space-y-6">
                {/* Pesan wajib setelah pindah ke akun baru (flash `temporaryAccountMessage`, D-145 AUTH19-B): paling atas. */}
                <TemporaryAccountNotice />

                {/* ≥1280px dua kolom: panel kiri (kolom samping) + isi kanan; <1280px satu kolom, panel di atas (D-340, D-343). */}
                <div className="flex flex-col gap-3 md:gap-4 xl:flex-row xl:items-start">
                    <PatientProfilePanel
                        patient={patient}
                        clinicTimezone={clinicTimezone}
                        active={tab}
                        canViewClinical={can_view_clinical}
                        canWalkIn={canWalkIn}
                        canMoveAccount={canMoveAccount}
                        canLinkAccount={canLinkAccount}
                        canResetPassword={can_reset_password}
                        onAction={openAction}
                    />

                    <div data-test="patient-content" className="min-w-0 flex-1">
                        {tab === 'summary' ? (
                            summary !== null && (
                                <PatientSummary
                                    patientId={patient.id}
                                    patientName={patient.name}
                                    summary={summary}
                                />
                            )
                        ) : (
                            <PatientTabContent
                                tab={tab}
                                patient={patient}
                                q={filters.q}
                                visits={visits}
                                files={files}
                                followUps={follow_ups}
                                canManageFiles={can_manage_files}
                            />
                        )}
                    </div>
                </div>
            </div>

            <PatientIdentitySheet
                patient={patient}
                open={identityOpen}
                onOpenChange={setIdentityOpen}
                genders={genders}
                onCloseAutoFocus={(event) =>
                    focusTrigger(event, 'patient-menu')
                }
            />

            {/* Dialog selalu terpasang (dibuka hanya lewat item menu): setelah sukses props berubah dan item menu
                berganti, tetapi dialog harus tetap ada agar fokus kembali ke "Lainnya" saat menutup. */}
            <MoveAccountDialog
                patient={patient}
                relationships={relationships}
                open={moveOpen}
                onOpenChange={setMoveOpen}
                onCloseAutoFocus={(event) =>
                    focusTrigger(event, 'patient-menu')
                }
            />
            <LinkAccountDialog
                patient={patient}
                relationships={relationships}
                open={linkOpen}
                onOpenChange={setLinkOpen}
                onCloseAutoFocus={(event) =>
                    focusTrigger(event, 'patient-menu')
                }
            />
            {can_reset_password && (
                <ManualResetDialog
                    open={resetOpen}
                    onOpenChange={setResetOpen}
                    onCloseAutoFocus={(event) =>
                        focusTrigger(event, 'patient-menu')
                    }
                    url={passwordReset.url(patient.id)}
                    accountName={patient.account_name ?? patient.name}
                />
            )}
        </>
    );
}

PatientShow.layout = {
    breadcrumbs: [
        {
            title: 'Pasien',
            href: index(),
        },
    ],
};
