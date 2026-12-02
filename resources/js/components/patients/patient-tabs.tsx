import { Link } from '@inertiajs/react';
import {
    CalendarClock,
    ChevronRight,
    ClipboardList,
    LayoutGrid,
    Paperclip,
} from 'lucide-react';
import { FOCUS_RING } from '@/components/patients/patient-link-styles';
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
 * Menu bagian `staff/patients/show` (design/03 §7a, D-340, D-342): daftar tegak di panel kiri mulai 1024px; di
 * bawahnya tab pil yang bisa digeser. Tanpa hak klinis hanya "Ringkasan" yang tersisa, sehingga menu tidak dirender sama
 * sekali (Admin, Superadmin) [D-242 butir 2].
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
            className="overflow-x-auto lg:overflow-visible"
        >
            <ul className="flex w-max gap-1 rounded-tab-strip bg-tab-strip p-1.5 lg:w-full lg:flex-col lg:rounded-none lg:bg-transparent lg:bg-none lg:p-0">
                {tabs.map((item) => {
                    const isActive = item.value === active;
                    const Icon = item.icon;

                    return (
                        <li key={item.value} className="lg:w-full">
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
                                    'flex h-11 items-center gap-2 rounded-full px-4 text-sm font-medium whitespace-nowrap md:h-10 lg:h-10 lg:gap-3 lg:rounded-lg lg:px-3',
                                    FOCUS_RING,
                                    isActive
                                        ? 'bg-tab-active text-primary-foreground shadow-tab lg:bg-primary-soft lg:font-semibold lg:text-foreground lg:shadow-none'
                                        : 'text-muted-foreground hover:bg-card hover:text-foreground lg:text-foreground lg:hover:bg-accent',
                                )}
                            >
                                <Icon aria-hidden className="size-4" />
                                {item.label}
                                <ChevronRight
                                    aria-hidden
                                    className="ml-auto hidden size-4 text-muted-foreground lg:block"
                                />
                            </Link>
                        </li>
                    );
                })}
            </ul>
        </nav>
    );
}
