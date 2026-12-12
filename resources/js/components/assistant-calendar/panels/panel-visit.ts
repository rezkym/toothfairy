import { toast } from 'sonner';

import { PANEL_TEXT } from '@/components/assistant-calendar/panels/panel-text';

const HTTP_FORBIDDEN = 403;
const HTTP_NOT_FOUND = 404;

/** Teks toast akses hilang per status (domains/08-assistant-calendar/ui.md §4); `forbidden` khusus simpan catatan. */
export type AccessLostTexts = { notFound: string; forbidden: string };

export const STATUS_ACTION_ACCESS_LOST: AccessLostTexts = {
    notFound: PANEL_TEXT.wizard.accessLost404,
    forbidden: PANEL_TEXT.wizard.accessLost404,
};

export const RECORD_SAVE_ACCESS_LOST: AccessLostTexts = {
    notFound: PANEL_TEXT.wizard.accessLost404,
    forbidden: PANEL_TEXT.wizard.accessLost403,
};

/**
 * Opsi bersama kunjungan `router` Inertia dari panel (domains/08-assistant-calendar/backend.md §1): `preserveScroll` +
 * `preserveState`; 403/404 di tengah jalan diteruskan ke `onAccessLost` dan `false` mencegah modal galat Inertia
 * (Inertia 3.11: `onHttpException` mengembalikan `false` = berhenti sebelum `httpException`/dialog); galat jaringan =
 * toast error tetap tampil (design/04-components/05-overlays-feedback.md §7).
 */
export function panelVisitOptions(
    onAccessLost: (message: string) => void,
    texts: AccessLostTexts,
) {
    return {
        preserveScroll: true,
        preserveState: true,
        onHttpException: (response: { status: number }) => {
            if (response.status === HTTP_NOT_FOUND) {
                onAccessLost(texts.notFound);

                return false;
            }

            if (response.status === HTTP_FORBIDDEN) {
                onAccessLost(texts.forbidden);

                return false;
            }

            return true;
        },
        onNetworkError: () => {
            toast.error(PANEL_TEXT.wizard.saveFailed, { duration: Infinity });

            return false;
        },
    };
}
