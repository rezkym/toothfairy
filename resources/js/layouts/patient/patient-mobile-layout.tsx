import { PatientBottomNav } from '@/layouts/patient/patient-bottom-nav';
import { PatientTopBar } from '@/layouts/patient/patient-top-bar';
import type { AppLayoutProps } from '@/types';

/**
 * Kerangka pasien ponsel <1024px (design/03 §3, DL-49): top bar 56px, lembar penuh layar
 * berpadding 16px (tablet 24px, design/02 §7.1), bottom nav menempel di bawah.
 * Padding bawah isi = tinggi bar + safe-area agar isi tidak tertutup bottom nav.
 */
export default function PatientMobileLayout({
    children,
    breadcrumbs = [],
    backHref,
}: AppLayoutProps) {
    return (
        <div className="flex min-h-svh w-full flex-col bg-background">
            <PatientTopBar
                title={breadcrumbs.at(-1)?.title}
                backHref={backHref}
            />
            <main className="flex flex-1 flex-col overflow-x-clip pb-[calc(--spacing(14)+env(safe-area-inset-bottom))]">
                <div
                    data-test="content-sheet"
                    className="flex flex-1 flex-col gap-6 bg-card p-4 md:gap-8 md:p-6"
                >
                    {children}
                </div>
            </main>
            <PatientBottomNav />
        </div>
    );
}
