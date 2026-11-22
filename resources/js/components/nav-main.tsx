import { Link } from '@inertiajs/react';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuBadge,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import type { NavItem } from '@/types';

type Props = {
    label: string;
    items: (NavItem & { testId: string })[];
};

export function NavMain({ label, items }: Props) {
    const { isCurrentUrl } = useCurrentUrl();
    const { setOpenMobile } = useSidebar();

    return (
        <SidebarGroup className="px-3 py-0">
            <SidebarGroupLabel>{label}</SidebarGroupLabel>
            <SidebarMenu>
                {items.map((item) => {
                    const hasBadge = item.badge !== undefined && item.badge > 0;

                    return (
                        <SidebarMenuItem key={item.title}>
                            <SidebarMenuButton
                                asChild
                                isActive={
                                    isCurrentUrl(item.href) ||
                                    (item.activePrefixes ?? []).some((prefix) =>
                                        isCurrentUrl(prefix, undefined, true),
                                    )
                                }
                                tooltip={{ children: item.title }}
                                // Ruang kanan untuk badge agar label panjang terpotong rapi, tidak tertimpa (D-177).
                                className={hasBadge ? 'pr-8' : undefined}
                            >
                                <Link
                                    href={item.href}
                                    prefetch
                                    aria-label={
                                        hasBadge
                                            ? `${item.title}, ${item.badge} menunggu`
                                            : item.title
                                    }
                                    data-test={item.testId}
                                    onClick={() => setOpenMobile(false)}
                                >
                                    {item.icon && <item.icon />}
                                    <span>{item.title}</span>
                                </Link>
                            </SidebarMenuButton>
                            {hasBadge && (
                                // Hitungan antrean pekerjaan: badge neutral, bukan merah (design/03 §2.1, D-122).
                                <SidebarMenuBadge
                                    data-test={`${item.testId}-badge`}
                                    className="right-2 rounded-full bg-muted text-neutral-foreground peer-hover/menu-button:text-neutral-foreground peer-data-[active=true]/menu-button:text-neutral-foreground peer-data-[size=default]/menu-button:top-3 lg:peer-data-[size=default]/menu-button:top-2.5"
                                >
                                    {item.badge}
                                </SidebarMenuBadge>
                            )}
                        </SidebarMenuItem>
                    );
                })}
            </SidebarMenu>
        </SidebarGroup>
    );
}
