// Aturan antrean dan coba ulang: domains/12-whatsapp-service/spec.md §4.4, §4.11,
// §4.12, §4.13; angka jeda D-731, batas OTP D-734. Pertanyaan ke aplikasi
// sebelum kirim pemberitahuan: domains/12-whatsapp-service/spec.md §4.20 dan D-962.
export const SEND_GAP_MS = 4_000;
export const OTP_MAX_AGE_MS = 300_000;

/** Batas tunggu satu pertanyaan message.check. */
export const CHECK_TIMEOUT_MS = 5_000;
/** Umur jawaban "boleh" yang masih dipakai (berlaku bila umurnya paling lama ini). */
export const CHECK_ANSWER_VALID_MS = 5_000;
export const CHECK_RETRY_FIRST_MS = 1_000;
export const CHECK_RETRY_MAX_MS = 30_000;

/** Jawaban "boleh" berumur lebih dari CHECK_ANSWER_VALID_MS tidak berlaku lagi (tepat batas masih berlaku). */
export function isCheckAnswerExpired(
    answeredAtMs: number,
    nowMs: number,
): boolean {
    return nowMs - answeredAtMs > CHECK_ANSWER_VALID_MS;
}

/** Tujuh kode alasan "tidak boleh dikirim" (domains/12-whatsapp-service/spec.md §6); satu-satunya daftar. */
export const UNSENDABLE_REASONS = [
    'superseded',
    'appointment_changed',
    'session_passed',
    'delay_changed',
    'recipient_missing',
    'recipient_changed',
    'message_unknown',
] as const;

export type UnsendableReason = (typeof UNSENDABLE_REASONS)[number];

export function isUnsendableReason(value: unknown): value is UnsendableReason {
    return UNSENDABLE_REASONS.some((reason) => reason === value);
}

/**
 * Jeda sebelum pertanyaan berikutnya untuk pesan yang sudah `failures` kali
 * tidak terjawab berturut-turut (mulai 1): 1, 2, 4, 8, 16, lalu 30 dtk.
 */
export function checkRetryDelayMs(failures: number): number {
    return Math.min(
        CHECK_RETRY_FIRST_MS * 2 ** (failures - 1),
        CHECK_RETRY_MAX_MS,
    );
}

const OTP_RETRY_DELAYS_MS: readonly number[] = [5_000, 15_000];
const NOTIFICATION_RETRY_DELAYS_MS: readonly number[] = [60_000, 300_000];

export type MessageKind = 'otp' | 'notification';

export type AttemptErrorCode =
    | 'send_failed'
    | 'send_timeout'
    | 'disconnected'
    | 'needs_pairing';

export type FinalFailureState = 'failed' | 'connection_disconnected';

export type FailureDecision =
    | { action: 'retry'; delayMs: number }
    | { action: 'final'; state: FinalFailureState };

function retryOrFinal(
    delays: readonly number[],
    failedAttempt: number,
    finalState: FinalFailureState,
): FailureDecision {
    const delayMs = delays[failedAttempt - 1];

    return delayMs === undefined
        ? { action: 'final', state: finalState }
        : { action: 'retry', delayMs };
}

/** Keputusan setelah percobaan ke-`failedAttempt` (mulai 1) gagal dengan `errorCode`. */
export function decideAfterFailure(
    kind: MessageKind,
    failedAttempt: number,
    errorCode: AttemptErrorCode,
): FailureDecision {
    if (kind === 'notification') {
        if (errorCode === 'disconnected' || errorCode === 'needs_pairing') {
            // Pemberitahuan tidak diambil selama nomor tidak tersambung (domains/12-whatsapp-service/spec.md §4.10).
            throw new Error(`notification cannot fail with ${errorCode}`);
        }

        return retryOrFinal(
            NOTIFICATION_RETRY_DELAYS_MS,
            failedAttempt,
            'failed',
        );
    }

    switch (errorCode) {
        case 'send_failed':
            return retryOrFinal(OTP_RETRY_DELAYS_MS, failedAttempt, 'failed');
        case 'send_timeout':
            // Mengulang setelah 20 dtk pasti melewati tombol kirim ulang pertama (D-734).
            return { action: 'final', state: 'failed' };
        case 'disconnected':
            return retryOrFinal(
                OTP_RETRY_DELAYS_MS,
                failedAttempt,
                'connection_disconnected',
            );
        case 'needs_pairing':
            return { action: 'final', state: 'connection_disconnected' };
    }
}
