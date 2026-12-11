import { useRef, useState } from 'react';

import type { RejectTarget } from '@/components/appointments/reject-dialog';

type Rejecting = { target: RejectTarget; opener: HTMLElement };

/**
 * Dialog Tolak panel daftar sesi: polling kalender dijeda selama terbuka (domains/08-assistant-calendar/ui.md §5 D-316 (7); R2-REVIEW R4), dan fokus
 * kembali ke tombol "Tolak" pembukanya, atau ke judul panel bila tombol itu sudah hilang.
 */
export function useSessionReject(onSavingChange: (saving: boolean) => void) {
    const [rejecting, setRejecting] = useState<Rejecting | null>(null);
    // Tombol "Tolak" yang membuka dialog; dibaca saat dialog sudah tertutup (state `rejecting` sudah null).
    const rejectOpenerRef = useRef<HTMLElement | null>(null);

    /** Dialog Tolak dibuka/ditutup: polling kalender dijeda selama terbuka (domains/08-assistant-calendar/ui.md §5 D-316 (7); R2-REVIEW R4). */
    function setRejectTarget(next: Rejecting | null): void {
        if (next !== null) {
            rejectOpenerRef.current = next.opener;
        }

        setRejecting(next);
        onSavingChange(next !== null);
    }

    function returnFocus(event: Event): void {
        event.preventDefault();
        const opener = rejectOpenerRef.current;
        const target =
            opener !== null && opener.isConnected
                ? opener
                : document.querySelector<HTMLElement>(
                      '[data-test="calendar-panel-session-list"] h2',
                  );
        target?.focus();
    }

    return { rejecting, setRejectTarget, returnFocus };
}
