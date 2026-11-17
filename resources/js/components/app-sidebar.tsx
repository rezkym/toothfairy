import { Link, usePage } from '@inertiajs/react';
import {
    Building2,
    CalendarCheck2,
    CalendarClock,
    CalendarPlus,
    ChartColumn,
    ClipboardCheck,
    FileClock,
    FilePenLine,
    History,
    House,
    KeyRound,
    LayoutGrid,
    ListChecks,
    ListOrdered,
    MessageCircle,
    ScrollText,
    SlidersHorizontal,
    Smile,
    Stethoscope,
    UserCog,
    UserPlus,
    UserRoundCheck,
    Users,
    UsersRound,
} from 'lucide-react';
import { NavAccount } from '@/components/nav-account';
import { NavMain } from '@/components/nav-main';
import { isOnboardingPage } from '@/components/onboarding/onboarding-options';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarGroup,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarTrigger,
    useSidebar,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { dashboard as staffDashboard } from '@/routes/staff';
import { index as auditLog } from '@/routes/admin/audit-log';
import { index as branches } from '@/routes/admin/branches';
import { index as consentTexts } from '@/routes/admin/consent-texts';
import { index as doctors } from '@/routes/admin/doctors';
import { index as settings } from '@/routes/admin/settings';
import { index as toothConditions } from '@/routes/admin/tooth-conditions';
import { index as users } from '@/routes/admin/users';
import { show as whatsapp } from '@/routes/admin/whatsapp';
import { create as booking } from '@/routes/patient/booking';
import { index as familyMembers } from '@/routes/patient/family-members';
import { index as followUps } from '@/routes/patient/follow-ups';
import { index as visits } from '@/routes/patient/visits';
import { index as approvals } from '@/routes/staff/approvals';
import { index as assistants } from '@/routes/staff/assistants';
import { index as changeRequests } from '@/routes/staff/change-requests';
import { index as delegations } from '@/routes/staff/delegations';
import { index as onboarding } from '@/routes/staff/onboarding';
import { index as patients } from '@/routes/staff/patients';
import { show as queue } from '@/routes/staff/queue';
import { index as reports } from '@/routes/staff/reports';
import { index as schedules } from '@/routes/staff/schedules';
import { index as sessions } from '@/routes/staff/sessions';
import { create as walkIn } from '@/routes/staff/walk-in';

/**
 * Isi menu mengikuti design/03 §2.1. Hanya item yang halamannya sudah ada yang ditampilkan;
 * item lain ditambahkan di tiket yang membuat halamannya.
 */
const todayNavItems = [
    {
        title: 'Dashboard',
        href: dashboard(),
        icon: LayoutGrid,
        testId: 'nav-dashboard',
    },
];

/**
 * Item "Beranda" grup "Pasien" (patient/dashboard di /dashboard, ikon House, D-137): paling atas grup, hanya untuk
 * pasien tanpa `appointments.manage` (pemilik izin itu dialihkan `/dashboard` ke staff.dashboard, D-124).
 */
const patientHomeNavItem = {
    title: 'Beranda',
    href: dashboard(),
    icon: House,
    testId: 'nav-patient-home',
};

/**
 * Grup "Pasien" (design/03 §2.1, DL-57 a): Daftar, Keluarga, Riwayat (D-192 a), Kontrol (Beranda: `patientHomeNavItem`).
 */
const patientNavItems = [
    // "Daftar" (patient/booking/create), ikon CalendarPlus: D-118 butir 6.
    {
        title: 'Daftar',
        href: booking(),
        icon: CalendarPlus,
        testId: 'nav-booking',
    },
    {
        title: 'Keluarga',
        href: familyMembers(),
        icon: UsersRound,
        testId: 'nav-family-members',
    },
    // "Riwayat" (patient/visits/index), ikon History, aktif juga di detail `/visits/{id}`: D-192 (a), design/03 §2.1.
    {
        title: 'Riwayat',
        href: visits(),
        icon: History,
        testId: 'nav-patient-visits',
        activePrefixes: ['/visits/'],
    },
    // "Kontrol" (patient/follow-ups/index), ikon CalendarClock: D-190 (a); di ponsel dicapai lewat tab Riwayat (design/03 §3).
    {
        title: 'Kontrol',
        href: followUps(),
        icon: CalendarClock,
        testId: 'nav-patient-follow-ups',
    },
];

/**
 * Item staf di grup "Pasien" (design/03 §2.1, D-133 butir 14): "Pasien" (staff/patients/index), ikon `Users`; lalu
 * "Permintaan perubahan" (staff/change-requests/index), ikon `FilePenLine` (D-177 d).
 */
const staffPatientNavItem = {
    title: 'Pasien',
    href: patients(),
    icon: Users,
    testId: 'nav-patients',
};

const changeRequestsNavItem = {
    title: 'Permintaan perubahan',
    href: changeRequests(),
    icon: FilePenLine,
    testId: 'nav-change-requests',
};

/**
 * Grup "Praktik" (design/03 §2.1, D-91, D-102): "Jadwal" (staff/schedules/index) lalu "Sesi" (staff/sessions/index);
 * "Laporan" (staff/reports/index) sesudahnya dengan syarat tampil sendiri (D-209, D-210).
 */
const practiceNavItems = [
    {
        title: 'Jadwal',
        href: schedules(),
        icon: CalendarClock,
        testId: 'nav-practice-schedules',
    },
    {
        title: 'Sesi',
        href: sessions(),
        icon: CalendarCheck2,
        testId: 'nav-practice-sessions',
    },
];

const reportsNavItem = {
    title: 'Laporan',
    href: reports(),
    icon: ChartColumn,
    testId: 'nav-practice-reports',
};

/**
 * Grup "Dokter" (design/03 §2.1, D-84): "Asisten" (staff/assistants/index) lalu "Delegasi" (staff/delegations/index,
 * ikon KeyRound; D-171). Asisten melihat grup ini berisi hanya "Delegasi"; hitungan "Delegasi N" hanya untuk dokter (D-174).
 */
const assistantsNavItem = {
    title: 'Asisten',
    href: assistants(),
    icon: UserRoundCheck,
    testId: 'nav-doctor-assistants',
};

const delegationsNavItem = {
    title: 'Delegasi',
    href: delegations(),
    icon: KeyRound,
    testId: 'nav-doctor-delegations',
};

/**
 * Grup "Administrasi" (design/03 §2.1, D-77, D-79, D-81, D-109, D-203): hanya tujuan yang halamannya sudah ada
 * (Pengguna, Cabang, Dokter, Pengaturan sistem, Kondisi gigi [D-215], Teks persetujuan [D-217], Audit log [D-219], WhatsApp), urut seperti design/03. Tiap item punya izin sendiri.
 */
const adminNavItems = [
    {
        title: 'Pengguna',
        href: users(),
        icon: UserCog,
        testId: 'nav-admin-users',
        permission: 'users.manage',
    },
    {
        title: 'Cabang',
        href: branches(),
        icon: Building2,
        testId: 'nav-admin-branches',
        permission: 'branches.manage',
    },
    {
        title: 'Dokter',
        href: doctors(),
        icon: Stethoscope,
        testId: 'nav-admin-doctors',
        permission: 'branches.manage',
        // SEMENTARA [D-244 butir 2, MT-T10.4-01]: halaman Dokter belum terbuka bagi Admin cabang; MT-T10.4-02 menghapus penanda ini.
        hideForBranchAdmin: true,
    },
    {
        title: 'Pengaturan sistem',
        href: settings(),
        icon: SlidersHorizontal,
        testId: 'nav-admin-settings',
        permission: 'settings.manage',
    },
    // "Kondisi gigi" (admin/tooth-conditions), ikon Smile (lucide tidak punya ikon gigi), izin settings.manage: D-215 (f).
    {
        title: 'Kondisi gigi',
        href: toothConditions(),
        icon: Smile,
        testId: 'nav-admin-tooth-conditions',
        permission: 'settings.manage',
    },
    // "Teks persetujuan" (admin/consent-texts), ikon ScrollText, izin consent-texts.manage, aktif juga di detail versi: D-217.
    {
        title: 'Teks persetujuan',
        href: consentTexts(),
        icon: ScrollText,
        testId: 'nav-admin-consent-texts',
        permission: 'consent-texts.manage',
        activePrefixes: ['/admin/consent-texts/'],
    },
    // "Audit log" (admin/audit-log), ikon FileClock, izin audit-log.view, satu route (tanpa activePrefixes): D-219.
    {
        title: 'Audit log',
        href: auditLog(),
        icon: FileClock,
        testId: 'nav-admin-audit-log',
        permission: 'audit-log.view',
    },
    // "WhatsApp" (admin/whatsapp), ikon MessageCircle, izin whatsapp.manage: D-203 (c).
    {
        title: 'WhatsApp',
        href: whatsapp(),
        icon: MessageCircle,
        testId: 'nav-admin-whatsapp',
        permission: 'whatsapp.manage',
    },
];

/**
 * Kerangka onboarding (design/03 §8, D-94 A1): selama di `staff/onboarding/show` sidebar hanya berisi
 * "Onboarding" (selalu aktif, tanpa judul grup) + "Keluar" di bawah; gerbang D-92 tetap menjaga akses di server.
 */
function OnboardingNav() {
    const { setOpenMobile } = useSidebar();

    return (
        <SidebarGroup className="px-4 py-0">
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton
                        asChild
                        isActive
                        tooltip={{ children: 'Onboarding' }}
                    >
                        <Link
                            href={onboarding()}
                            aria-label="Onboarding"
                            data-test="nav-onboarding"
                            onClick={() => setOpenMobile(false)}
                        >
                            <ClipboardCheck />
                            <span>Onboarding</span>
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarGroup>
    );
}

export function AppSidebar() {
    const { isMobile } = useSidebar();
    const {
        auth,
        pendingApprovalsCount,
        pendingDelegationRequestsCount,
        pendingMedicalChangeRequestsCount,
    } = usePage().props;
    const onboardingMode = isOnboardingPage(usePage().component);
    // Menu Keluarga mengikuti PatientPolicy: role `patient` DAN izin `appointments.book-own` (D-73).
    // Hanya untuk menampilkan menu; server tetap memeriksa Policy di tiap endpoint.
    const showPatientGroup =
        auth.user.roles.includes('patient') &&
        auth.user.permissions.includes('appointments.book-own');
    // Menu Jadwal & Sesi untuk role doctor/assistant (design/03 §2.1) DAN izin `schedules.manage` (Policy jadwal/sesi, D-90, D-91, D-100, D-102).
    // Hanya untuk menampilkan menu; server tetap memeriksa Policy.
    // Menu kerja harian: role doctor, assistant, atau admin (Admin cabang, D-242 butir 2) + izin. Admin tanpa cabang menerima
    // `permissions: []` dari server (D-244 butir 3), jadi tidak butuh prop "punya cabang".
    const hasDailyWorkRole =
        auth.user.roles.includes('doctor') ||
        auth.user.roles.includes('assistant') ||
        auth.user.roles.includes('admin');
    const showPracticeGroup =
        hasDailyWorkRole && auth.user.permissions.includes('schedules.manage');
    // Item Laporan berdasarkan izin `reports.view` saja, tanpa syarat role (Superadmin berizin ikut melihat; D-209 f,
    // D-210). Hanya untuk menampilkan menu; server tetap memeriksa Gate `reports.view`.
    const practiceGroupItems = [
        ...(showPracticeGroup ? practiceNavItems : []),
        ...(auth.user.permissions.includes('reports.view')
            ? [reportsNavItem]
            : []),
    ];
    // Item Persetujuan untuk role doctor/assistant (design/03 §2.1) DAN izin `appointments.manage` (AppointmentPolicy::viewAny,
    // D-121, D-122 butir 2); badge = shared prop `pendingApprovalsCount`. Hanya untuk menampilkan menu; server tetap memeriksa Policy.
    const showApprovals =
        hasDailyWorkRole &&
        auth.user.permissions.includes('appointments.manage');
    // Item Dashboard menuju `staff.dashboard` hanya untuk izin `appointments.manage` (sama dengan syarat pengalihan
    // `/dashboard` D-123, D-124); lainnya tetap `/dashboard` agar tidak menuju halaman 403.
    const hasStaffDashboard = auth.user.permissions.includes(
        'appointments.manage',
    );
    // Pasien tanpa appointments.manage memakai "Beranda" di grup Pasien (D-137): item "Dashboard" (tujuan sama, /dashboard)
    // disembunyikan agar tidak ada dua item ke tujuan yang sama.
    const showPatientHome = showPatientGroup && !hasStaffDashboard;
    const dashboardItems = hasStaffDashboard
        ? todayNavItems.map((item) => ({ ...item, href: staffDashboard() }))
        : showPatientHome
          ? []
          : todayNavItems;
    // Item Daftar walk-in untuk role doctor/assistant (design/03 §2.1) DAN izin `appointments.manage` + `patients.manage`
    // (PatientPolicy::viewWalkIn, D-128, D-129 butir 3). Hanya untuk menampilkan menu; server tetap memeriksa Policy.
    const showWalkIn =
        showApprovals && auth.user.permissions.includes('patients.manage');
    // Item Antrean untuk role doctor/assistant (design/03 §2.1) DAN izin `queue.manage` (AppointmentPolicy::viewQueue,
    // D-148; `appointments.manage` tidak menggantikan), tanpa badge (D-149 butir 11). Hanya untuk menampilkan menu;
    // server tetap memeriksa Policy.
    const showQueue =
        hasDailyWorkRole && auth.user.permissions.includes('queue.manage');
    // Item Pasien untuk role doctor/assistant DAN izin `patients.manage` (PatientPolicy::viewAnyForStaff, D-132, D-133
    // butir 14). Satu grup "Pasien" bersama item pasien-akun (user ber-dua-peran tidak mendapat dua judul grup).
    // Hanya untuk menampilkan menu; server tetap memeriksa Policy.
    const showStaffPatients =
        hasDailyWorkRole && auth.user.permissions.includes('patients.manage');
    // Item Permintaan perubahan mengikuti MedicalChangeRequestPolicy::viewAny (D-176 a, D-177 d): dokter + medical-records.view
    // + medical-records.edit (badge "Permintaan perubahan N" = shared `pendingMedicalChangeRequestsCount`) ATAU asisten +
    // medical-records.view + medical-records.request-change (tanpa badge); multi-role satu item jalur dokter.
    // Hanya untuk menampilkan menu; server tetap memeriksa Policy.
    const canViewMedicalRecords = auth.user.permissions.includes(
        'medical-records.view',
    );
    const showDoctorChangeRequests =
        auth.user.roles.includes('doctor') &&
        canViewMedicalRecords &&
        auth.user.permissions.includes('medical-records.edit');
    const showAssistantChangeRequests =
        auth.user.roles.includes('assistant') &&
        canViewMedicalRecords &&
        auth.user.permissions.includes('medical-records.request-change');
    const changeRequestItems = [
        ...(showDoctorChangeRequests
            ? [
                  {
                      ...changeRequestsNavItem,
                      badge: pendingMedicalChangeRequestsCount,
                  },
              ]
            : []),
        ...(!showDoctorChangeRequests && showAssistantChangeRequests
            ? [changeRequestsNavItem]
            : []),
    ];
    const patientGroupItems = [
        ...(showPatientHome ? [patientHomeNavItem] : []),
        ...(showPatientGroup ? patientNavItems : []),
        ...(showStaffPatients ? [staffPatientNavItem] : []),
        ...changeRequestItems,
    ];
    const visibleTodayItems = [
        ...dashboardItems,
        ...(showApprovals
            ? [
                  {
                      title: 'Persetujuan',
                      href: approvals(),
                      icon: ListChecks,
                      testId: 'nav-approvals',
                      badge: pendingApprovalsCount,
                  },
              ]
            : []),
        ...(showQueue
            ? [
                  {
                      title: 'Antrean',
                      href: queue(),
                      icon: ListOrdered,
                      testId: 'nav-queue',
                  },
              ]
            : []),
        ...(showWalkIn
            ? [
                  {
                      title: 'Daftar walk-in',
                      href: walkIn(),
                      icon: UserPlus,
                      testId: 'nav-walk-in',
                  },
              ]
            : []),
    ];
    // Menu Asisten mengikuti DoctorAssistantInvitePolicy: role `doctor` DAN izin `assistants.manage` (D-83, D-84); Delegasi
    // memakai syarat yang sama (MedicalEditDelegationPolicy::viewAny, D-170, D-171).
    // Hanya untuk menampilkan menu; server tetap memeriksa Policy.
    const showDoctorGroup =
        auth.user.roles.includes('doctor') &&
        auth.user.permissions.includes('assistants.manage');
    // Asisten melihat item Delegasi untuk meminta izin edit (design/03 §2.1): role `assistant` DAN izin
    // `medical-records.request-change` (jalur asisten MedicalEditDelegationPolicy::viewAny, D-173, D-174). Badge
    // "Delegasi N" = shared `pendingDelegationRequestsCount`, hanya jalur dokter (D-174); multi-role mendapat satu item.
    // Hanya untuk menampilkan menu; server tetap memeriksa Policy.
    const showAssistantDelegations =
        auth.user.roles.includes('assistant') &&
        auth.user.permissions.includes('medical-records.request-change');
    const doctorGroupItems = [
        ...(showDoctorGroup
            ? [
                  assistantsNavItem,
                  {
                      ...delegationsNavItem,
                      badge: pendingDelegationRequestsCount,
                  },
              ]
            : []),
        ...(!showDoctorGroup && showAssistantDelegations
            ? [delegationsNavItem]
            : []),
    ];
    // Menu Pengguna mengikuti UserPolicy (`users.manage`), Cabang dan Dokter mengikuti BranchPolicy/DoctorPolicy
    // (`branches.manage`), Pengaturan sistem mengikuti SystemSettingPolicy (`settings.manage`), tanpa syarat role
    // (D-76, D-77, D-78, D-80, D-81, D-108, D-109). Grup tampil bila ada item yang boleh dilihat.
    // Hanya untuk menampilkan menu; server tetap memeriksa Policy.
    const isBranchAdmin =
        auth.user.roles.includes('admin') &&
        !auth.user.roles.includes('superadmin');
    const visibleAdminItems = adminNavItems.filter(
        (item) =>
            auth.user.permissions.includes(item.permission) &&
            !(isBranchAdmin && 'hideForBranchAdmin' in item),
    );

    return (
        <Sidebar collapsible="icon">
            {!isMobile && (
                <SidebarHeader className="px-4 pt-2 pb-4">
                    <SidebarTrigger />
                </SidebarHeader>
            )}

            <SidebarContent className={isMobile ? 'pt-4' : undefined}>
                {onboardingMode ? (
                    <OnboardingNav />
                ) : (
                    <>
                        {visibleTodayItems.length > 0 && (
                            <NavMain
                                label="Hari ini"
                                items={visibleTodayItems}
                            />
                        )}
                        {patientGroupItems.length > 0 && (
                            <NavMain label="Pasien" items={patientGroupItems} />
                        )}
                        {practiceGroupItems.length > 0 && (
                            <NavMain
                                label="Praktik"
                                items={practiceGroupItems}
                            />
                        )}
                        {doctorGroupItems.length > 0 && (
                            <NavMain label="Dokter" items={doctorGroupItems} />
                        )}
                        {visibleAdminItems.length > 0 && (
                            <NavMain
                                label="Administrasi"
                                items={visibleAdminItems}
                            />
                        )}
                    </>
                )}
            </SidebarContent>

            <SidebarFooter className="px-0 pb-4">
                <NavAccount showSettings={!onboardingMode} />
            </SidebarFooter>
        </Sidebar>
    );
}
