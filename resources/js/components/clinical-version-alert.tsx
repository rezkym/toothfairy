import { useEffect, useRef } from 'react';

import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';

/** Cincin fokus design/06-accessibility.md §Fokus keyboard (2px `--ring` berjarak 2px), dengan jarak gulir selebar cincin. */
const FOCUS_RING =
    'scroll-my-1 outline-hidden focus-visible:outline-solid focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring';

/**
 * Pesan simpanan klinis yang ditolak atau belum pasti (design/04-components/05-overlays-feedback.md §8, D-985): teks lalu
 * "Muat ulang". Saat ada pesan baru, fokus pindah ke sini agar terlihat walau tombol Simpan jauh di bawah.
 */
export function ClinicalVersionAlert({
    messages,
    onReload,
    'data-test': dataTest,
}: {
    messages: string[];
    onReload: () => void;
    'data-test': string;
}) {
    const ref = useRef<HTMLDivElement>(null);
    const shown = useRef<string[]>([]);

    useEffect(() => {
        const hasNew = messages.some(
            (message) => !shown.current.includes(message),
        );
        shown.current = messages;

        if (hasNew) {
            ref.current?.focus();
        }
    });

    return (
        <Alert
            ref={ref}
            tabIndex={-1}
            variant="danger"
            data-test={dataTest}
            className={FOCUS_RING}
        >
            <AlertDescription className="flex flex-col gap-2">
                {messages.map((message) => (
                    <p key={message}>{message}</p>
                ))}
                <Button
                    type="button"
                    variant="outline"
                    className="self-start bg-card"
                    onClick={onReload}
                >
                    Muat ulang
                </Button>
            </AlertDescription>
        </Alert>
    );
}
