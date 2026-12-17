import { createHmac } from 'node:crypto';
import { request as httpRequest } from 'node:http';
import type { AddressInfo } from 'node:net';
import type { TestContext } from 'node:test';

import type { Route } from '../../src/http-routes.ts';
import { createServer } from '../../src/server.ts';
import type { WhatsappConnection } from '../../src/whatsapp-connection.ts';

// Server nyata di 127.0.0.1 port 0 dengan koneksi WhatsApp palsu. Tanda tangan
// dihitung sendiri di sini dari rumus domains/12-whatsapp-service/backend.md §1:
// rute baru mengikat metode dan jalur mentah, empat rute lama tidak.
export const TEST_SECRET = 'rahasia-uji-rute';

export type TestServer = {
    baseUrl: string;
    port: number;
    clock: { now: number };
    logs: string[];
    /** Pesan yang terkirim lewat rute lama send-otp. */
    sent: { phone: string; message: string }[];
};

export type TestLog = (
    level: string,
    event: string,
    fields?: Record<string, unknown>,
) => void;

export async function startRouteServer(
    t: TestContext,
    startMs: number,
    createRoutes: (tools: {
        clock: { now: number };
        log: TestLog;
    }) => readonly Route[],
): Promise<TestServer> {
    const clock = { now: startMs };
    const logs: string[] = [];
    const sent: TestServer['sent'] = [];
    const log: TestLog = (level, event, fields) => {
        logs.push(JSON.stringify({ level, event, ...fields }));
    };
    const connection: WhatsappConnection = {
        getState: () => 'connected',
        getAccount: () => null,
        getQr: () => null,
        sendText: (phone, message) => {
            sent.push({ phone, message });

            return Promise.resolve();
        },
        resetPairing: () =>
            Promise.resolve({ ok: true, deviceUnlinked: false }),
    };
    const server = createServer({
        secret: TEST_SECRET,
        connection,
        nowMs: () => clock.now,
        log,
        routes: createRoutes({ clock, log }),
    });

    await new Promise<void>((resolve) => {
        server.listen(0, '127.0.0.1', resolve);
    });
    t.after(async () => {
        server.closeAllConnections();
        await new Promise<void>((resolve) => {
            server.close(() => {
                resolve();
            });
        });
    });

    const { port } = server.address() as AddressInfo;

    return { baseUrl: `http://127.0.0.1:${port}`, port, clock, logs, sent };
}

/** Bentuk tanda tangan: metode dan jalur mentah (rute baru) atau bentuk lama. */
export type SignedAs = { method: string; path: string } | 'legacy';

export function signRequest(
    timestamp: string,
    rawBody: Buffer,
    signedAs: SignedAs,
    key = TEST_SECRET,
): string {
    const scope =
        signedAs === 'legacy' ? '' : `${signedAs.method}.${signedAs.path}.`;

    return createHmac('sha256', key)
        .update(Buffer.concat([Buffer.from(`${timestamp}.${scope}`), rawBody]))
        .digest('hex');
}

export type CallOptions = {
    body?: string;
    signed?: boolean;
    timestamp?: string;
    signature?: string;
    /** Bawaan: metode dan jalur permintaan ini persis seperti dikirim. */
    signedAs?: SignedAs;
};

export type CallResult = { status: number; headers: Headers; text: string };

function signedHeaders(
    server: TestServer,
    request: { method: string; path: string },
    rawBody: Buffer,
    options: CallOptions,
): Record<string, string> {
    if (options.signed === false) {
        return {};
    }

    const timestamp =
        options.timestamp ?? String(Math.floor(server.clock.now / 1000));

    return {
        'x-timestamp': timestamp,
        'x-signature':
            options.signature ??
            signRequest(timestamp, rawBody, options.signedAs ?? request),
    };
}

export async function call(
    server: TestServer,
    method: string,
    path: string,
    options: CallOptions = {},
): Promise<CallResult> {
    const rawBody = Buffer.from(options.body ?? '');
    const response = await fetch(`${server.baseUrl}${path}`, {
        method,
        headers: signedHeaders(server, { method, path }, rawBody, options),
        ...(options.body === undefined ? {} : { body: rawBody }),
    });

    return {
        status: response.status,
        headers: response.headers,
        text: await response.text(),
    };
}

export function json(result: CallResult): unknown {
    return JSON.parse(result.text);
}

/** Jalur dikirim apa adanya: `fetch` merapikan `..` sebelum mengirim. */
export function callRawPath(
    server: TestServer,
    method: string,
    path: string,
): Promise<{ status: number; text: string }> {
    return new Promise((resolve, reject) => {
        const req = httpRequest(
            {
                host: '127.0.0.1',
                port: server.port,
                method,
                path,
                headers: signedHeaders(
                    server,
                    { method, path },
                    Buffer.alloc(0),
                    {},
                ),
            },
            (res) => {
                const chunks: Buffer[] = [];
                res.on('data', (chunk: Buffer) => {
                    chunks.push(chunk);
                });
                res.on('end', () => {
                    resolve({
                        status: res.statusCode ?? 0,
                        text: Buffer.concat(chunks).toString('utf8'),
                    });
                });
            },
        );
        req.on('error', reject);
        req.end();
    });
}
