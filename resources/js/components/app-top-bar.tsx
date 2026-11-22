import { usePage } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { SidebarTrigger, useSidebar } from '@/components/ui/sidebar';
import { NotificationBell } from '@/components/notifications/notification-bell';
import { UserMenuContent } from '@/components/user-menu-content';
import { useInitials } from '@/hooks/use-initials';
import type { BreadcrumbItem } from '@/types';

/**
 * Top bar kerangka aplikasi (design/03 §2.2, §4; D-46).
 * Desktop: nama produk + lonceng + menu user. <1024px: tombol menu, h1 nama halaman, lonceng, menu user.
 * Lonceng (design/04 §8.3, D-160) hanya untuk user login.
 */
export function AppTopBar({
    breadcrumbs = [],
}: {
    breadcrumbs?: BreadcrumbItem[];
}) {
    const { isMobile } = useSidebar();
    const pageTitle = breadcrumbs.at(-1)?.title;

    return (
        <header
            data-test="app-top-bar"
            className="sticky top-0 z-20 flex h-14 shrink-0 items-center gap-2 bg-app px-3 lg:h-16 lg:px-5"
        >
            {isMobile ? (
                <>
                    <SidebarTrigger className="-ml-2" />
                    {pageTitle && (
                        <h1 className="min-w-0 flex-1 truncate text-xl font-semibold">
                            {pageTitle}
                        </h1>
                    )}
                </>
            ) : (
                <div className="flex min-w-0 flex-1 flex-col pl-1">
                    <span className="truncate text-lg leading-tight font-bold tracking-tight">
                        Poli Gigi
                    </span>
                    <span className="truncate text-xs font-medium text-muted-foreground">
                        Klinik Dr. Edrizal Anis
                    </span>
                </div>
            )}
            <div className="ml-auto flex items-center gap-2 lg:gap-3">
                <TopBarBell />
                <UserMenu showName={!isMobile} />
            </div>
        </header>
    );
}

function TopBarBell() {
    const { auth } = usePage().props;

    return auth.user ? <NotificationBell /> : null;
}

function UserMenu({ showName }: { showName: boolean }) {
    const { auth } = usePage().props;
    const getInitials = useInitials();

    if (!auth.user) {
        return null;
    }

    return (
        <DropdownMenu>
            <DropdownMenuTrigger
                data-test="user-menu-trigger"
                className="flex h-11 items-center gap-2.5 rounded-full bg-card p-1 text-sm font-bold text-foreground shadow-soft outline-hidden transition-shadow hover:shadow-float focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring focus-visible:outline-solid lg:h-12 lg:pr-4"
            >
                <Avatar className="size-9 rounded-full lg:size-10">
                    <AvatarImage src={auth.user.avatar} alt="" />
                    <AvatarFallback className="bg-linear-to-br from-primary-soft to-brand-pink-soft text-xs font-bold text-foreground">
                        {getInitials(auth.user.name)}
                    </AvatarFallback>
                </Avatar>
                <span className={showName ? 'max-w-48 truncate' : 'sr-only'}>
                    {auth.user.name}
                </span>
                {showName && (
                    <ChevronDown
                        aria-hidden
                        strokeWidth={2.5}
                        className="size-4 text-foreground"
                    />
                )}
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="min-w-56">
                <UserMenuContent user={auth.user} />
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
