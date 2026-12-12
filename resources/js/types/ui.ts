import type { InertiaLinkProps } from '@inertiajs/react';
import type { ReactNode } from 'react';
import type { BreadcrumbItem } from '@/types/navigation';

export type AppLayoutProps = {
    children: ReactNode;
    breadcrumbs?: BreadcrumbItem[];
    /** Tujuan tombol Kembali di top bar ponsel pasien (design/03-layout-navigation.md §3); hanya halaman detail pasien yang mengisinya. */
    backHref?: NonNullable<InertiaLinkProps['href']>;
};

export type AppVariant = 'header' | 'sidebar';

export type FlashToast = {
    type: 'success' | 'info' | 'warning' | 'error';
    message: string;
    description?: string;
};

export type AuthLayoutProps = {
    children?: ReactNode;
    title?: string;
    description?: string;
};
