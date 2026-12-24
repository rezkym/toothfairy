import { usePage } from '@inertiajs/react';
import type { NavEntry, NavLeaf } from '@/components/nav-main';
import {
    approvalsNavItem,
    assistantsNavItem,
    auditLogNavItem,
    bookingNavItem,
    branchesNavItem,
    changeRequestsNavItem,
    consentTextsNavItem,
    dashboardNavItem,
    delegationsNavItem,
    doctorsNavItem,
    familyMembersNavItem,
    followUpsNavItem,
    patientHomeNavItem,
    queueNavItem,
    reportsNavItem,
    schedulesNavItem,
    sessionsNavItem,
    settingsNavItem,
    staffPatientsNavItem,
    toothConditionsNavItem,
    treatmentsNavItem,
    usersNavItem,
    visitsNavItem,
    walkInNavItem,
    whatsappNavItem,
} from '@/components/nav-items';
import type { PermissionNavLeaf } from '@/components/nav-items';
import { dashboard as staffDashboard } from '@/routes/staff';
import { index as delegations } from '@/routes/staff/delegations';

export type NavGroup = { label: string; items: NavEntry[] };

type NavAccess = {
    roles: string[];
    permissions: string[];
    canWalkIn: boolean;
    pendingApprovals: number;
    pendingDelegationRequests: number;
    pendingChangeRequests: number;
};

const can = (access: NavAccess, permission: string) =>
    access.permissions.includes(permission);
const hasRole = (access: NavAccess, role: string) =>
    access.roles.includes(role);

// Menu kerja harian: role doctor, assistant, atau admin (Admin cabang, D-242 butir 2) + izin. Admin tanpa cabang menerima
// `permissions: []` dari server (D-244 butir 3), jadi tidak butuh prop "punya cabang".
const canDailyWork = (access: NavAccess, permission: string) =>
    (hasRole(access, 'doctor') ||
        hasRole(access, 'assistant') ||
        hasRole(access, 'admin')) &&
    can(access, permission);

// Superadmin membaca data pasien dan data medis, tetapi tidak punya menu kerja harian lain (D-1016).
const superadminCan = (access: NavAccess, permission: string) =>
    hasRole(access, 'superadmin') && can(access, permission);

// Item pasien mengikuti PatientPolicy: role `patient` DAN izin `appointments.book-own` (D-73).
const isPatientAccount = (access: NavAccess) =>
    hasRole(access, 'patient') && can(access, 'appointments.book-own');

// Pasien tanpa `appointments.manage` memakai "Beranda" (D-137); pemilik izin itu dialihkan `/dashboard` ke staff.dashboard (D-124).
const showsPatientHome = (access: NavAccess) =>
    isPatientAccount(access) && !can(access, 'appointments.manage');

/**
 * Induk dengan anak (D-262): tampil bila halaman induk boleh ATAU minimal satu anak boleh; induk tanpa izin
 * halamannya kehilangan `href` (dirender sebagai tombol pembuka). Tanpa anak yang boleh = item biasa.
 */
function nest<P extends NavLeaf>(
    parent: P,
    parentVisible: boolean,
    children: NavLeaf[],
): NavEntry[] {
    if (children.length > 0) {
        return [
            {
                ...parent,
                href: parentVisible ? parent.href : undefined,
                children,
            },
        ];
    }

    return parentVisible ? [parent] : [];
}

const visibleBy = (access: NavAccess, items: PermissionNavLeaf[]) =>
    items.filter((item) => can(access, item.permission));

function dashboardEntries(access: NavAccess): NavEntry[] {
    if (can(access, 'appointments.manage')) {
        return [{ ...dashboardNavItem, href: staffDashboard() }];
    }

    return showsPatientHome(access) ? [] : [dashboardNavItem];
}

// Persetujuan: izin `appointments.manage` (D-122); Daftar walk-in: peran harian + `can_walk_in` dari server, yang memuat izin
// `appointments.manage` + `patients.manage` dan mengecualikan dokter (D-129, D-266); Antrean: `queue.manage` (D-149).
function todayEntries(access: NavAccess): NavEntry[] {
    const showApprovals = canDailyWork(access, 'appointments.manage');

    return [
        ...dashboardEntries(access),
        ...(showApprovals
            ? [{ ...approvalsNavItem, badge: access.pendingApprovals }]
            : []),
        ...(canDailyWork(access, 'queue.manage') ? [queueNavItem] : []),
        ...(showApprovals && access.canWalkIn ? [walkInNavItem] : []),
    ];
}

// Permintaan perubahan mengikuti MedicalChangeRequestPolicy::viewAny (D-176 a, D-177 d): dokter + medical-records.view + .edit
// (dengan badge) ATAU asisten + medical-records.view + .request-change ATAU Superadmin + medical-records.view (tanpa badge);
// multi-role satu item jalur dokter.
function changeRequestEntries(access: NavAccess): NavLeaf[] {
    const canView = can(access, 'medical-records.view');
    // Memuat daftarnya sudah dicatat sebagai pembukaan data medis bagi Superadmin, jadi tidak di-prefetch (D-1016).
    const item = hasRole(access, 'superadmin')
        ? { ...changeRequestsNavItem, prefetch: false }
        : changeRequestsNavItem;

    if (
        hasRole(access, 'doctor') &&
        canView &&
        can(access, 'medical-records.edit')
    ) {
        return [{ ...item, badge: access.pendingChangeRequests }];
    }

    const isAssistantPath =
        hasRole(access, 'assistant') &&
        canView &&
        can(access, 'medical-records.request-change');

    return isAssistantPath || superadminCan(access, 'medical-records.view')
        ? [item]
        : [];
}

function patientEntries(access: NavAccess): NavEntry[] {
    return [
        ...(showsPatientHome(access) ? [patientHomeNavItem] : []),
        ...(isPatientAccount(access)
            ? [
                  bookingNavItem,
                  familyMembersNavItem,
                  ...nest(visitsNavItem, true, [followUpsNavItem]),
              ]
            : []),
        ...nest(
            staffPatientsNavItem,
            canDailyWork(access, 'patients.manage') ||
                superadminCan(access, 'patients.manage'),
            changeRequestEntries(access),
        ),
    ];
}

// Jadwal dan Sesi memakai izin sama (`schedules.manage`, D-91, D-102); Laporan hanya izin `reports.view`, tanpa syarat role (D-209 f, D-210).
function practiceEntries(access: NavAccess): NavEntry[] {
    const showSchedules = canDailyWork(access, 'schedules.manage');

    return [
        ...nest(
            schedulesNavItem,
            showSchedules,
            showSchedules ? [sessionsNavItem] : [],
        ),
        ...(can(access, 'reports.view') ? [reportsNavItem] : []),
    ];
}

// Asisten dan Delegasi dokter memakai `assistants.manage` (D-83, D-84, D-171); asisten dengan `medical-records.request-change`
// melihat Delegasi sendiri tanpa induk dan tanpa badge (D-173, D-174); multi-role mendapat satu item jalur dokter. Bila ada
// permintaan menunggu, item dokter membuka tab Permintaan (`?tab=permintaan`, tab bergaris di semua lebar, D-333); tanpa permintaan href polos.
function doctorEntries(access: NavAccess): NavEntry[] {
    if (hasRole(access, 'doctor') && can(access, 'assistants.manage')) {
        const pending = access.pendingDelegationRequests;

        return nest(assistantsNavItem, true, [
            {
                ...delegationsNavItem,
                ...(pending > 0
                    ? { href: delegations({ query: { tab: 'permintaan' } }) }
                    : {}),
                badge: pending,
            },
        ]);
    }

    return hasRole(access, 'assistant') &&
        can(access, 'medical-records.request-change')
        ? [delegationsNavItem]
        : [];
}

// Admin cabang membuka Pengaturan sistem dengan anak Bank tindakan dan WhatsApp [D-891, D-1004].
const isBranchAdmin = (access: NavAccess) =>
    hasRole(access, 'admin') && can(access, branchesNavItem.permission);

// Tiap item Administrasi punya izin sendiri tanpa syarat role (D-76..D-81, D-109, D-203, D-215, D-217, D-219); pengecualian Pengaturan sistem di atas.
function adminEntries(access: NavAccess): NavEntry[] {
    return [
        ...visibleBy(access, [usersNavItem]),
        ...nest(
            branchesNavItem,
            can(access, branchesNavItem.permission),
            visibleBy(access, [doctorsNavItem]),
        ),
        ...nest(
            settingsNavItem,
            can(access, settingsNavItem.permission) || isBranchAdmin(access),
            [
                ...visibleBy(access, [toothConditionsNavItem]),
                ...(can(access, treatmentsNavItem.permission) ||
                isBranchAdmin(access)
                    ? [treatmentsNavItem]
                    : []),
                ...visibleBy(access, [consentTextsNavItem]),
                ...(can(access, whatsappNavItem.permission) ||
                isBranchAdmin(access)
                    ? [whatsappNavItem]
                    : []),
            ],
        ),
        ...visibleBy(access, [auditLogNavItem]),
    ];
}

/** Grup menu tidak kosong, urut D-112: Hari ini, Pasien, Praktik, Dokter, Administrasi. */
export function useNavGroups(): NavGroup[] {
    const {
        auth,
        pendingApprovalsCount,
        pendingDelegationRequestsCount,
        pendingMedicalChangeRequestsCount,
    } = usePage().props;
    const access: NavAccess = {
        roles: auth.user.roles,
        permissions: auth.user.permissions,
        canWalkIn: auth.user.can_walk_in,
        pendingApprovals: pendingApprovalsCount,
        pendingDelegationRequests: pendingDelegationRequestsCount,
        pendingChangeRequests: pendingMedicalChangeRequestsCount,
    };

    return [
        { label: 'Hari ini', items: todayEntries(access) },
        { label: 'Pasien', items: patientEntries(access) },
        { label: 'Praktik', items: practiceEntries(access) },
        { label: 'Dokter', items: doctorEntries(access) },
        { label: 'Administrasi', items: adminEntries(access) },
    ].filter((group) => group.items.length > 0);
}
