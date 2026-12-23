import { createHmac, timingSafeEqual } from 'node:crypto';

// Toleransi selisih waktu: ditolak bila selisih > 300 detik [DL-23].
const MAX_SKEW_SECONDS = 300;
const TIMESTAMP_FORMAT = /^\d+$/;
const SIGNATURE_FORMAT = /^[0-9a-f]{64}$/;

/** Metode dan jalur mentah termasuk query, tanpa decode [D-751]. */
export type SignedRequest = { method: string; path: string };

type VerifySignatureInput = {
    secret: string;
    timestamp: string | undefined;
    signature: string | undefined;
    rawBody: Buffer;
    nowSeconds: number;
    request: SignedRequest;
};

function signatureDigest(
    secret: string,
    timestamp: string,
    request: SignedRequest,
    rawBody: Buffer,
): Buffer {
    return createHmac('sha256', secret)
        .update(`${timestamp}.${request.method}.${request.path}.`)
        .update(rawBody)
        .digest();
}

/** Isi header `X-Signature`; metode ditulis huruf besar. */
export function createSignature(
    secret: string,
    timestamp: string,
    request: SignedRequest,
    rawBody: Buffer,
): string {
    const scope = { method: request.method.toUpperCase(), path: request.path };

    return signatureDigest(secret, timestamp, scope, rawBody).toString('hex');
}

/**
 * Memeriksa header `X-Timestamp` dan `X-Signature` (domains/12-whatsapp-service/backend.md §1):
 * signature = hex HMAC-SHA256(secret, timestamp + "." + METODE + "." + jalur + "." + rawBody),
 * dihitung atas byte mentah body. Metode dan jalur dipakai apa adanya.
 * Hanya mengembalikan benar/salah agar penyebab penolakan tidak bocor.
 */
export function verifySignature(input: VerifySignatureInput): boolean {
    const { secret, timestamp, signature, rawBody, nowSeconds, request } =
        input;

    if (secret === '' || timestamp === undefined || signature === undefined) {
        return false;
    }

    if (!TIMESTAMP_FORMAT.test(timestamp)) {
        return false;
    }

    const timestampSeconds = Number(timestamp);

    if (
        !Number.isSafeInteger(timestampSeconds) ||
        Math.abs(nowSeconds - timestampSeconds) > MAX_SKEW_SECONDS
    ) {
        return false;
    }

    // timingSafeEqual melempar bila panjang berbeda, jadi format dicek dulu.
    if (!SIGNATURE_FORMAT.test(signature)) {
        return false;
    }

    const expected = signatureDigest(secret, timestamp, request, rawBody);

    return timingSafeEqual(expected, Buffer.from(signature, 'hex'));
}
