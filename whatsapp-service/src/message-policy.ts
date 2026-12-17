// Aturan antrean dan coba ulang: domains/12-whatsapp-service/spec.md §4.4, §4.11,
// §4.12, §4.13; angka jeda D-731, batas OTP D-734.
export const SEND_GAP_MS = 4_000;
export const OTP_MAX_AGE_MS = 300_000;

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
