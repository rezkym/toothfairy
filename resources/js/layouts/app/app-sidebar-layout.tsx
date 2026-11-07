import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { AppTopBar } from '@/components/app-top-bar';
import { Breadcrumbs } from '@/components/breadcrumbs';
import type { AppLayoutProps } from '@/types';

/**
 * Kerangka aplikasi design/03 §2 (desktop) dan §4 (<1024px).
 * Lembar konten §2.3: putih, radius 24, border; gutter & padding design/02 §7.1.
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
                    className="overflow-x-clip md:px-4 md:pb-4 lg:pr-6 lg:pb-6 lg:pl-0"
                >
                    <div
                        data-test="content-sheet"
                        className="flex flex-1 flex-col gap-6 bg-card p-4 md:gap-8 md:rounded-3xl md:border md:border-border md:p-6 lg:p-8"
                    >
                        {/* design/03 §5 butir 1: breadcrumb hanya untuk kedalaman ≥ 2. */}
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
