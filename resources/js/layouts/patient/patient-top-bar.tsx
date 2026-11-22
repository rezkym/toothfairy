import { Link, usePage } from '@inertiajs/react';
import { ChevronLeft } from 'lucide-react';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { NotificationBell } from '@/components/notifications/notification-bell';
import { UserMenuContent } from '@/components/user-menu-content';
import { useInitials } from '@/hooks/use-initials';
import type { AppLayoutProps } from '@/types';

/**
 * Top bar ponsel pasien 56px (design/03 §3, D-47 butir 3): tanpa merek, h1 nama halaman
 * 20px/600 (judul breadcrumb terakhir, D-46 butir 3) + lonceng notifikasi (design/04 §8.3, D-160) + avatar yang membuka
 * menu akun. `backHref` opsional (D-139 butir 7b): halaman detail menampilkan tombol kembali
 * (chevron, target 44×44px) di kiri h1 (design/03 §3); halaman lain tidak memberinya sehingga tampilannya tidak berubah.
 */
export function PatientTopBar({
    title,
    backHref,
}: {
    title?: string;
    backHref?: AppLayoutProps['backHref'];
}) {
    const { auth } = usePage().props;
    const getInitials = useInitials();

    return (
        <header
            data-test="patient-top-bar"
            className="sticky top-0 z-20 flex h-14 shrink-0 items-center gap-2 bg-app px-4"
        >
            {backHref && (
                <Link
                    href={backHref}
                    aria-label="Kembali"
                    data-test="patient-top-bar-back"
                    className="-ml-2 flex size-11 shrink-0 items-center justify-center rounded-full outline-hidden hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring focus-visible:outline-solid"
                >
                    <ChevronLeft aria-hidden className="size-6" />
                </Link>
            )}
            {title && (
                <h1 className="min-w-0 flex-1 truncate text-xl font-semibold">
                    {title}
                </h1>
            )}
            {auth.user && (
                <div className="ml-auto flex items-center gap-2">
                    <NotificationBell />
                    <DropdownMenu>
                        <DropdownMenuTrigger
                            data-test="user-menu-trigger"
                            className="flex size-11 items-center justify-center rounded-full bg-card shadow-soft outline-hidden hover:shadow-float focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring focus-visible:outline-solid"
                        >
                            <Avatar className="size-8 rounded-full">
                                <AvatarImage src={auth.user.avatar} alt="" />
                                <AvatarFallback className="bg-linear-to-br from-primary-soft to-brand-pink-soft text-xs font-bold text-foreground">
                                    {getInitials(auth.user.name)}
                                </AvatarFallback>
                            </Avatar>
                            <span className="sr-only">{auth.user.name}</span>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" className="min-w-56">
                            <UserMenuContent user={auth.user} />
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>
            )}
        </header>
    );
}
