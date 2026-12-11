import { useFlashToast } from '@/hooks/use-flash-toast';
import { CircleAlert, CircleCheck, Info, TriangleAlert } from 'lucide-react';
import { Toaster as Sonner, type ToasterProps } from 'sonner';

// Konfigurasi design/04-components/05-overlays-feedback.md §7. CSS bawaan Sonner tidak berlapis (unlayered),
// jadi kelas Tailwind memakai `!` agar nilai token yang berlaku.
function Toaster({ ...props }: ToasterProps) {
    useFlashToast();

    return (
        <Sonner
            className="toaster group font-sans!"
            position="top-right"
            visibleToasts={3}
            closeButton
            richColors={false}
            icons={{
                success: <CircleCheck className="size-5 text-success-solid" />,
                info: <Info className="size-5 text-info-solid" />,
                warning: (
                    <TriangleAlert className="size-5 text-warning-solid" />
                ),
                error: <CircleAlert className="size-5 text-danger-solid" />,
            }}
            toastOptions={{
                classNames: {
                    toast: 'rounded-2xl! shadow-float!',
                    icon: 'size-5!',
                    title: 'text-sm! font-semibold!',
                    description: 'text-sm! text-muted-foreground!',
                    success: 'border-success-border!',
                    info: 'border-info-border!',
                    warning: 'border-warning-border!',
                    error: 'border-danger-border!',
                },
            }}
            style={
                {
                    '--normal-bg': 'var(--card)',
                    '--normal-text': 'var(--card-foreground)',
                    '--normal-border': 'var(--border)',
                } as React.CSSProperties
            }
            {...props}
        />
    );
}

export { Toaster };
