import {
    errorResponse,
    parseJsonObject,
    PHONE_FORMAT,
    UUID_FORMAT,
} from './http-routes.ts';
import type { Route, RouteResponse } from './http-routes.ts';
import { maskPhone } from './mask-phone.ts';
import type { MessageKind } from './message-policy.ts';
import type { MessageStore } from './message-store.ts';
import { MAIN_SESSION, parseSessionKey } from './session-key.ts';
import type { SessionKey } from './session-key.ts';
import { errorClass } from './whatsapp-connection.ts';
import type { Log } from './whatsapp-connection.ts';

// Rute antrean: domains/12-whatsapp-service/backend.md §1, spec.md §4.13.
export type QueueRoutesDeps = {
    store: MessageStore;
    hasSession: (key: SessionKey) => boolean;
    /** Membangunkan pengirim antrean setelah ada pesan baru atau dimajukan. */
    wake: () => void;
    nowMs: () => number;
    log: Log;
};

type NewMessage = {
    requestId: string;
    sender: SessionKey;
    kind: MessageKind;
    phone: string;
    message: string;
};

type ParsedMessage =
    | { ok: true; value: NewMessage }
    | { ok: false; response: RouteResponse };

const NOT_FOUND = errorResponse(404, 'message_not_found');

function reject(status: number, errorCode: string): ParsedMessage {
    return { ok: false, response: errorResponse(status, errorCode) };
}

function parseKind(value: unknown): MessageKind | null {
    return value === 'otp' || value === 'notification' ? value : null;
}

function parseMessage(rawBody: Buffer): ParsedMessage {
    const body = parseJsonObject(rawBody);

    if (body === null) {
        return reject(400, 'invalid_json');
    }

    const requestId: unknown = Reflect.get(body, 'request_id');
    const rawSender: unknown = Reflect.get(body, 'sender');
    const kind = parseKind(Reflect.get(body, 'kind'));
    const phone: unknown = Reflect.get(body, 'phone');
    const message: unknown = Reflect.get(body, 'message');

    if (typeof requestId !== 'string' || !UUID_FORMAT.test(requestId)) {
        return reject(422, 'invalid_request_id');
    }

    const sender =
        typeof rawSender === 'string' ? parseSessionKey(rawSender) : null;

    if (sender === null) {
        return reject(422, 'invalid_sender');
    }

    if (kind === null) {
        return reject(422, 'invalid_kind');
    }

    // OTP hanya dari nomor utama (domains/12-whatsapp-service/spec.md §4.10).
    if (kind === 'otp' && sender !== MAIN_SESSION) {
        return reject(422, 'invalid_sender');
    }

    if (typeof phone !== 'string' || !PHONE_FORMAT.test(phone)) {
        return reject(422, 'invalid_phone');
    }

    if (typeof message !== 'string' || message.trim() === '') {
        return reject(422, 'invalid_message');
    }

    return {
        ok: true,
        value: {
            requestId: requestId.toLowerCase(),
            sender,
            kind,
            phone,
            message,
        },
    };
}

function queuedBody(requestId: string, scheduledAtMs: number): unknown {
    return {
        request_id: requestId,
        state: 'queued',
        scheduled_at: new Date(scheduledAtMs).toISOString(),
    };
}

export function createQueueRoutes(deps: QueueRoutesDeps): Route[] {
    const { store, hasSession, wake, nowMs, log } = deps;

    /** Galat database apa pun = 503; pesannya bisa memuat nilai kolom. */
    const withQueue = async (
        work: () => Promise<RouteResponse>,
    ): Promise<RouteResponse> => {
        try {
            return await work();
        } catch (error) {
            log('error', 'queue_database_unavailable', {
                error_class: errorClass(error),
            });

            return errorResponse(503, 'queue_unavailable');
        }
    };

    const enqueue = async (input: NewMessage): Promise<RouteResponse> => {
        // request_id lama dijawab dulu, walau sesinya kini tidak ada.
        const first = await store.findFirstSchedule(input.requestId);

        if (first !== null) {
            return { status: 202, body: queuedBody(input.requestId, first) };
        }

        if (!hasSession(input.sender)) {
            return errorResponse(422, 'session_not_found');
        }

        const scheduledAtMs = await store.enqueue({
            requestId: input.requestId,
            sender: input.sender,
            kind: input.kind,
            phone: input.phone,
            body: input.message,
            nowMs: nowMs(),
        });
        wake();

        return {
            status: 202,
            body: queuedBody(input.requestId, scheduledAtMs),
        };
    };

    const statusOf = async (requestId: string): Promise<RouteResponse> => {
        const status = await store.statusOf(requestId);

        return status === null
            ? NOT_FOUND
            : {
                  status: 200,
                  body: {
                      request_id: status.requestId,
                      state: status.state,
                      attempt: status.attempt,
                      error_code: status.errorCode,
                  },
              };
    };

    const listOf = async (sender: SessionKey): Promise<RouteResponse> => {
        const messages = await store.listWaiting(sender, nowMs());

        return {
            status: 200,
            body: {
                messages: messages.map((message) => ({
                    request_id: message.requestId,
                    kind: message.kind,
                    sender: message.sender,
                    phone: maskPhone(message.phone),
                    state: message.state,
                    attempt: message.attempt,
                    scheduled_at: new Date(message.scheduledAtMs).toISOString(),
                })),
            },
        };
    };

    const sendNow = async (requestId: string): Promise<RouteResponse> => {
        const result = await store.promote(requestId, nowMs());

        if (result.status === 'not_found') {
            return NOT_FOUND;
        }

        if (result.status === 'not_waiting') {
            return errorResponse(409, 'message_not_waiting');
        }

        wake();

        return {
            status: 200,
            body: queuedBody(requestId.toLowerCase(), result.scheduledAtMs),
        };
    };

    /** Nilai jalur yang bukan UUID pasti tidak dikenal: database tidak dibuka. */
    const forMessage =
        (
            work: (requestId: string) => Promise<RouteResponse>,
        ): Route['handle'] =>
        ({ params }) => {
            const requestId = params.request_id ?? '';

            return UUID_FORMAT.test(requestId)
                ? withQueue(() => work(requestId))
                : Promise.resolve(NOT_FOUND);
        };

    return [
        {
            method: 'POST',
            pattern: '/internal/messages',
            handle: ({ rawBody }) => {
                const parsed = parseMessage(rawBody);

                return parsed.ok
                    ? withQueue(() => enqueue(parsed.value))
                    : Promise.resolve(parsed.response);
            },
        },
        {
            method: 'GET',
            pattern: '/internal/messages/{request_id}',
            handle: forMessage(statusOf),
        },
        {
            method: 'POST',
            pattern: '/internal/messages/{request_id}/send-now',
            handle: forMessage(sendNow),
        },
        {
            method: 'GET',
            pattern: '/internal/queue',
            handle: ({ query }) => {
                const [value, ...rest] = query.getAll('sender');
                const sender =
                    value === undefined || rest.length > 0
                        ? null
                        : parseSessionKey(value);

                return sender === null
                    ? Promise.resolve(errorResponse(422, 'invalid_sender'))
                    : withQueue(() => listOf(sender));
            },
        },
    ];
}
