import { Link } from '@inertiajs/react';
import { CircleCheck, Clock } from 'lucide-react';

import type { ChangeRequestFilters } from '@/components/change-requests/change-request-options';
import { cn } from '@/lib/utils';
import { index } from '@/routes/staff/change-requests';

/** Cincin fokus design/06-accessibility.md §Fokus keyboard (2px `--ring` berjarak 2px, D-114). */
const FOCUS_RING =
    'outline-hidden focus-visible:outline-solid focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring';

const TABS = [
    { value: 'pending', label: 'Menunggu', icon: Clock },
    { value: 'completed', label: 'Selesai', icon: CircleCheck },
] as const;

/**
 * Filter status sebagai tab tautan `Menunggu | Selesai` (domains/06-clinical-records/ui.md §2.5, design/03-layout-navigation-tab.md §7 pola tab ber-URL D-91): tiap tab = Link
 * GET ke `?status=pending|completed` (D-176), aktif = pill `--tab-active` + `aria-current`, baris tab bergulir sendiri di
 * ponsel. Teks D-177 b.
 */
export function ChangeRequestStatusTabs({
    status,
}: {
    status: ChangeRequestFilters['status'];
}) {
    return (
        <nav
            aria-label="Status permintaan perubahan"
            className="-mx-1 overflow-x-auto"
        >
            <ul className="flex w-max gap-1 p-1">
                {TABS.map((item) => {
                    const active = item.value === status;
                    const Icon = item.icon;

                    return (
                        <li key={item.value}>
                            <Link
                                href={index({
                                    query: { status: item.value },
                                })}
                                preserveScroll
                                data-test={`change-request-tab-${item.value}`}
                                aria-current={active ? 'page' : undefined}
                                className={cn(
                                    'inline-flex h-10 items-center gap-2 rounded-full px-4 text-sm font-medium whitespace-nowrap',
                                    FOCUS_RING,
                                    active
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
