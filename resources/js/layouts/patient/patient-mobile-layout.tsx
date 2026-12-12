import { PatientBottomNav } from '@/layouts/patient/patient-bottom-nav';
import { PatientTopBar } from '@/layouts/patient/patient-top-bar';
import type { AppLayoutProps } from '@/types';

/**
 * Kerangka pasien ponsel <1024px (design/03-layout-navigation.md §3, DL-49): top bar 56px, lembar putih berjarak 8px dari tepi layar
 * (tablet 16px) dengan padding 16px (tablet 24px, design/02-design-tokens-ukuran.md §7.1), bottom nav menempel di bawah.
 * Padding bawah isi = tinggi bar 56px + jarak lembar 8px + safe-area agar isi tidak tertutup bottom nav.
 */
export default function PatientMobileLayout({
    children,
    breadcrumbs = [],
    backHref,
}: AppLayoutProps) {
    return (
        <div className="flex min-h-svh w-full flex-col bg-app">
            <PatientTopBar
                title={breadcrumbs.at(-1)?.title}
                backHref={backHref}
            />
            <main className="flex flex-1 flex-col overflow-x-clip px-2 pb-[calc(--spacing(16)+env(safe-area-inset-bottom))] md:px-4">
                <div
                    data-test="content-sheet"
                    className="flex flex-1 flex-col gap-6 rounded-3xl bg-card p-4 shadow-sheet md:gap-8 md:rounded-sheet md:p-6"
                >
                    {children}
                </div>
            </main>
            <PatientBottomNav />
        </div>
    );
}
