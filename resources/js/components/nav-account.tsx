import { Link, router } from '@inertiajs/react';
import { LogOut, Settings } from 'lucide-react';
import {
    SidebarGroup,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useMobileNavigation } from '@/hooks/use-mobile-navigation';
import { logout } from '@/routes';
import { edit } from '@/routes/profile';

/**
 * Bawah sidebar: "Pengaturan akun" dan "Keluar" (design/03 §2.1). Kerangka onboarding hanya "Keluar"
 * (design/03 §8, D-94 A2).
 */
export function NavAccount({
    showSettings = true,
}: {
    showSettings?: boolean;
}) {
    const { isCurrentUrl } = useCurrentUrl();
    const { setOpenMobile } = useSidebar();
    const cleanup = useMobileNavigation();

    const handleLogout = () => {
        cleanup();
        router.flushAll();
    };

    return (
        <SidebarGroup className="px-3 py-0">
            <SidebarMenu>
                {showSettings && (
                    <SidebarMenuItem>
                        <SidebarMenuButton
                            asChild
                            isActive={isCurrentUrl(edit())}
                            tooltip={{ children: 'Pengaturan akun' }}
                        >
                            <Link
                                href={edit()}
                                prefetch
                                aria-label="Pengaturan akun"
                                data-test="nav-account-settings"
                                onClick={() => setOpenMobile(false)}
                            >
                                <Settings />
                                <span>Pengaturan akun</span>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                )}
                <SidebarMenuItem>
                    <SidebarMenuButton asChild tooltip={{ children: 'Keluar' }}>
                        <Link
                            href={logout()}
                            as="button"
                            aria-label="Keluar"
                            data-test="nav-logout"
                            onClick={handleLogout}
                        >
                            <LogOut />
                            <span>Keluar</span>
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarGroup>
    );
}
