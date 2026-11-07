import { LayoutGrid } from 'lucide-react';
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

export function AppSidebar() {
    const { isMobile } = useSidebar();

    return (
        <Sidebar collapsible="icon">
            {!isMobile && (
                <SidebarHeader className="px-4 pt-2 pb-4">
                    <SidebarTrigger />
                </SidebarHeader>
            )}

            <SidebarContent className={isMobile ? 'pt-4' : undefined}>
                <NavMain label="Hari ini" items={todayNavItems} />
            </SidebarContent>

            <SidebarFooter className="px-0 pb-4">
                <NavAccount />
            </SidebarFooter>
        </Sidebar>
    );
}
