import { useIsMobile } from '@/hooks/use-mobile';
import AppSidebarLayout from '@/layouts/app/app-sidebar-layout';
import PatientMobileLayout from '@/layouts/patient/patient-mobile-layout';
import type { AppLayoutProps } from '@/types';

/**
 * Kerangka pasien (design/03-layout-navigation.md §1, §3; DL-49): <1024px top bar + bottom nav, ≥1024px kerangka aplikasi.
 * Dipasang `resolve-layout.ts` untuk halaman `patient/*` dan `settings/*` akun pasien tanpa role petugas (D-71, D-260).
 */
export default function PatientLayout({
    children,
    breadcrumbs = [],
    backHref,
}: AppLayoutProps) {
    const isMobile = useIsMobile();

    if (isMobile) {
        return (
            <PatientMobileLayout breadcrumbs={breadcrumbs} backHref={backHref}>
                {children}
            </PatientMobileLayout>
        );
    }

    return (
        <AppSidebarLayout breadcrumbs={breadcrumbs}>
            {children}
        </AppSidebarLayout>
    );
}
