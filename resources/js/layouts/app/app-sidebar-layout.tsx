import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { AppTopBar } from '@/components/app-top-bar';
import { Breadcrumbs } from '@/components/breadcrumbs';
import type { AppLayoutProps } from '@/types';

/**
 * Kerangka aplikasi design/03-layout-navigation.md §2 (desktop) dan §3.2 (<1024px).
 * Lembar konten §2.3: putih, radius 24px (ponsel) / 28px (≥768px), tanpa border, bayangan sheet; gutter & padding design/02-design-tokens-ukuran.md §7.1.
 */
export default function AppSidebarLayout({
    children,
    breadcrumbs = [],
}: AppLayoutProps) {
    return (
        <AppShell variant="sidebar">
            <AppTopBar breadcrumbs={breadcrumbs} />
            <div className="flex flex-1">
                <AppSidebar />
                <AppContent
                    variant="sidebar"
                    className="overflow-x-clip px-2 pb-2 md:px-4 md:pb-4 lg:pr-5 lg:pb-5 lg:pl-1"
                >
                    <div
                        data-test="content-sheet"
                        className="flex flex-1 flex-col gap-6 rounded-3xl bg-card p-4 shadow-sheet md:gap-8 md:rounded-sheet md:p-6 lg:p-8"
                    >
                        {/* design/03-layout-navigation.md §5 butir 1: breadcrumb hanya untuk kedalaman ≥ 2. */}
                        {breadcrumbs.length >= 2 && (
                            <Breadcrumbs breadcrumbs={breadcrumbs} />
                        )}
                        {children}
                    </div>
                </AppContent>
            </div>
        </AppShell>
    );
}
