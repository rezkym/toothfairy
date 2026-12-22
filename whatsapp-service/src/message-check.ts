import { errorClass } from './http-routes.ts';
import { CHECK_TIMEOUT_MS, isUnsendableReason } from './message-policy.ts';
import type { UnsendableReason } from './message-policy.ts';
import { postSignedJson } from './signed-post.ts';

// Pertanyaan message.check ke aplikasi tepat sebelum kirim pemberitahuan:
// domains/12-whatsapp-service/spec.md §4.20 dan domains/12-whatsapp-service/backend.md §1. Hanya dua jawaban
// yang dikenal; selain itu tidak terjawab dan pesan tidak dikirim.
export type CheckOutcome =
    | { result: 'send' }
    | { result: 'reject'; reason: UnsendableReason }
    | { result: 'unanswered'; httpStatus: number }
    | { result: 'unanswered'; errorClass: string };

export type MessageChecker = {
    check(
        requestId: string,
        phone: string,
        signal: AbortSignal,
    ): Promise<CheckOutcome>;
};

export type MessageCheckerOptions = {
    url: string;
    secret: string;
    nowMs: () => number;
    timeoutMs?: number;
};

const HTTP_OK = 200;

function isObject(value: unknown): value is Record<string, unknown> {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

/** Jawaban 200 yang tidak dikenal menghasilkan `null` (tidak terjawab). */
function parseAnswer(text: string): CheckOutcome | null {
    let answer: unknown;

    try {
        answer = JSON.parse(text);
    } catch {
        return null;
    }

    if (!isObject(answer)) {
        return null;
    }

    if (answer.send === true) {
        return { result: 'send' };
    }

    if (answer.send === false && isUnsendableReason(answer.reason)) {
        return { result: 'reject', reason: answer.reason };
    }

    return null;
}

export function createMessageChecker(
    options: MessageCheckerOptions,
): MessageChecker {
    const { url, secret, nowMs, timeoutMs = CHECK_TIMEOUT_MS } = options;

    return {
        check: async (requestId, phone, signal) => {
            const rawBody = Buffer.from(
                JSON.stringify({
                    event: 'message.check',
                    request_id: requestId,
                    phone,
                }),
            );

            try {
                const response = await postSignedJson({
                    url,
                    secret,
                    nowMs,
                    rawBody,
                    timeoutMs,
                    signal,
                });

                if (response.status !== HTTP_OK) {
                    // Isi jawaban tidak dibaca: bisa memuat nomor atau isi pesan.
                    await response.body?.cancel();

                    return {
                        result: 'unanswered',
                        httpStatus: response.status,
                    };
                }

                return (
                    parseAnswer(await response.text()) ?? {
                        result: 'unanswered',
                        httpStatus: response.status,
                    }
                );
            } catch (error) {
                return { result: 'unanswered', errorClass: errorClass(error) };
            }
        },
    };
}
