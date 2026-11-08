import { usePage } from '@inertiajs/react';
import { LayoutGrid, UsersRound } from 'lucide-react';
import { NavAccount } from '@/components/nav-account';
import { NavMain } from '@/components/nav-main';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarTrigger,
    useSidebar,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { index as familyMembers } from '@/routes/patient/family-members';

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
 * Grup "Pasien" (design/03 §2.1, DL-57 a): hanya tujuan yang halamannya sudah ada (Keluarga);
 * Beranda, Daftar, Riwayat, Kontrol ditambahkan di tiket yang membuat halamannya.
 */
const patientNavItems = [
    {
        title: 'Keluarga',
        href: familyMembers(),
        icon: UsersRound,
        testId: 'nav-family-members',
    },
];

export function AppSidebar() {
    const { isMobile } = useSidebar();
    const { auth } = usePage().props;
    // Menu Keluarga mengikuti PatientPolicy: role `patient` DAN izin `appointments.book-own` (D-73).
    // Hanya untuk menampilkan menu; server tetap memeriksa Policy di tiap endpoint.
    const showPatientGroup =
        auth.user.roles.includes('patient') &&
        auth.user.permissions.includes('appointments.book-own');

    return (
        <Sidebar collapsible="icon">
            {!isMobile && (
                <SidebarHeader className="px-4 pt-2 pb-4">
                    <SidebarTrigger />
                </SidebarHeader>
            )}

            <SidebarContent className={isMobile ? 'pt-4' : undefined}>
                <NavMain label="Hari ini" items={todayNavItems} />
                {showPatientGroup && (
                    <NavMain label="Pasien" items={patientNavItems} />
                )}
            </SidebarContent>

            <SidebarFooter className="px-0 pb-4">
                <NavAccount />
            </SidebarFooter>
        </Sidebar>
    );
}
