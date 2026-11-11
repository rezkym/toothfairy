import { useIsMobile } from '@/hooks/use-mobile';
import AppSidebarLayout from '@/layouts/app/app-sidebar-layout';
import PatientMobileLayout from '@/layouts/patient/patient-mobile-layout';
import type { AppLayoutProps } from '@/types';

/**
 * Kerangka pasien (design/03 §1, §3; DL-49): <1024px top bar + bottom nav, ≥1024px kerangka aplikasi.
 * Belum dipasang ke halaman mana pun (D-47 butir 1): dipasang di microtask halaman pasien pertama.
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
