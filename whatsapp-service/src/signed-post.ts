import { createSignature } from './signature.ts';

// Satu-satunya tempat permintaan POST JSON bertanda tangan ke aplikasi dibuat,
// dipakai laporan message.final dan pertanyaan message.check
// (domains/12-whatsapp-service/backend.md §1, D-751).
export type SignedPostOptions = {
    url: string;
    secret: string;
    nowMs: () => number;
    rawBody: Buffer<ArrayBuffer>;
    timeoutMs: number;
    /** Pembatalan dari pemanggil; batas waktu tetap berlaku. */
    signal?: AbortSignal;
};

/**
 * Mengirim `rawBody` dengan X-Timestamp baru dan X-Signature atas `POST`, jalur
 * dan query dari `url` (fragmen tidak dikirim), dan byte body persis. Pengalihan
 * tidak diikuti. Gagal sambung, batas waktu, atau pembatalan melempar galat;
 * jawaban apa pun (status berapa pun) dikembalikan apa adanya.
 */
export function postSignedJson(options: SignedPostOptions): Promise<Response> {
    const { url, secret, nowMs, rawBody, timeoutMs, signal } = options;
    const { pathname, search } = new URL(url);
    // Waktu tanda tangan baru tiap permintaan: yang lama kedaluwarsa 300 dtk.
    const timestamp = String(Math.floor(nowMs() / 1000));
    const timeout = AbortSignal.timeout(timeoutMs);

    return fetch(url, {
        method: 'POST',
        headers: {
            'content-type': 'application/json',
            'x-timestamp': timestamp,
            'x-signature': createSignature(
                secret,
                timestamp,
                { method: 'POST', path: `${pathname}${search}` },
                rawBody,
            ),
        },
        body: rawBody,
        redirect: 'manual',
        signal:
            signal === undefined ? timeout : AbortSignal.any([signal, timeout]),
    });
}
