import { createInertiaApp } from '@inertiajs/react';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import PatientLayout from '@/layouts/patient-layout';
import PublicLayout from '@/layouts/public-layout';
import SettingsLayout from '@/layouts/settings/layout';

/** Judul tab = "{h1} · Poli Gigi Klinik Dr. Edrizal Anis" (design/07 §5, DL-57 b2). */
const clinicName = 'Poli Gigi Klinik Dr. Edrizal Anis';

void createInertiaApp({
    title: (title) => (title ? `${title} · ${clinicName}` : clinicName),
    layout: (name) => {
        switch (true) {
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('patient/'):
                return PatientLayout;
            case name.startsWith('public/'):
                return PublicLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    strictMode: true,
    withApp(app) {
        return (
            <TooltipProvider delayDuration={0}>
                {app}
                <Toaster />
            </TooltipProvider>
        );
    },
    progress: {
        color: 'var(--muted-foreground)',
    },
});
