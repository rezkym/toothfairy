import { useEffect, useRef, useState } from 'react';

import { postJson, sessionExpired, xsrfToken } from '@/lib/json-post';
import { whatsappRecipients as appointmentRecipients } from '@/routes/staff/appointments';
import { whatsappRecipients as sessionRecipients } from '@/routes/staff/sessions';

const HTTP_SESSION_EXPIRED = 419;

/** Aksi pendaftaran yang punya pratinjau penerima (`WhatsappRecipientPreviewRequest`, D-853). */
export type WhatsappRecipientAction =
    | 'approve'
    | 'reject'
    | 'cancel'
    | 'reschedule'
    | 'no_show';

/** Perubahan sesi yang punya pratinjau penerima (`staff.sessions.whatsapp-recipients`, D-853). */
export type WhatsappSessionChange = 'time' | 'cancel';

/** Satu nomor tujuan dalam bentuk tersimpan `62…`; `account_name` hanya untuk nomor akun induk. */
export type WhatsappRecipientNumber = {
    role: 'patient' | 'account';
    phone: string;
    account_name: string | null;
};

/** Satu pasien di pratinjau (`WhatsappRecipientPreviewResource`). */
export type WhatsappRecipient = {
    appointment_id: number;
    patient_name: string;
    needs_recipient_choice: boolean;
    numbers: WhatsappRecipientNumber[];
};

/** Keadaan pratinjau untuk pop-up Kirim WhatsApp (domains/09-notifications/ui.md §3.3). */
export type WhatsappRecipientsState = {
    status: 'loading' | 'error' | 'ready';
    recipients: WhatsappRecipient[];
    reload: () => void;
};

type Preview = { recipients: WhatsappRecipient[]; not_found_count: number };

/**
 * Inti pemuat: `key` null = tidak memuat (dialog tertutup). Respons yang datang sesudah `key` berganti atau dialog ditutup diabaikan
 * (pola `assistant-calendar/panels/use-panel-json.ts`). `not_found_count` bukan galat: daftar hanya memuat baris yang ada.
 */
function useRecipientsRequest(
    key: string | null,
    request: () => Promise<Response> | null,
): WhatsappRecipientsState {
    const [loaded, setLoaded] = useState<{
        key: string;
        recipients: WhatsappRecipient[];
    } | null>(null);
    const [failedKey, setFailedKey] = useState<string | null>(null);
    const [attempt, setAttempt] = useState(0);
    const requestRef = useRef(request);

    useEffect(() => {
        requestRef.current = request;
    });

    useEffect(() => {
        if (key === null) {
            return;
        }

        let isCurrent = true;
        const pending = requestRef.current();

        if (pending === null) {
            return;
        }

        pending
            .then(async (response) => {
                if (response.status === HTTP_SESSION_EXPIRED) {
                    sessionExpired();

                    return;
                }

                if (!response.ok) {
                    throw new Error(`HTTP ${response.status}`);
                }

                const payload = (await response.json()) as Preview;

                if (isCurrent) {
                    setFailedKey(null);
                    setLoaded({ key, recipients: payload.recipients });
                }
            })
            .catch(() => {
                if (isCurrent) {
                    setFailedKey(key);
                }
            });

        return () => {
            isCurrent = false;
        };
    }, [key, attempt]);

    const recipients =
        loaded !== null && loaded.key === key ? loaded.recipients : null;
    let status: WhatsappRecipientsState['status'] = 'ready';

    if (key !== null && failedKey === key) {
        status = 'error';
    } else if (recipients === null) {
        status = 'loading';
    }

    return {
        status,
        recipients: recipients ?? [],
        reload: () => {
            setFailedKey(null);
            setAttempt((count) => count + 1);
        },
    };
}

/**
 * Pratinjau penerima untuk aksi pendaftaran: `POST staff.appointments.whatsapp-recipients` lewat `postJson` (kontrak
 * 05-code-style-react.md §4.6). `ids` null = dialog tertutup, tidak memuat. Cookie XSRF hilang atau 419 = muat ulang halaman (D-84).
 */
export function useAppointmentWhatsappRecipients(
    ids: number[] | null,
    action: WhatsappRecipientAction,
): WhatsappRecipientsState {
    const key = ids === null ? null : `${action}:${ids.join(',')}`;

    return useRecipientsRequest(key, () => {
        const token = xsrfToken();

        if (token === null) {
            sessionExpired();

            return null;
        }

        return postJson(appointmentRecipients.url(), { ids, action }, token);
    });
}

/**
 * Pratinjau penerima untuk perubahan sesi: `GET staff.sessions.whatsapp-recipients` (pola GET panel kalender). `sessionId` null =
 * tidak memuat.
 */
export function useSessionWhatsappRecipients(
    sessionId: number | null,
    change: WhatsappSessionChange,
): WhatsappRecipientsState {
    const key = sessionId === null ? null : `${sessionId}:${change}`;

    return useRecipientsRequest(key, () =>
        sessionId === null
            ? null
            : fetch(sessionRecipients.url(sessionId, { query: { change } }), {
                  credentials: 'same-origin',
                  cache: 'no-store',
                  headers: { Accept: 'application/json' },
              }),
    );
}
