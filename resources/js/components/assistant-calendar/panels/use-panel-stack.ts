import { useEffect, useRef, useState } from 'react';

import type { CloseScope } from '@/components/assistant-calendar/panels/calendar-panels-stack';
import type {
    CalendarPanelEntry,
    CalendarPanelsProps,
} from '@/types/assistant-calendar';

/**
 * Fokus "hilang" (domains/08-assistant-calendar/ui.md §3.8, D-399): jatuh ke `body` atau null, elemennya sudah terlepas dari DOM, atau masih di
 * dalam panel kalender. Fokus di elemen terhubung di luar panel adalah pilihan yang sah (mis. kartu baru walk-in sukses).
 */
function isFocusLost(): boolean {
    const active = document.activeElement;

    return (
        active === null ||
        active === document.body ||
        !active.isConnected ||
        active.closest('[data-test^="calendar-panel-"]') !== null
    );
}

/**
 * Tumpukan panel kalender (domains/08-assistant-calendar/ui.md §3.8): buka panel di atas tumpukan (pemicunya dicatat), tutup panel teratas atau
 * seluruhnya, konfirmasi buang bila wizard berisi perubahan, dan fokus kembali ke pemicu.
 */
export function usePanelStack({
    state,
    onStateChange,
    onClose,
}: Pick<CalendarPanelsProps, 'state' | 'onStateChange' | 'onClose'>) {
    const { stack } = state;
    const triggerRef = useRef<HTMLElement | null>(state.trigger);
    const stackRef = useRef(stack);
    // Tombol yang membuka tiap panel bertumpuk (kunci = kunci lapisan). Dicatat dari klik, bukan dari fokus: klik di
    // Safari atau lewat alat bantu tidak memfokuskan tombol (V4 T6).
    const openersRef = useRef(new Map<string, HTMLElement>());
    const [isWizardDirty, setWizardDirty] = useState(false);
    const [pendingClose, setPendingClose] = useState<CloseScope | null>(null);

    useEffect(() => {
        stackRef.current = stack;

        if (state.trigger !== null) {
            triggerRef.current = state.trigger;
        }
    });

    function performClose(scope: CloseScope): void {
        if (scope === 'all' || stack.length <= 1) {
            onClose();

            return;
        }

        onStateChange({ ...state, stack: stack.slice(0, -1) });
    }

    function requestClose(scope: CloseScope): void {
        const closesWizard =
            scope === 'all'
                ? stack.some((entry) => entry.type === 'wizard')
                : stack.at(-1)?.type === 'wizard';

        if (isWizardDirty && closesWizard) {
            setPendingClose(scope);

            return;
        }

        performClose(scope);
    }

    function push(entry: CalendarPanelEntry, opener: HTMLElement): void {
        openersRef.current.set(`${stack.length}-${entry.type}`, opener);
        onStateChange({ ...state, stack: [...stack, entry] });
    }

    /**
     * Fokus kembali ke pemicu (domains/08-assistant-calendar/ui.md §3.8): seluruh tumpukan tertutup → pemicu panel pertama; panel teratas
     * tertutup → tombol yang membukanya, atau judul panel yang kini teratas bila tombol itu tidak ada lagi. Pemicu
     * hanya difokus bila fokus hilang: panggilan ini datang setelah animasi keluar, jadi aplikasi mungkin sudah
     * memindahkan fokus dengan sengaja (kartu baru walk-in sukses) dan itu tidak boleh ditimpa.
     */
    function returnFocus(
        layerKey: string,
        focusedOnOpen: HTMLElement | null,
    ): void {
        const opener = openersRef.current.get(layerKey) ?? focusedOnOpen;

        if (stackRef.current.length === 0) {
            if (isFocusLost()) {
                triggerRef.current?.focus();
            }

            return;
        }

        if (opener !== null && opener.isConnected && opener !== document.body) {
            opener.focus();

            return;
        }

        document
            .querySelector<HTMLElement>(
                '[data-test^="calendar-panel-"]:not([inert]) h2',
            )
            ?.focus();
    }

    /** "Buang" di dialog konfirmasi: wizard ditutup tanpa menyimpan, menurut lingkup yang diminta. */
    function discardAndClose(): void {
        const scope = pendingClose ?? 'top';
        setPendingClose(null);
        setWizardDirty(false);
        performClose(scope);
    }

    return {
        pendingClose,
        setPendingClose,
        setWizardDirty,
        performClose,
        requestClose,
        push,
        returnFocus,
        discardAndClose,
    };
}
