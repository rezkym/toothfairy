import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { SidebarProvider } from '@/components/ui/sidebar';
import type { AppVariant } from '@/types';

type Props = {
    children: ReactNode;
    variant?: AppVariant;
};

export function AppShell({ children, variant = 'sidebar' }: Props) {
    const isOpen = usePage().props.sidebarOpen;

    if (variant === 'header') {
        return (
            <div className="flex min-h-screen w-full flex-col">{children}</div>
        );
    }

    // design/03-layout-navigation.md §2: top bar di atas, sidebar + lembar konten di bawahnya.
    return (
        <SidebarProvider defaultOpen={isOpen} className="flex-col">
            {children}
        </SidebarProvider>
    );
}
