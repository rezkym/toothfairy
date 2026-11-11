import { Link } from '@inertiajs/react';
import { CalendarPlus, CircleUserRound, House, UsersRound } from 'lucide-react';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import { create as booking } from '@/routes/patient/booking';
import { index as familyMembers } from '@/routes/patient/family-members';
import { edit as profile } from '@/routes/profile';
import type { NavItem } from '@/types';

/**
 * Tujuan bottom nav pasien (design/03 §3, DL-49): Beranda, Daftar, Keluarga, Riwayat, Akun.
 * Hanya tujuan yang halamannya sudah ada yang ditampilkan (D-47 butir 1); tujuan lain
 * ditambahkan di tiket yang membuat halamannya, dengan urutan tetap seperti di atas.
 */
const patientNavItems: NavItem[] = [
    // "Beranda" (patient/dashboard di /dashboard), ikon House: D-137.
    { title: 'Beranda', href: dashboard(), icon: House },
    // Ikon CalendarPlus: keputusan orchestrator D-118 butir 6.
    { title: 'Daftar', href: booking(), icon: CalendarPlus },
    { title: 'Keluarga', href: familyMembers(), icon: UsersRound },
    { title: 'Akun', href: profile(), icon: CircleUserRound },
];

/**
 * Bar menempel di bawah (D-47 butir 3): latar --card, garis atas --border, tanpa bayangan,
 * tinggi 56px di atas safe-area. Item ≥ 56×48px, ikon 20px + label 12px/500.
 */
export function PatientBottomNav() {
    const { isCurrentUrl } = useCurrentUrl();

    return (
        <nav
            data-test="patient-bottom-nav"
            className="fixed inset-x-0 bottom-0 z-20 border-t border-border bg-card pb-[env(safe-area-inset-bottom)]"
        >
            <ul className="flex h-14 items-stretch justify-around">
                {patientNavItems.map((item) => {
                    const isActive = isCurrentUrl(item.href);

                    return (
                        <li key={item.title} className="flex">
                            <Link
                                href={item.href}
                                prefetch
                                aria-current={isActive ? 'page' : undefined}
                                className={cn(
                                    'relative flex min-h-12 min-w-14 flex-col items-center justify-center gap-1 rounded-lg px-2 outline-hidden focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring focus-visible:outline-solid',
                                    isActive
                                        ? 'text-primary'
                                        : 'text-muted-foreground',
                                )}
                            >
                                {isActive && (
                                    <span
                                        aria-hidden
                                        data-test="bottom-nav-active-marker"
                                        className="absolute top-0 h-0.5 w-5 rounded-full bg-primary"
                                    />
                                )}
                                {item.icon && (
                                    <item.icon aria-hidden className="size-5" />
                                )}
                                <span className="text-xs font-medium">
                                    {item.title}
                                </span>
                            </Link>
                        </li>
                    );
                })}
            </ul>
        </nav>
    );
}
