import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { useState } from 'react';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuAction,
    SidebarMenuBadge,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuSub,
    SidebarMenuSubButton,
    SidebarMenuSubItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn } from '@/lib/utils';
import type { NavItem } from '@/types';

export type NavLeaf = NavItem & { testId: string };

/** Induk menu bersarang (D-262); tanpa `href` (izin halamannya tidak ada) ia hanya tombol pembuka. */
export type NavParent = Omit<NavLeaf, 'href'> & {
    href?: NavLeaf['href'];
    children: NavLeaf[];
};

export type NavEntry = NavLeaf | NavParent;

type Props = {
    label: string;
    items: NavEntry[];
};

function useIsNavActive() {
    const { isCurrentUrl } = useCurrentUrl();

    return (item: NavEntry) =>
        item.href !== undefined &&
        (isCurrentUrl(item.href) ||
            (item.activePrefixes ?? []).some((prefix) =>
                isCurrentUrl(prefix, undefined, true),
            ));
}

const ariaLabelOf = (title: string, badge: number) =>
    badge > 0 ? `${title}, ${badge} menunggu` : title;

// Hitungan antrean pekerjaan: badge neutral, bukan merah (design/03-layout-navigation-sidebar.md §2.1, D-122).
function NavBadge({
    testId,
    count,
    className,
}: {
    testId: string;
    count: number;
    className?: string;
}) {
    return (
        <SidebarMenuBadge
            data-test={`${testId}-badge`}
            className={cn(
                'right-2 rounded-full bg-muted text-neutral-foreground peer-hover/menu-button:text-neutral-foreground peer-data-[active=true]/menu-button:text-neutral-foreground',
                className,
            )}
        >
            {count}
        </SidebarMenuBadge>
    );
}

function NavLeafItem({ item }: { item: NavLeaf }) {
    const isActive = useIsNavActive();
    const { setOpenMobile } = useSidebar();
    const badge = item.badge ?? 0;

    return (
        <SidebarMenuItem>
            <SidebarMenuButton
                asChild
                isActive={isActive(item)}
                tooltip={{ children: item.title }}
                // Ruang kanan untuk badge agar label panjang terpotong rapi, tidak tertimpa (D-177).
                className={badge > 0 ? 'pr-8' : undefined}
            >
                <Link
                    href={item.href}
                    prefetch={item.prefetch ?? true}
                    aria-label={ariaLabelOf(item.title, badge)}
                    data-test={item.testId}
                    onClick={() => setOpenMobile(false)}
                >
                    {item.icon && <item.icon />}
                    <span>{item.title}</span>
                </Link>
            </SidebarMenuButton>
            {badge > 0 && (
                <NavBadge
                    testId={item.testId}
                    count={badge}
                    className="peer-data-[size=default]/menu-button:top-3 lg:peer-data-[size=default]/menu-button:top-2.5"
                />
            )}
        </SidebarMenuItem>
    );
}

function NavChildItem({ item }: { item: NavLeaf }) {
    const isActive = useIsNavActive();
    const { setOpenMobile } = useSidebar();
    const badge = item.badge ?? 0;

    return (
        <SidebarMenuSubItem>
            <SidebarMenuSubButton
                asChild
                isActive={isActive(item)}
                className={badge > 0 ? 'pr-8' : undefined}
            >
                <Link
                    href={item.href}
                    prefetch={item.prefetch ?? true}
                    aria-label={ariaLabelOf(item.title, badge)}
                    data-test={item.testId}
                    onClick={() => setOpenMobile(false)}
                >
                    {item.icon && <item.icon />}
                    <span>{item.title}</span>
                </Link>
            </SidebarMenuSubButton>
            {badge > 0 && (
                <NavBadge
                    testId={item.testId}
                    count={badge}
                    className="top-1/2 -translate-y-1/2"
                />
            )}
        </SidebarMenuSubItem>
    );
}

/**
 * Induk menu bersarang (D-262): tautan ke halamannya + tombol chevron `aria-expanded`; tanpa izin halaman ia hanya
 * tombol pembuka. Anak dirender saat terbuka: otomatis bila induk atau anak aktif, atau dibuka/ditutup pengguna.
 * Tertutup, badge anak digabung di induk.
 */
function NavParentItem({ item }: { item: NavParent }) {
    const isActive = useIsNavActive();
    const { setOpenMobile } = useSidebar();
    const [openedByUser, setOpenedByUser] = useState<boolean | null>(null);
    const { children, href } = item;
    const open = openedByUser ?? (isActive(item) || children.some(isActive));
    const toggle = () => setOpenedByUser(!open);
    const badge = open
        ? 0
        : children.reduce((total, child) => total + (child.badge ?? 0), 0);
    const buttonProps = {
        isActive: isActive(item),
        tooltip: { children: item.title },
        // Ruang kanan untuk chevron dan badge gabungan agar label terpotong rapi.
        className:
            badge > 0
                ? 'group-has-data-[sidebar=menu-action]/menu-item:pr-14'
                : undefined,
    };

    return (
        <SidebarMenuItem>
            {href === undefined ? (
                <SidebarMenuButton
                    {...buttonProps}
                    type="button"
                    aria-expanded={open}
                    aria-label={ariaLabelOf(item.title, badge)}
                    data-test={item.testId}
                    onClick={toggle}
                >
                    {item.icon && <item.icon />}
                    <span>{item.title}</span>
                </SidebarMenuButton>
            ) : (
                <SidebarMenuButton asChild {...buttonProps}>
                    <Link
                        href={href}
                        prefetch={item.prefetch ?? true}
                        aria-label={ariaLabelOf(item.title, badge)}
                        data-test={item.testId}
                        onClick={() => {
                            setOpenedByUser(true);
                            setOpenMobile(false);
                        }}
                    >
                        {item.icon && <item.icon />}
                        <span>{item.title}</span>
                    </Link>
                </SidebarMenuButton>
            )}
            <SidebarMenuAction
                data-test={`${item.testId}-toggle`}
                aria-expanded={open}
                aria-label={`${open ? 'Tutup' : 'Buka'} submenu ${item.title}`}
                // Tanpa tautan, tombol utama sudah membuka: chevron hanya pelengkap pointer.
                tabIndex={href === undefined ? -1 : undefined}
                onClick={toggle}
            >
                <ChevronRight className={open ? 'rotate-90' : undefined} />
            </SidebarMenuAction>
            {badge > 0 && (
                <NavBadge
                    testId={item.testId}
                    count={badge}
                    className="right-9 peer-data-[size=default]/menu-button:top-3 lg:peer-data-[size=default]/menu-button:top-2.5"
                />
            )}
            {open && (
                <SidebarMenuSub>
                    {children.map((child) => (
                        <NavChildItem key={child.title} item={child} />
                    ))}
                </SidebarMenuSub>
            )}
        </SidebarMenuItem>
    );
}

export function NavMain({ label, items }: Props) {
    // Grup berisi satu item tingkat atas tanpa judul; daftarnya tetap bernama untuk pembaca layar (D-262).
    const hideTitle = items.length === 1;

    return (
        <SidebarGroup className="px-3 py-0">
            {!hideTitle && <SidebarGroupLabel>{label}</SidebarGroupLabel>}
            <SidebarMenu aria-label={hideTitle ? label : undefined}>
                {items.map((item) =>
                    'children' in item ? (
                        <NavParentItem key={item.title} item={item} />
                    ) : (
                        <NavLeafItem key={item.title} item={item} />
                    ),
                )}
            </SidebarMenu>
        </SidebarGroup>
    );
}
