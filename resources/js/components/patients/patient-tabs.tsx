import { Link } from '@inertiajs/react';
import {
    CalendarClock,
    ClipboardList,
    LayoutGrid,
    Paperclip,
} from 'lucide-react';
import { cn } from '@/lib/utils';
import { show } from '@/routes/staff/patients';

/** Tab ber-URL (design/03 §7): Ringkasan | Kunjungan (D-192 e) | Lampiran | Kontrol, tanpa Odontogram [D-36]. */
const TABS = [
    { value: 'summary', label: 'Ringkasan', icon: LayoutGrid, clinical: false },
    {
        value: 'visits',
        label: 'Kunjungan',
        icon: ClipboardList,
        clinical: true,
    },
    { value: 'files', label: 'Lampiran', icon: Paperclip, clinical: true },
    {
        value: 'follow-ups',
        label: 'Kontrol',
        icon: CalendarClock,
        clinical: true,
    },
] as const;

export type PatientTab = (typeof TABS)[number]['value'];

/** Cincin fokus design/07 §5 (2px `--ring` berjarak 2px, D-114). */
const FOCUS_RING =
    'outline-hidden focus-visible:outline-solid focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring';

/** Tab yang boleh tampil: tab klinis hanya bila server menandai `can_view_clinical` (D-244 butir 4). */
function availableTabs(canViewClinical: boolean) {
    return TABS.filter((item) => canViewClinical || !item.clinical);
}

/** Tab aktif dari query `?tab=`; kosong, tak dikenal, atau klinis tanpa hak → "Ringkasan". */
export function patientTab(url: string, canViewClinical: boolean): PatientTab {
    const value = new URL(url, 'http://localhost').searchParams.get('tab');

    return (
        availableTabs(canViewClinical).find((item) => item.value === value)
            ?.value ?? 'summary'
    );
}

/**
 * Navigasi tab pill `staff/patients/show` (design/03 §7): di ponsel bergulir di barisnya sendiri. Tanpa hak klinis hanya
 * "Ringkasan" yang tersisa, sehingga navigasi tab tidak dirender sama sekali (Admin, Superadmin) [D-242 butir 2].
 */
export function PatientTabs({
    patientId,
    active,
    canViewClinical,
}: {
    patientId: number;
    active: PatientTab;
    canViewClinical: boolean;
}) {
    const tabs = availableTabs(canViewClinical);

    if (tabs.length <= 1) {
        return null;
    }

    return (
        <nav
            aria-label="Bagian pasien"
            data-test="patient-tabs"
            className="-mx-1 overflow-x-auto"
        >
            <ul className="flex w-max gap-1 p-1">
                {tabs.map((item) => {
                    const isActive = item.value === active;
                    const Icon = item.icon;

                    return (
                        <li key={item.value}>
                            <Link
                                href={
                                    item.value === 'summary'
                                        ? show(patientId)
                                        : show(patientId, {
                                              query: { tab: item.value },
                                          })
                                }
                                preserveScroll
                                aria-current={isActive ? 'page' : undefined}
                                className={cn(
                                    'inline-flex h-10 items-center gap-2 rounded-full px-4 text-sm font-medium whitespace-nowrap',
                                    FOCUS_RING,
                                    isActive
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
