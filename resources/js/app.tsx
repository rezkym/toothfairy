import { createInertiaApp } from '@inertiajs/react';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { resolveLayout } from '@/layouts/resolve-layout';

void createInertiaApp({
    // Judul tab = "{h1} · {nama klinik}" (design/05-ux-writing.md §16.1, D-278 butir 3); nama dari shared prop `name` (= APP_NAME).
    title: (title, page) => {
        const clinicName = String(page.props.name);

        return title ? `${title} · ${clinicName}` : clinicName;
    },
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
