import { Link, usePage } from '@inertiajs/react';
import { ClipboardCheck } from 'lucide-react';
import { NavMain } from '@/components/nav-main';
import { useNavGroups } from '@/components/nav-groups';
import { isOnboardingPage } from '@/components/onboarding/onboarding-options';
import {
    Sidebar,
    SidebarContent,
    SidebarGroup,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarTrigger,
    useSidebar,
} from '@/components/ui/sidebar';
import { index as onboarding } from '@/routes/staff/onboarding';

/**
 * Kerangka onboarding (design/03-layout-navigation.md §8, D-94 A1): selama di `staff/onboarding/show` sidebar hanya berisi
 * "Onboarding" (selalu aktif, tanpa judul grup); "Keluar" lewat menu avatar (D-262). Gerbang D-92 tetap menjaga
 * akses di server.
 */
function OnboardingNav() {
    const { setOpenMobile } = useSidebar();

    return (
        <SidebarGroup className="px-4 py-0">
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton
                        asChild
                        isActive
                        tooltip={{ children: 'Onboarding' }}
                    >
                        <Link
                            href={onboarding()}
                            aria-label="Onboarding"
                            data-test="nav-onboarding"
                            onClick={() => setOpenMobile(false)}
                        >
                            <ClipboardCheck />
                            <span>Onboarding</span>
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarGroup>
    );
}

/** Isi menu per grup mengikuti design/03-layout-navigation-sidebar.md §2.1 dan pohon D-262 (`nav-groups.ts`). */
function GroupedNav() {
    return useNavGroups().map((group) => (
        <NavMain key={group.label} label={group.label} items={group.items} />
    ));
}

export function AppSidebar() {
    const { isMobile } = useSidebar();
    const onboardingMode = isOnboardingPage(usePage().component);

    return (
        <Sidebar collapsible="icon">
            {!isMobile && (
                <SidebarHeader className="px-3 pt-2 pb-4">
                    <SidebarTrigger />
                </SidebarHeader>
            )}

            <SidebarContent className={isMobile ? 'pt-4' : undefined}>
                {onboardingMode ? <OnboardingNav /> : <GroupedNav />}
            </SidebarContent>
        </Sidebar>
    );
}
