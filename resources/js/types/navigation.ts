import type { InertiaLinkProps } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';

export type BreadcrumbItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
};

export type NavItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon?: LucideIcon | null;
    isActive?: boolean;
    /** Hitungan antrean pekerjaan di kanan label, badge neutral (design/03-layout-navigation-sidebar.md §2.1, D-122); tidak tampil bila 0/kosong. */
    badge?: number;
    /** Awalan path tambahan yang juga membuat item aktif (mis. halaman detail di bawah menu, D-192 a). */
    activePrefixes?: string[];
    /** `false` = halaman tidak dimuat sebelum diklik; bawaannya prefetch saat kursor diarahkan. */
    prefetch?: boolean;
};
