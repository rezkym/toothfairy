import { Head, Link, setLayoutProps, usePage } from '@inertiajs/react';
import {
    CalendarClock,
    ClipboardList,
    EllipsisVertical,
    LayoutGrid,
    Paperclip,
    UserRound,
} from 'lucide-react';
import { useState } from 'react';
import type { EnumOption } from '@/components/family-members/family-member-sheets';
import type { StaffPatientFollowUp } from '@/components/follow-ups/follow-up';
import { StaffFollowUpList } from '@/components/follow-ups/staff-follow-up-list';
import { focusTrigger } from '@/components/form-sheet';
import type { StaffPatientMedicalFile } from '@/components/medical-files/medical-file';
import {
    MedicalFileList,
    NoFilePermissionAlert,
} from '@/components/medical-files/medical-file-list';
import { ManualResetDialog } from '@/components/password-reset/manual-reset-dialog';
import { LinkAccountDialog } from '@/components/patients/link-account-dialog';
import { MoveAccountDialog } from '@/components/patients/move-account-dialog';
import { PatientIdentitySheet } from '@/components/patients/patient-identity-sheet';
import { PatientInfoCards } from '@/components/patients/patient-info-cards';
import { accountText } from '@/components/patients/patient-options';
import type { StaffPatient } from '@/components/patients/patient-options';
import { TemporaryAccountNotice } from '@/components/patients/temporary-account-notice';
import { Badge } from '@/components/ui/badge';
import type { StaffVisitHistoryItem } from '@/components/visits-history/patient-visit';
import { StaffVisitHistoryList } from '@/components/visits-history/staff-visit-history-list';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { formatPatientAge } from '@/lib/patient-age';
import { cn } from '@/lib/utils';
import { index, show } from '@/routes/staff/patients';
import { store as passwordReset } from '@/routes/staff/patients/password-reset';
import { create as walkIn } from '@/routes/staff/walk-in';

/** Props `staff/patients/show` (03-system-design §2.2, D-132, D-186, D-189, D-191 e). */
type Props = {
    patient: StaffPatient;
    genders: EnumOption[];
    relationships: EnumOption[];
    files: StaffPatientMedicalFile[];
    can_manage_files: boolean;
    /** D-205: pasien berakun dan PatientPolicy::resetPasswordForStaff mengizinkan (D-204). */
    can_reset_password: boolean;
    follow_ups: StaffPatientFollowUp[];
    visits: StaffVisitHistoryItem[];
};

/** Tab ber-URL (design/03 §7): Ringkasan | Kunjungan (D-192 e) | Lampiran | Kontrol, tanpa Odontogram [D-36]. */
const TABS = [
    { value: 'summary', label: 'Ringkasan', icon: LayoutGrid },
    { value: 'visits', label: 'Kunjungan', icon: ClipboardList },
    { value: 'files', label: 'Lampiran', icon: Paperclip },
    { value: 'follow-ups', label: 'Kontrol', icon: CalendarClock },
] as const;

type PatientTab = (typeof TABS)[number]['value'];

/** Tab aktif dari query `?tab=`; kosong/tak dikenal → "Ringkasan". */
function patientTab(url: string): PatientTab {
    const value = new URL(url, 'http://localhost').searchParams.get('tab');

    return TABS.find((item) => item.value === value)?.value ?? 'summary';
}

/** Cincin fokus design/07 §5 (2px `--ring` berjarak 2px, D-114). */
const FOCUS_RING =
    'outline-hidden focus-visible:outline-solid focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring';

/**
 * `staff/patients/show` (design/06 §4, AUTH-18, D-28, D-132, teks & pola D-133): header objek pasien (nama, badge No. RM,
 * meta umur · jenis kelamin · akun), tab Ringkasan (kartu info identitas), menu "Lainnya" → "Ubah identitas" (sheet),
 * "Pindahkan ke akun lain" / "Tautkan ke akun" (dialog, D-134/D-135), tombol utama "Daftarkan ke sesi" (→ walk-in dengan
 * `patient_id`). Tab Lampiran (`?tab=files`, D-187): daftar lampiran pasien lintas kunjungan dalam scope, hanya-baca
 * (pengaturan lewat "Lihat kunjungan"). Tab Kontrol (`?tab=follow-ups`, D-189, D-190): jadwal kontrol lintas kunjungan dalam
 * scope, hanya-baca (ubah lewat "Lihat kunjungan" ke tab Kontrol kunjungan). Tab Kunjungan (`?tab=visits`, D-191 e, D-192 e):
 * kunjungan pasien dalam scope petugas → `staff/visits/show`. Item "Reset password" (paling bawah, hanya bila
 * `can_reset_password`) membuka dialog kode reset sekali tampil (D-24, D-204, D-205); tidak ada tab Odontogram [D-36].
 */
export default function PatientShow({
    patient,
    genders,
    relationships,
    files,
    can_manage_files,
    can_reset_password,
    follow_ups,
    visits,
}: Props) {
    const page = usePage();
    const { auth, clinicTimezone } = page.props;
    const tab = patientTab(page.url);
    const [identityOpen, setIdentityOpen] = useState(false);
    const [moveOpen, setMoveOpen] = useState(false);
    const [linkOpen, setLinkOpen] = useState(false);
    const [resetOpen, setResetOpen] = useState(false);
    // Tombol utama hanya bagi yang boleh membuka walk-in (syarat menu sidebar D-129 butir 3); server tetap memeriksa.
    const canWalkIn =
        auth.user.permissions.includes('appointments.manage') &&
        auth.user.permissions.includes('patients.manage');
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

    const meta = [
        patient.birth_date === null
            ? null
            : formatPatientAge(patient.birth_date, clinicTimezone),
        patient.gender_label,
        patient.account_name === null
            ? accountText(patient)
            : `Akun ${accountText(patient)}`,
    ]
        .filter((part): part is string => part !== null)
        .join(' · ');

    return (
        <>
            <Head title={patient.name} />

            <div className="space-y-6">
                {/* Pesan wajib setelah pindah ke akun baru (flash `temporaryAccountMessage`, D-145 AUTH19-B): paling atas. */}
                <TemporaryAccountNotice />

                <header className="flex flex-col gap-4 md:flex-row md:items-start md:justify-between">
                    <div className="flex min-w-0 items-start gap-3">
                        <div className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-muted text-foreground">
                            <UserRound aria-hidden className="size-5" />
                        </div>
                        <div className="min-w-0 space-y-1">
                            <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                {/* <1024px h1 ada di top bar (D-46); h1 ini hanya ≥1024px. */}
                                <h1 className="hidden text-2xl font-semibold break-words lg:block">
                                    {patient.name}
                                </h1>
                                <Badge
                                    tone="neutral"
                                    data-test="patient-rm-badge"
                                    className="tabular-nums"
                                >
                                    {patient.medical_record_number}
                                </Badge>
                            </div>
                            <p
                                data-test="patient-meta"
                                className="text-sm break-words text-muted-foreground"
                            >
                                {meta}
                            </p>
                        </div>
                    </div>

                    {/* Urutan DOM = urutan visual (design/07 §5): menu "Lainnya" di kiri tombol utama (design/03 §5 butir 4).
                        Ponsel: di bawah judul, tombol utama melebar penuh (butir 5). */}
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
                            <DropdownMenuContent align="end">
                                <DropdownMenuItem
                                    className="min-h-11 text-base md:min-h-10"
                                    onSelect={() => setIdentityOpen(true)}
                                >
                                    Ubah identitas
                                </DropdownMenuItem>
                                {canMoveAccount && (
                                    <DropdownMenuItem
                                        className="min-h-11 text-base md:min-h-10"
                                        onSelect={() => setMoveOpen(true)}
                                    >
                                        Pindahkan ke akun lain
                                    </DropdownMenuItem>
                                )}
                                {canLinkAccount && (
                                    <DropdownMenuItem
                                        className="min-h-11 text-base md:min-h-10"
                                        onSelect={() => setLinkOpen(true)}
                                    >
                                        Tautkan ke akun
                                    </DropdownMenuItem>
                                )}
                                {/* Paling bawah (D-205); hanya bila server mengizinkan (pasien berakun + Policy D-204). */}
                                {can_reset_password && (
                                    <DropdownMenuItem
                                        className="min-h-11 text-base md:min-h-10"
                                        onSelect={() => setResetOpen(true)}
                                    >
                                        Reset password
                                    </DropdownMenuItem>
                                )}
                            </DropdownMenuContent>
                        </DropdownMenu>
                        {canWalkIn && (
                            <Button
                                asChild
                                className="h-11 flex-1 md:h-10 md:flex-none"
                            >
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
                </header>

                {/* design/03 §7: tab pill ber-URL; di ponsel bergulir di barisnya sendiri. */}
                <nav
                    aria-label="Bagian pasien"
                    data-test="patient-tabs"
                    className="-mx-1 overflow-x-auto"
                >
                    <ul className="flex w-max gap-1 p-1">
                        {TABS.map((item) => {
                            const active = item.value === tab;
                            const Icon = item.icon;

                            return (
                                <li key={item.value}>
                                    <Link
                                        href={
                                            item.value === 'summary'
                                                ? show(patient.id)
                                                : show(patient.id, {
                                                      query: {
                                                          tab: item.value,
                                                      },
                                                  })
                                        }
                                        preserveScroll
                                        aria-current={
                                            active ? 'page' : undefined
                                        }
                                        className={cn(
                                            'inline-flex h-10 items-center gap-2 rounded-full px-4 text-sm font-medium whitespace-nowrap',
                                            FOCUS_RING,
                                            active
                                                ? 'bg-tab-active text-primary-foreground'
                                                : 'text-muted-foreground hover:bg-accent',
                                        )}
                                    >
                                        <Icon aria-hidden className="size-4" />
                                        {item.label}
                                    </Link>
                                </li>
                            );
                        })}
                    </ul>
                </nav>

                {tab === 'summary' && (
                    <section className="space-y-3">
                        <h2
                            data-test="patient-info-heading"
                            className="text-base font-semibold"
                        >
                            Identitas
                        </h2>
                        <PatientInfoCards patient={patient} />
                    </section>
                )}
                {tab === 'visits' && (
                    <StaffVisitHistoryList
                        testId="patient-visit-history"
                        heading="Kunjungan"
                        emptyText={`Belum ada kunjungan untuk ${patient.name}.`}
                        visits={visits}
                    />
                )}
                {tab === 'files' &&
                    (can_manage_files ? (
                        // Item tanpa zona cabang → zona klinik (D-73), zona selalu ditulis (D-187 f).
                        <MedicalFileList
                            variant="patient"
                            heading="Lampiran"
                            emptyText={`Belum ada lampiran untuk ${patient.name}.`}
                            timeZone={clinicTimezone}
                            files={files}
                        />
                    ) : (
                        <NoFilePermissionAlert />
                    ))}
                {tab === 'follow-ups' && (
                    // Tanggal kunjungan tanpa zona cabang di item → zona klinik (D-73, pola D-187 f).
                    <StaffFollowUpList
                        variant="patient"
                        emptyText={`Belum ada jadwal kontrol untuk ${patient.name}.`}
                        timeZone={clinicTimezone}
                        followUps={follow_ups}
                    />
                )}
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
