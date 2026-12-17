// Kunci sesi WhatsApp (domains/12-whatsapp-service/spec.md §4.10): nomor utama
// `main` dan nomor cabang `branch:<id>`. Nama folder sesi hanya diambil dari
// kunci yang lolos pola ini, sehingga nilai lain tidak pernah menyentuh disk.
export type SessionKey = 'main' | `branch:${string}`;

export const MAIN_SESSION: SessionKey = 'main';

const SESSION_KEY_PATTERN = /^(main|branch:[1-9]\d{0,19})$/;

/** Kunci yang sah apa adanya; selain itu null. */
export function parseSessionKey(value: string): SessionKey | null {
    return SESSION_KEY_PATTERN.test(value) ? (value as SessionKey) : null;
}
