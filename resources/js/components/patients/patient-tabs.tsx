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
 * Menu bagian `staff/patients/show` (design/03 §7a, D-340, D-342, D-343): daftar tegak di panel kiri mulai 1280px; di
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
        <div className="px-4 pb-4 md:px-5 md:pb-5 xl:border-t xl:pt-5">
            <nav
                aria-label="Bagian pasien"
                data-test="patient-tabs"
                className="overflow-x-auto xl:overflow-visible"
            >
                <ul className="flex w-max gap-1 rounded-tab-strip bg-tab-strip p-1.5 xl:w-full xl:flex-col xl:rounded-none xl:bg-transparent xl:bg-none xl:p-0">
                    {tabs.map((item) => {
                        const isActive = item.value === active;
                        const Icon = item.icon;

                        return (
                            <li key={item.value} className="xl:w-full">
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
                                        'flex h-11 items-center gap-2 rounded-full px-4 text-sm font-medium whitespace-nowrap md:h-10 xl:h-10 xl:gap-3 xl:rounded-lg xl:px-3',
                                        FOCUS_RING,
                                        isActive
                                            ? 'bg-tab-active text-primary-foreground shadow-tab xl:bg-primary-soft xl:font-semibold xl:text-foreground xl:shadow-none'
                                            : 'text-muted-foreground hover:bg-card hover:text-foreground xl:text-foreground xl:hover:bg-accent',
                                    )}
                                >
                                    <Icon aria-hidden className="size-4" />
                                    {item.label}
                                    <ChevronRight
                                        aria-hidden
                                        className="ml-auto hidden size-4 text-muted-foreground xl:block"
                                    />
                                </Link>
                            </li>
                        );
                    })}
                </ul>
            </nav>
        </div>
    );
}
