import { createInertiaApp } from '@inertiajs/react';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { resolveLayout } from '@/layouts/resolve-layout';

/** Judul tab = "{h1} · Poli Gigi Klinik Dr. Edrizal Anis" (design/07 §5, DL-57 b2). */
const clinicName = 'Poli Gigi Klinik Dr. Edrizal Anis';

void createInertiaApp({
    title: (title) => (title ? `${title} · ${clinicName}` : clinicName),
    layout: resolveLayout,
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
