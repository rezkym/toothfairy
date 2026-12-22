import assert from 'node:assert/strict';
import { createHmac } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { createServer } from 'node:http';
import type { IncomingHttpHeaders } from 'node:http';
import type { AddressInfo } from 'node:net';
import { describe, test } from 'node:test';
import type { TestContext } from 'node:test';

import { createMessageChecker } from '../src/message-check.ts';
import type { CheckOutcome } from '../src/message-check.ts';
import { CHECK_TIMEOUT_MS, UNSENDABLE_REASONS } from '../src/message-policy.ts';

// Harapan dari domains/12-whatsapp-service/spec.md §4.20 dan domains/12-whatsapp-service/backend.md §1
// (pertanyaan message.check). Kontrak jawaban dibaca dari berkas bersama yang
// juga dibaca test aplikasi. Server penerima nyata di 127.0.0.1; jam disuntik.
// 22 Des 2026 09.00.00 WIB = 02.00.00 UTC.
const T0 = Date.UTC(2026, 11, 22, 2, 0, 0);
const SECRET = 'rahasia-uji-pertanyaan';
const PATH = '/internal/whatsapp/events';
const SHORT_TIMEOUT_MS = 50;

type Contract = {
    request: { event: string; request_id: string; phone: string };
    send: unknown;
    reject: { send: false; reason: string }[];
    unanswered: unknown[];
};

const contract = JSON.parse(
    readFileSync(
        new URL('./fixtures/message-check-contract.json', import.meta.url),
        'utf8',
    ),
) as Contract;

type Received = {
    method: string;
    url: string;
    headers: IncomingHttpHeaders;
    rawBody: Buffer;
};

/** Jawaban aplikasi palsu: status, isi mentah, atau 'hang' (tidak pernah menjawab). */
type Reply = { status: number; body: string } | 'hang';

type Receiver = {
    url: string;
    received: Received[];
    reply: Reply;
};

async function startReceiver(t: TestContext, query = ''): Promise<Receiver> {
    const receiver: Receiver = {
        url: '',
        received: [],
        reply: { status: 200, body: JSON.stringify(contract.send) },
    };
    const server = createServer((req, res) => {
        const chunks: Buffer[] = [];
        req.on('data', (chunk: Buffer) => {
            chunks.push(chunk);
        });
        req.on('end', () => {
            receiver.received.push({
                method: req.method ?? '',
                url: req.url ?? '',
                headers: req.headers,
                rawBody: Buffer.concat(chunks),
            });

            if (receiver.reply === 'hang') {
                return;
            }

            const redirected =
                receiver.reply.status >= 300 && receiver.reply.status < 400;
            res.writeHead(
                receiver.reply.status,
                redirected ? { location: `${receiver.url}/pindah` } : {},
            );
            res.end(receiver.reply.body);
        });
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
    receiver.url = `http://127.0.0.1:${(server.address() as AddressInfo).port}${PATH}${query}`;

    return receiver;
}

/** Alamat yang menolak sambungan: port yang baru saja ditutup. */
async function closedUrl(): Promise<string> {
    const server = createServer();
    await new Promise<void>((resolve) => {
        server.listen(0, '127.0.0.1', resolve);
    });
    const { port } = server.address() as AddressInfo;
    await new Promise<void>((resolve) => {
        server.close(() => {
            resolve();
        });
    });

    return `http://127.0.0.1:${port}${PATH}`;
}

/** Pemeriksaan penerima: metode dan jalur mentah yang ia terima, rumus domains/12-whatsapp-service/backend.md §1. */
function receiverSignature(received: Received): string {
    return createHmac('sha256', SECRET)
        .update(
            Buffer.concat([
                Buffer.from(
                    `${String(received.headers['x-timestamp'])}.${received.method}.${received.url}.`,
                ),
                received.rawBody,
            ]),
        )
        .digest('hex');
}

function ask(
    url: string,
    options: { timeoutMs?: number; signal?: AbortSignal } = {},
): Promise<CheckOutcome> {
    const checker = createMessageChecker({
        url,
        secret: SECRET,
        nowMs: () => T0,
        timeoutMs: options.timeoutMs ?? SHORT_TIMEOUT_MS,
    });

    return checker.check(
        contract.request.request_id,
        contract.request.phone,
        options.signal ?? new AbortController().signal,
    );
}

void describe('G5-periksa-kirim, domains/12-whatsapp-service/backend.md §1: isi dan tanda tangan message.check', () => {
    void test('body sama persis dengan contoh di berkas kontrak, kunci berurutan tanpa kunci lain', async (t) => {
        const receiver = await startReceiver(t);

        await ask(receiver.url);

        assert.equal(receiver.received.length, 1);
        assert.equal(receiver.received[0]?.method, 'POST');
        assert.equal(
            receiver.received[0]?.rawBody.toString('utf8'),
            JSON.stringify(contract.request),
        );
        assert.equal(
            receiver.received[0]?.headers['content-type'],
            'application/json',
        );
    });

    for (const query of ['', '?sumber=layanan&b=2']) {
        void test(`tanda tangan sah atas POST dan jalur ${query === '' ? 'tanpa query' : 'dengan query'}`, async (t) => {
            const receiver = await startReceiver(t, query);

            await ask(receiver.url);

            const received = receiver.received[0];
            assert.ok(received);
            assert.equal(received.url, `${PATH}${query}`);
            assert.equal(
                received.headers['x-timestamp'],
                String(Math.floor(T0 / 1000)),
            );
            assert.equal(
                received.headers['x-signature'],
                receiverSignature(received),
            );
        });
    }
});

void describe('G5-periksa-kirim, domains/12-whatsapp-service/spec.md §4.20: jawaban yang dikenal', () => {
    void test('200 {"send":true}: boleh', async (t) => {
        const receiver = await startReceiver(t);

        assert.deepEqual(await ask(receiver.url), { result: 'send' });
    });

    for (const answer of contract.reject) {
        void test(`200 ${JSON.stringify(answer)}: tidak boleh dengan kode ${answer.reason}`, async (t) => {
            const receiver = await startReceiver(t);
            receiver.reply = { status: 200, body: JSON.stringify(answer) };

            assert.deepEqual(await ask(receiver.url), {
                result: 'reject',
                reason: answer.reason,
            });
        });
    }

    for (const answer of contract.unanswered) {
        void test(`200 ${JSON.stringify(answer)}: tidak terjawab`, async (t) => {
            const receiver = await startReceiver(t);
            receiver.reply = { status: 200, body: JSON.stringify(answer) };

            assert.deepEqual(await ask(receiver.url), {
                result: 'unanswered',
                httpStatus: 200,
            });
        });
    }
});

void describe('G5-periksa-kirim, domains/12-whatsapp-service/spec.md §4.20: jawaban yang tidak sah dianggap tidak terjawab', () => {
    for (const [status, body] of [
        [401, '{"error_code":"invalid_signature"}'],
        [404, ''],
        [422, '{"error_code":"invalid_event"}'],
        [500, ''],
        [503, ''],
        [302, ''],
    ] as const) {
        void test(`status ${String(status)} (aplikasi lama atau galat) tidak terjawab; pengalihan tidak diikuti`, async (t) => {
            const receiver = await startReceiver(t);
            receiver.reply = { status, body };

            assert.deepEqual(await ask(receiver.url), {
                result: 'unanswered',
                httpStatus: status,
            });
            assert.equal(receiver.received.length, 1);
        });
    }

    void test('isi jawaban bukan JSON ("ok") tidak terjawab', async (t) => {
        const receiver = await startReceiver(t);
        receiver.reply = { status: 200, body: 'ok' };

        assert.deepEqual(await ask(receiver.url), {
            result: 'unanswered',
            httpStatus: 200,
        });
    });

    void test('penerima menggantung melewati batas waktu: tidak terjawab dengan kelas galat', async (t) => {
        const receiver = await startReceiver(t);
        receiver.reply = 'hang';

        const outcome = await ask(receiver.url);

        assert.equal(outcome.result, 'unanswered');
        assert.equal('httpStatus' in outcome, false);
        assert.ok('errorClass' in outcome && outcome.errorClass.length > 0);
    });

    void test('sambungan ditolak: tidak terjawab dengan kelas galat', async () => {
        const outcome = await ask(await closedUrl());

        assert.equal(outcome.result, 'unanswered');
        assert.ok('errorClass' in outcome && outcome.errorClass.length > 0);
    });

    void test('batas waktu bawaan sama dengan CHECK_TIMEOUT_MS (5 dtk)', () => {
        assert.equal(CHECK_TIMEOUT_MS, 5_000);
    });

    void test('AbortSignal dibatalkan: pertanyaan berhenti tanpa jawaban boleh', async (t) => {
        const receiver = await startReceiver(t);
        receiver.reply = 'hang';
        const controller = new AbortController();

        const pending = ask(receiver.url, {
            timeoutMs: CHECK_TIMEOUT_MS,
            signal: controller.signal,
        });
        controller.abort();
        const outcome = await pending;

        assert.equal(outcome.result, 'unanswered');
        assert.ok('errorClass' in outcome && outcome.errorClass.length > 0);
    });
});

void describe('G5-periksa-kirim: daftar kode alasan ditulis satu kali', () => {
    void test('larik kode di message-policy.ts sama persis (isi dan urutan) dengan reject di berkas kontrak', () => {
        assert.deepEqual(
            [...UNSENDABLE_REASONS],
            contract.reject.map((answer) => answer.reason),
        );
    });
});
