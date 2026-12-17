import { createHmac, timingSafeEqual } from 'node:crypto';

// Toleransi selisih waktu: ditolak bila selisih > 300 detik [DL-23].
const MAX_SKEW_SECONDS = 300;
const TIMESTAMP_FORMAT = /^\d+$/;
const SIGNATURE_FORMAT = /^[0-9a-f]{64}$/;

type VerifySignatureInput = {
    secret: string;
    timestamp: string | undefined;
    signature: string | undefined;
    rawBody: Buffer;
    nowSeconds: number;
};

function signatureDigest(
    secret: string,
    timestamp: string,
    rawBody: Buffer,
): Buffer {
    return createHmac('sha256', secret)
        .update(timestamp)
        .update('.')
        .update(rawBody)
        .digest();
}

/** Isi header `X-Signature` untuk permintaan yang dikirim service ke aplikasi. */
export function createSignature(
    secret: string,
    timestamp: string,
    rawBody: Buffer,
): string {
    return signatureDigest(secret, timestamp, rawBody).toString('hex');
}

/**
 * Memeriksa header `X-Timestamp` dan `X-Signature` (domains/12-whatsapp-service/backend.md §1):
 * signature = hex HMAC-SHA256(secret, timestamp + "." + rawBody), dihitung atas
 * byte mentah body. Hanya mengembalikan benar/salah agar penyebab penolakan
 * tidak bocor ke pemanggil.
 */
export function verifySignature(input: VerifySignatureInput): boolean {
    const { secret, timestamp, signature, rawBody, nowSeconds } = input;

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

    const expected = signatureDigest(secret, timestamp, rawBody);

    return timingSafeEqual(expected, Buffer.from(signature, 'hex'));
}
