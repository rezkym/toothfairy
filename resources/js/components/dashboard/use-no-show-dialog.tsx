import { useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { MarkNoShowDialog } from '@/components/queue/mark-no-show-dialog';
import type { MarkNoShowTarget } from '@/components/queue/mark-no-show-dialog';

/**
 * Dialog Tandai Tidak Hadir untuk daftar "perlu ditangani" jenis 2 (PK-38, D-699). Dialog dipasang oleh pemilik daftar (kartu atau panel), bukan oleh
 * daftar, agar tetap ada saat baris terakhir hilang setelah sukses. Setelah ditutup fokus kembali ke pemicu, atau ke `fallback` bila pemicu sudah
 * hilang, supaya fokus tidak jatuh ke body (design/06-accessibility.md §Fokus panel).
 */
export function useNoShowDialog({
    fallback,
    onOpenChange,
}: {
    /** Tujuan fokus bila pemicu sudah hilang; dibaca saat dialog tertutup, jadi boleh bergantung pada keadaan terbaru. */
    fallback: () => HTMLElement | null | undefined;
    onOpenChange?: (open: boolean) => void;
}): {
    open: (target: MarkNoShowTarget, trigger: HTMLElement) => void;
    dialog: ReactNode;
} {
    const [target, setTarget] = useState<MarkNoShowTarget | null>(null);
    const [isOpen, setIsOpen] = useState(false);
    const trigger = useRef<HTMLElement | null>(null);

    function change(next: boolean): void {
        setIsOpen(next);
        onOpenChange?.(next);
    }

    return {
        open: (next, origin) => {
            trigger.current = origin;
            setTarget(next);
            change(true);
        },
        dialog: (
            <MarkNoShowDialog
                target={target}
                open={isOpen}
                onOpenChange={change}
                onCloseAutoFocus={(event) => {
                    event.preventDefault();
                    const origin = trigger.current;

                    (origin?.isConnected === true
                        ? origin
                        : fallback()
                    )?.focus();
                }}
            />
        ),
    };
}
