import { createServer as createHttpServer } from 'node:http';
import type { IncomingMessage, Server, ServerResponse } from 'node:http';
import { isIP } from 'node:net';
import { fileURLToPath } from 'node:url';

import QRCode from 'qrcode';

import { readCallbackConfig } from './callback-config.ts';
import {
    createDatabasePool,
    ensureSchema,
    readDatabaseConfig,
} from './database.ts';
import { createFinalReporter } from './final-reporter.ts';
import { errorClass, findRoute } from './http-routes.ts';
import type { Route } from './http-routes.ts';
import { createMessageChecker } from './message-check.ts';
import { createMessageDispatcher } from './message-dispatcher.ts';
import { createMessageStore } from './message-store.ts';
import { createQueueRoutes } from './queue-routes.ts';
import { createSessionRoutes } from './session-routes.ts';
import { verifySignature } from './signature.ts';
import type { Log } from './whatsapp-connection.ts';

// Kontrak HTTP dan kode galat: domains/12-whatsapp-service/backend.md §1 dan §7.
const DEFAULT_HOST = '127.0.0.1';
const DEFAULT_PORT = 3001;
// Alamat bind: IP (v4/v6) atau nama host; tanpa spasi, skema, atau port.
const HOSTNAME_FORMAT = /^[A-Za-z0-9.-]+$/;
const MAX_BODY_BYTES = 16 * 1024;
const REQUEST_TIMEOUT_MS = 10_000;

export type ServerDeps = {
    secret: string;
    nowMs: () => number;
    log: Log;
    routes: readonly Route[];
};

export type Config =
    | { ok: true; secret: string; port: number; host: string }
    | {
          ok: false;
          errorCode: 'secret_missing' | 'port_invalid' | 'host_invalid';
      };

export function renderQrDataUrl(qr: string): Promise<string> {
    return QRCode.toDataURL(qr, { margin: 2, width: 320 });
}

/** Konfigurasi dari environment; secret kosong = menolak start (06 Bagian D). */
export function readConfig(env: Record<string, string | undefined>): Config {
    const secret = env.WHATSAPP_SERVICE_SECRET ?? '';

    if (secret.trim() === '') {
        return { ok: false, errorCode: 'secret_missing' };
    }

    const rawPort = env.PORT ?? '';
    const port = rawPort === '' ? DEFAULT_PORT : Number(rawPort);

    if (
        rawPort !== '' &&
        (!/^\d+$/.test(rawPort) || port < 1 || port > 65535)
    ) {
        return { ok: false, errorCode: 'port_invalid' };
    }

    // D-394: kosong = bawaan 127.0.0.1; container staging memakai 0.0.0.0.
    const rawHost = env.HOST ?? '';

    if (
        rawHost !== '' &&
        isIP(rawHost) === 0 &&
        !HOSTNAME_FORMAT.test(rawHost)
    ) {
        return { ok: false, errorCode: 'host_invalid' };
    }

    return {
        ok: true,
        secret,
        port,
        host: rawHost === '' ? DEFAULT_HOST : rawHost,
    };
}

function writeJson(
    res: ServerResponse,
    status: number,
    body: unknown,
    headers: Record<string, string> = {},
): void {
    const payload = Buffer.from(JSON.stringify(body));

    res.writeHead(status, {
        'Content-Type': 'application/json; charset=utf-8',
        'Content-Length': payload.length,
        'Cache-Control': 'no-store',
        ...headers,
    });
    res.end(payload);
}

function readBody(req: IncomingMessage): Promise<Buffer | 'too_large'> {
    return new Promise((resolve, reject) => {
        const chunks: Buffer[] = [];
        let size = 0;
        let settled = false;

        req.on('data', (chunk: Buffer) => {
            if (settled) {
                return;
            }

            size += chunk.length;

            if (size > MAX_BODY_BYTES) {
                settled = true;
                resolve('too_large');

                return;
            }

            chunks.push(chunk);
        });
        req.on('end', () => {
            if (!settled) {
                settled = true;
                resolve(Buffer.concat(chunks));
            }
        });
        req.on('error', (error) => {
            if (!settled) {
                settled = true;
                reject(error);
            }
        });
    });
}

function singleHeader(req: IncomingMessage, name: string): string | undefined {
    const value = req.headers[name];

    return typeof value === 'string' ? value : undefined;
}

export function createRequestHandler(
    deps: ServerDeps,
): (req: IncomingMessage, res: ServerResponse) => void {
    const { secret, nowMs, log, routes } = deps;

    const handle = async (
        req: IncomingMessage,
        res: ServerResponse,
        target: { path: string },
    ): Promise<void> => {
        const url = req.url ?? '';
        const queryStart = url.indexOf('?');
        const path = queryStart === -1 ? url : url.slice(0, queryStart);
        const match = findRoute(routes, path);

        if (match === null) {
            writeJson(res, 404, { error_code: 'not_found' });

            return;
        }

        // Pola jalur, bukan nilai yang dikirim, yang masuk log.
        target.path = match.route.pattern;
        const expectedMethod = match.route.method;

        if (req.method !== expectedMethod) {
            writeJson(
                res,
                405,
                { error_code: 'method_not_allowed' },
                { Allow: expectedMethod },
            );

            return;
        }

        const rawBody = await readBody(req);

        if (rawBody === 'too_large') {
            writeJson(
                res,
                413,
                { error_code: 'payload_too_large' },
                { Connection: 'close' },
            );
            res.once('finish', () => {
                req.destroy();
            });

            return;
        }

        const signed = verifySignature({
            secret,
            timestamp: singleHeader(req, 'x-timestamp'),
            signature: singleHeader(req, 'x-signature'),
            rawBody,
            nowSeconds: Math.floor(nowMs() / 1000),
            request: { method: req.method, path: url },
        });

        if (!signed) {
            log('warn', 'signature_rejected', { path: target.path });
            writeJson(res, 401, { error_code: 'invalid_signature' });

            return;
        }

        const response = await match.route.handle({
            params: match.params,
            query: new URLSearchParams(
                queryStart === -1 ? '' : url.slice(queryStart + 1),
            ),
            rawBody,
        });

        writeJson(res, response.status, response.body);
    };

    return (req, res) => {
        const startedAt = nowMs();
        const target = { path: 'unknown' };

        res.on('finish', () => {
            log('info', 'request', {
                method: req.method ?? '',
                path: target.path,
                status: res.statusCode,
                duration_ms: nowMs() - startedAt,
            });
        });

        handle(req, res, target).catch((error: unknown) => {
            log('error', 'request_failed', { error_class: errorClass(error) });

            if (!res.headersSent) {
                writeJson(res, 500, { error_code: 'internal_error' });
            }
        });
    };
}

export function createServer(deps: ServerDeps): Server {
    return createHttpServer(
        {
            requestTimeout: REQUEST_TIMEOUT_MS,
            headersTimeout: REQUEST_TIMEOUT_MS,
        },
        createRequestHandler(deps),
    );
}

const consoleLog: Log = (level, event, fields) => {
    const line = JSON.stringify({
        time: new Date().toISOString(),
        level,
        event,
        ...fields,
    });

    if (level === 'info') {
        console.log(line);
    } else {
        console.error(line);
    }
};

function rejectConfig(errorCode: string): void {
    consoleLog('error', 'config_invalid', { error_code: errorCode });
    process.exitCode = 1;
}

async function main(): Promise<void> {
    const config = readConfig(process.env);

    if (!config.ok) {
        rejectConfig(config.errorCode);

        return;
    }

    // D-812: tanpa konfigurasi database yang sah service menolak menyala.
    const databaseConfig = readDatabaseConfig(process.env);

    if (!databaseConfig.ok) {
        rejectConfig(databaseConfig.errorCode);

        return;
    }

    // Tanpa alamat laporan, hasil kiriman tidak pernah sampai ke aplikasi (D-747).
    const callbackConfig = readCallbackConfig(process.env);

    if (!callbackConfig.ok) {
        rejectConfig(callbackConfig.errorCode);

        return;
    }

    // File sesi dibuat hanya-pemilik (04-security-privacy.md §Secret).
    process.umask(0o077);

    // Baileys baru dimuat setelah konfigurasi lolos; test server tidak memuatnya.
    const { startWhatsappConnection } =
        await import('./whatsapp-connection.ts');
    const { createSessionRegistry } = await import('./session-registry.ts');
    // Banyak sesi: storage/auth/<kunci>/ (domains/12-whatsapp-service/spec.md §4.10).
    const registry = createSessionRegistry({
        rootDir: fileURLToPath(new URL('../storage/auth', import.meta.url)),
        log: consoleLog,
        startConnection: startWhatsappConnection,
    });

    // Sesi versi lama gagal dipindah (D-742): log session_migration_failed sudah
    // ditulis; tanpa koneksi, server HTTP, maupun dispatcher.
    if (!(await registry.start()).ok) {
        process.exitCode = 1;

        return;
    }

    // Pool menyambung saat dipakai. Jika database mati, dispatcher mencoba
    // menyambung lagi dan HTTP tetap melayani permintaan sesi.
    const pool = createDatabasePool(databaseConfig.config);
    const store = createMessageStore(pool);
    const dispatcher = createMessageDispatcher({
        store,
        prepare: async () => {
            await ensureSchema(pool);
            await store.failInterrupted(Date.now());
        },
        // Pertanyaan ke aplikasi tepat sebelum kirim pemberitahuan: alamat dan
        // kunci yang sama dengan laporan (domains/12-whatsapp-service/spec.md §4.20).
        checker: createMessageChecker({
            url: callbackConfig.url,
            secret: config.secret,
            nowMs: () => Date.now(),
        }),
        // Daftar sesi sudah dimuat (registry.start di atas) sebelum dispatcher
        // menyala: pesan cabang yang sesinya tersimpan tidak ditutup (D-743).
        getConnection: (sender) => registry.get(sender),
        nowMs: () => Date.now(),
        log: consoleLog,
    });
    const reporter = createFinalReporter({
        store,
        prepare: () => ensureSchema(pool),
        url: callbackConfig.url,
        secret: config.secret,
        nowMs: () => Date.now(),
        log: consoleLog,
    });
    const server = createServer({
        secret: config.secret,
        nowMs: () => Date.now(),
        log: consoleLog,
        routes: [
            ...createQueueRoutes({
                store,
                hasSession: (key) => registry.get(key) !== null,
                wake: () => {
                    dispatcher.wake();
                },
                nowMs: () => Date.now(),
                log: consoleLog,
            }),
            ...createSessionRoutes({
                registry,
                renderQr: renderQrDataUrl,
                log: consoleLog,
            }),
        ],
    });

    let stopping: Promise<void> | null = null;
    const stop = (): Promise<void> => {
        stopping ??= (async () => {
            server.close();
            server.closeIdleConnections();
            await Promise.all([dispatcher.stop(), reporter.stop()]);
            await registry.stop();

            try {
                await pool.end();
            } catch (error) {
                consoleLog('error', 'database_close_failed', {
                    error_class: errorClass(error),
                });
            }
        })();

        return stopping;
    };

    server.on('error', (error) => {
        consoleLog('error', 'server_failed', {
            error_class: errorClass(error),
        });
        process.exitCode = 1;
        void stop();
    });
    server.listen(config.port, config.host, () => {
        consoleLog('info', 'server_started', { port: config.port });
    });
    dispatcher.start();
    reporter.start();

    const shutdown = (signal: string): void => {
        consoleLog('info', 'shutdown', { signal });
        void stop().then(() => {
            process.exit(0);
        });
    };

    process.once('SIGINT', () => {
        shutdown('SIGINT');
    });
    process.once('SIGTERM', () => {
        shutdown('SIGTERM');
    });
}

if (import.meta.main) {
    try {
        await main();
    } catch (error) {
        consoleLog('error', 'startup_failed', {
            error_class: errorClass(error),
        });
        process.exitCode = 1;
    }
}
