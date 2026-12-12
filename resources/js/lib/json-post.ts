import { router } from '@inertiajs/react';
import { toast } from 'sonner';
import type { Errors } from '@/components/form-sheet';

/**
 * POST JSON untuk respons yang tidak boleh lewat Inertia (kode sekali tampil D-83/D-204): asal yang sama,
 * `X-XSRF-TOKEN` dari cookie, tanpa `X-Inertia`, `no-store` (kontrak 05-code-style-react.md §4.6). Dipakai dialog undangan
 * asisten, dialog reset password manual (D-205), dan dua alur kalender asisten (walk-in dan pindah jadwal).
 */
export const SESSION_EXPIRED =
    'Sesi Anda berakhir. Halaman dimuat ulang, silakan coba lagi.';

// Durasi toast klien sama dengan hook flash (design/04-components/05-overlays-feedback.md §7): success 4 dtk, error tetap tampil.
export const SUCCESS_TOAST_MS = 4000;

/** Nilai cookie `XSRF-TOKEN` yang di-decode; null bila tidak ada. */
export function xsrfToken(): string | null {
    const entry = document.cookie
        .split('; ')
        .find((cookie) => cookie.startsWith('XSRF-TOKEN='));

    return entry ? decodeURIComponent(entry.slice('XSRF-TOKEN='.length)) : null;
}

export function postJson(
    url: string,
    body: unknown,
    token: string,
): Promise<Response> {
    return fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        cache: 'no-store',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-XSRF-TOKEN': token,
        },
        body: JSON.stringify(body),
    });
}

/** Pesan pertama tiap field dari respons 422 Laravel. */
export function firstErrors(
    payload: { errors?: Record<string, string[]> } | null,
): Errors {
    const errors: Errors = {};

    for (const [field, messages] of Object.entries(payload?.errors ?? {})) {
        errors[field] = messages[0];
    }

    return errors;
}

/** 419 atau cookie XSRF hilang: toast error tetap tampil lalu muat ulang halaman (05-code-style-react.md §4.6, D-84). */
export function sessionExpired(): void {
    toast.error(SESSION_EXPIRED, { duration: Infinity });
    router.reload();
}
