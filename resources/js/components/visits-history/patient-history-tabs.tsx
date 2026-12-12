import { Link } from '@inertiajs/react';
import { CalendarClock, ClipboardList } from 'lucide-react';

import { cn } from '@/lib/utils';
import { index as followUps } from '@/routes/patient/follow-ups';
import { index as visits } from '@/routes/patient/visits';

/** Cincin fokus design/06-accessibility.md §Fokus keyboard (2px `--ring` berjarak 2px, D-114). */
export const HISTORY_FOCUS_RING =
    'outline-hidden focus-visible:outline-solid focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring';

const TABS = [
    {
        value: 'visits',
        label: 'Kunjungan',
        icon: ClipboardList,
        href: visits(),
    },
    {
        value: 'follow-ups',
        label: 'Kontrol',
        icon: CalendarClock,
        href: followUps(),
    },
] as const;

/**
 * Tab tautan `Kunjungan | Kontrol` (domains/06-clinical-records/ui.md §2.7 `patient/visits/index` dan `patient/follow-ups/index` [D-36], D-192 b): dua
 * halaman terpisah, tampilan tab pill design/03-layout-navigation-tab.md §Tab pil (aktif `--tab-active` teks putih), markup nav berisi tautan
 * `aria-current="page"` (pola D-91). Ponsel: bergulir di barisnya sendiri.
 */
export function PatientHistoryTabs({
    active,
}: {
    active: (typeof TABS)[number]['value'];
}) {
    return (
        <nav
            aria-label="Riwayat"
            data-test="patient-history-tabs"
            className="-mx-1 overflow-x-auto"
        >
            <ul className="flex w-max gap-1 p-1">
                {TABS.map((item) => {
                    const current = item.value === active;
                    const Icon = item.icon;

                    return (
                        <li key={item.value}>
                            <Link
                                href={item.href}
                                aria-current={current ? 'page' : undefined}
                                className={cn(
                                    'inline-flex h-11 items-center gap-2 rounded-full px-4 text-sm font-medium whitespace-nowrap md:h-10',
                                    HISTORY_FOCUS_RING,
                                    current
                                        ? 'bg-tab-active text-primary-foreground'
                                        : 'text-muted-foreground hover:bg-accent',
                                )}
                            >
                                <Icon aria-hidden className="size-4" />
                                {item.label}
                            </Link>
                        </li>
                    );
                })}
            </ul>
        </nav>
    );
}
