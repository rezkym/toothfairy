// Rute dengan jalur dinamis: domains/12-whatsapp-service/backend.md §1. Urutan
// pemeriksaan (404, 405, 413, 401) dan tanda tangan tetap di server.ts.
export type HttpMethod = 'GET' | 'POST' | 'DELETE';

export type RouteRequest = {
    params: Record<string, string>;
    query: URLSearchParams;
    rawBody: Buffer;
};

export type RouteResponse = { status: number; body: unknown };

export type Route = {
    method: HttpMethod;
    /** Segmen `{nama}` dinamis, mis. `/internal/sessions/{key}/reset`. */
    pattern: string;
    handle(request: RouteRequest): Promise<RouteResponse>;
};

export type RouteMatch = { route: Route; params: Record<string, string> };

const DYNAMIC_SEGMENT = /^\{(\w+)\}$/;

export const PHONE_FORMAT = /^62\d{8,13}$/;
export const UUID_FORMAT =
    /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;

/** Segmen yang tidak bisa di-decode = jalur tidak dikenal (null). */
function decodeSegment(segment: string): string | null {
    try {
        return decodeURIComponent(segment);
    } catch {
        return null;
    }
}

function matchPattern(
    pattern: string,
    path: string,
): Record<string, string> | null {
    const expected = pattern.split('/');
    const actual = path.split('/');

    if (expected.length !== actual.length) {
        return null;
    }

    const params: Record<string, string> = {};

    for (const [index, part] of expected.entries()) {
        const segment = actual[index] ?? '';
        const name = DYNAMIC_SEGMENT.exec(part)?.[1];

        if (name === undefined) {
            if (part !== segment) {
                return null;
            }

            continue;
        }

        const value = decodeSegment(segment);

        if (value === null || value === '') {
            return null;
        }

        params[name] = value;
    }

    return params;
}

/** Satu pola hanya punya satu metode, jadi metode diperiksa pemanggil. */
export function findRoute(
    routes: readonly Route[],
    path: string,
): RouteMatch | null {
    for (const route of routes) {
        const params = matchPattern(route.pattern, path);

        if (params !== null) {
            return { route, params };
        }
    }

    return null;
}

export function errorResponse(
    status: number,
    errorCode: string,
): RouteResponse {
    return { status, body: { error_code: errorCode } };
}

/** Body JSON berupa objek; null bila rusak atau bukan objek. */
export function parseJsonObject(rawBody: Buffer): object | null {
    let parsed: unknown;

    try {
        parsed = JSON.parse(rawBody.toString('utf8'));
    } catch {
        return null;
    }

    return typeof parsed === 'object' &&
        parsed !== null &&
        !Array.isArray(parsed)
        ? parsed
        : null;
}

/** Nama kelas galat untuk log; pesan galatnya bisa memuat data. */
export function errorClass(error: unknown): string {
    return error instanceof Error ? error.name : 'unknown';
}

// Kode galat sistem atau mysql2 (ECONNREFUSED, HANDSHAKE_NO_SSL_SUPPORT, ...).
const ERROR_CODE_FORMAT = /^[A-Z0-9_]{1,64}$/;

export type DatabaseErrorFields = { error_class: string; error_code?: string };

/** Isi log galat database: kelas dan kode galat, tidak pernah pesannya. */
export function databaseErrorFields(error: unknown): DatabaseErrorFields {
    const code: unknown =
        error instanceof Error ? Reflect.get(error, 'code') : undefined;

    return typeof code === 'string' && ERROR_CODE_FORMAT.test(code)
        ? { error_class: errorClass(error), error_code: code }
        : { error_class: errorClass(error) };
}
