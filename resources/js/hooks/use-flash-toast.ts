import { router } from '@inertiajs/react';
import { useEffect } from 'react';
import { toast } from 'sonner';
import type { FlashToast } from '@/types/ui';

// Durasi per jenis (design/04-components/05-overlays-feedback.md §7). Error tetap tampil sampai ditutup.
const DURATION_MS: Record<FlashToast['type'], number> = {
    success: 4000,
    info: 5000,
    warning: 6000,
    error: Infinity,
};

export function useFlashToast(): void {
    useEffect(() => {
        return router.on('flash', (event) => {
            const flash = (event as CustomEvent).detail?.flash;
            const data = flash?.toast as FlashToast | undefined;

            if (!data) {
                return;
            }

            toast[data.type](data.message, {
                description: data.description,
                duration: DURATION_MS[data.type],
            });
        });
    }, []);
}
