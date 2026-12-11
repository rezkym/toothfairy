import type { Page, SharedPageProps } from '@inertiajs/core';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import PatientLayout from '@/layouts/patient-layout';
import PublicLayout from '@/layouts/public-layout';
import SettingsLayout from '@/layouts/settings/layout';

/** Role petugas (domains/02-access-organization/spec.md §6.2): akun yang memegang salah satunya tetap memakai kerangka petugas. */
const STAFF_ROLES = ['doctor', 'assistant', 'admin', 'superadmin'];

/** Akun berperan pasien tanpa role petugas memakai kerangka pasien di halaman pengaturan akun (D-260). */
function isPatientOnly(page: Page): boolean {
    // Callback `layout` Inertia bertipe Page polos; prop bersama dipastikan ada oleh HandleInertiaRequests.
    const { auth } = (page as unknown as Page<SharedPageProps>).props;
    const roles = auth?.user?.roles ?? [];

    return (
        roles.includes('patient') &&
        !roles.some((role) => STAFF_ROLES.includes(role))
    );
}

/** Kerangka halaman dari nama halaman Inertia (design/03-layout-navigation.md §1, §3.1). */
export function resolveLayout(name: string, page: Page) {
    switch (true) {
        case name.startsWith('auth/'):
            return AuthLayout;
        case name.startsWith('patient/'):
            return PatientLayout;
        case name.startsWith('public/'):
            return PublicLayout;
        case name.startsWith('settings/'):
            return [
                isPatientOnly(page) ? PatientLayout : AppLayout,
                SettingsLayout,
            ];
        default:
            return AppLayout;
    }
}
