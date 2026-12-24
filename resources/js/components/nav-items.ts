import {
    BriefcaseMedical,
    Building2,
    CalendarCheck2,
    CalendarClock,
    CalendarPlus,
    ChartColumn,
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
import type { NavLeaf } from '@/components/nav-main';
import { dashboard } from '@/routes';
import { index as auditLog } from '@/routes/admin/audit-log';
import { index as branches } from '@/routes/admin/branches';
import { index as consentTexts } from '@/routes/admin/consent-texts';
import { index as doctors } from '@/routes/admin/doctors';
import { index as settings } from '@/routes/admin/settings';
import { index as toothConditions } from '@/routes/admin/tooth-conditions';
import { index as treatments } from '@/routes/admin/treatments';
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
import { index as patients } from '@/routes/staff/patients';
import { show as queue } from '@/routes/staff/queue';
import { index as reports } from '@/routes/staff/reports';
import { index as schedules } from '@/routes/staff/schedules';
import { index as sessions } from '@/routes/staff/sessions';
import { create as walkIn } from '@/routes/staff/walk-in';

/** Item yang tampil menurut izin pada `auth.user.permissions` (tanpa syarat role). */
export type PermissionNavLeaf = NavLeaf & { permission: string };

/**
 * Definisi item menu (design/03-layout-navigation-sidebar.md §2.1, D-262). Susunan induk-anak dan syarat tampil ada di `nav-groups.ts`;
 * hanya visibilitas menu, server tetap memeriksa Policy.
 */
export const dashboardNavItem: NavLeaf = {
    title: 'Dashboard',
    href: dashboard(),
    icon: LayoutGrid,
    testId: 'nav-dashboard',
};

export const approvalsNavItem: NavLeaf = {
    title: 'Persetujuan',
    href: approvals(),
    icon: ListChecks,
    testId: 'nav-approvals',
};

export const queueNavItem: NavLeaf = {
    title: 'Antrean',
    href: queue(),
    icon: ListOrdered,
    testId: 'nav-queue',
};

export const walkInNavItem: NavLeaf = {
    title: 'Daftar walk-in',
    href: walkIn(),
    icon: UserPlus,
    testId: 'nav-walk-in',
};

export const patientHomeNavItem: NavLeaf = {
    title: 'Beranda',
    href: dashboard(),
    icon: House,
    testId: 'nav-patient-home',
};

export const bookingNavItem: NavLeaf = {
    title: 'Daftar',
    href: booking(),
    icon: CalendarPlus,
    testId: 'nav-booking',
};

export const familyMembersNavItem: NavLeaf = {
    title: 'Keluarga',
    href: familyMembers(),
    icon: UsersRound,
    testId: 'nav-family-members',
};

export const visitsNavItem: NavLeaf = {
    title: 'Riwayat',
    href: visits(),
    icon: History,
    testId: 'nav-patient-visits',
    activePrefixes: ['/visits/'],
};

export const followUpsNavItem: NavLeaf = {
    title: 'Kontrol',
    href: followUps(),
    icon: CalendarClock,
    testId: 'nav-patient-follow-ups',
};

export const staffPatientsNavItem: NavLeaf = {
    title: 'Pasien',
    href: patients(),
    icon: Users,
    testId: 'nav-patients',
};

export const changeRequestsNavItem: NavLeaf = {
    title: 'Permintaan perubahan',
    href: changeRequests(),
    icon: FilePenLine,
    testId: 'nav-change-requests',
};

export const schedulesNavItem: NavLeaf = {
    title: 'Jadwal',
    href: schedules(),
    icon: CalendarClock,
    testId: 'nav-practice-schedules',
};

export const sessionsNavItem: NavLeaf = {
    title: 'Sesi',
    href: sessions(),
    icon: CalendarCheck2,
    testId: 'nav-practice-sessions',
};

export const reportsNavItem: NavLeaf = {
    title: 'Laporan',
    href: reports(),
    icon: ChartColumn,
    testId: 'nav-practice-reports',
};

export const assistantsNavItem: NavLeaf = {
    title: 'Asisten',
    href: assistants(),
    icon: UserRoundCheck,
    testId: 'nav-doctor-assistants',
};

export const delegationsNavItem: NavLeaf = {
    title: 'Delegasi',
    href: delegations(),
    icon: KeyRound,
    testId: 'nav-doctor-delegations',
};

export const usersNavItem: PermissionNavLeaf = {
    title: 'Pengguna',
    href: users(),
    icon: UserCog,
    testId: 'nav-admin-users',
    permission: 'users.manage',
};

export const branchesNavItem: PermissionNavLeaf = {
    title: 'Cabang',
    href: branches(),
    icon: Building2,
    testId: 'nav-admin-branches',
    permission: 'branches.manage',
};

export const doctorsNavItem: PermissionNavLeaf = {
    title: 'Dokter',
    href: doctors(),
    icon: Stethoscope,
    testId: 'nav-admin-doctors',
    permission: 'branches.manage',
};

export const settingsNavItem: PermissionNavLeaf = {
    title: 'Pengaturan sistem',
    href: settings(),
    icon: SlidersHorizontal,
    testId: 'nav-admin-settings',
    permission: 'settings.manage',
};

// Lucide tidak punya ikon gigi (D-215 f).
export const toothConditionsNavItem: PermissionNavLeaf = {
    title: 'Kondisi gigi',
    href: toothConditions(),
    icon: Smile,
    testId: 'nav-admin-tooth-conditions',
    permission: 'settings.manage',
};

export const treatmentsNavItem: PermissionNavLeaf = {
    title: 'Bank tindakan',
    href: treatments(),
    icon: BriefcaseMedical,
    testId: 'nav-admin-treatments',
    permission: 'settings.manage',
};

export const consentTextsNavItem: PermissionNavLeaf = {
    title: 'Teks persetujuan',
    href: consentTexts(),
    icon: ScrollText,
    testId: 'nav-admin-consent-texts',
    permission: 'consent-texts.manage',
    activePrefixes: ['/admin/consent-texts/'],
};

export const whatsappNavItem: PermissionNavLeaf = {
    title: 'WhatsApp',
    href: whatsapp(),
    icon: MessageCircle,
    testId: 'nav-admin-whatsapp',
    permission: 'whatsapp.manage',
    activePrefixes: ['/admin/whatsapp/'],
};

export const auditLogNavItem: PermissionNavLeaf = {
    title: 'Audit log',
    href: auditLog(),
    icon: FileClock,
    testId: 'nav-admin-audit-log',
    permission: 'audit-log.view',
};
