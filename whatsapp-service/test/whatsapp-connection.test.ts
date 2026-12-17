import assert from 'node:assert/strict';
import {
    chmodSync,
    existsSync,
    mkdirSync,
    mkdtempSync,
    readdirSync,
    rmSync,
    statSync,
    writeFileSync,
} from 'node:fs';
import { join } from 'node:path';
import { describe, test } from 'node:test';
import type { TestContext } from 'node:test';
import { fileURLToPath } from 'node:url';

import {
    prepareAuthDirectory,
    startWhatsappConnection,
} from '../src/whatsapp-connection.ts';
import type {
    ConnectionUpdate,
    SocketUser,
    StartedConnection,
    WhatsappSocket,
} from '../src/whatsapp-connection.ts';

// Harapan diambil dari keputusan D-196 (pemetaan event → state, aturan
// reconnect, loggedOut → pindahkan sesi, sesi 700) dan 04-security-privacy.md §Secret.
// Socket selalu palsu: tidak ada Baileys sungguhan dan tidak ada jaringan.
const phone = '6281234567890';
const message = 'Kode OTP RAHASIA-123456';
const qrString = '2@string-qr-rahasia,kunci-publik,kunci-privat';
const fixedNow = new Date('2026-11-13T01:02:03.456Z');
const jid = `${phone}:12@s.whatsapp.net`;
const accountName = 'Klinik Dr. Edrizal Anis';
const storageRoot = fileURLToPath(new URL('../storage', import.meta.url));

// Kode berhenti Baileys (DisconnectReason, lib/Types/index.d.ts).
const code = {
    loggedOut: 401,
    forbidden: 403,
    timedOut: 408,
    multideviceMismatch: 411,
    connectionClosed: 428,
    connectionReplaced: 440,
    badSession: 500,
    restartRequired: 515,
};

type FakeSocket = WhatsappSocket & {
    emit: (update: ConnectionUpdate) => void;
    sent: { jid: string; text: string }[];
    ended: boolean;
    logoutCalls: number;
    logoutBehavior: () => Promise<void>;
    user: SocketUser | undefined;
};

type Harness = {
    authDir: string;
    root: string;
    sockets: FakeSocket[];
    scheduled: { run: () => void; delayMs: number }[];
    logs: string[];
    connection: StartedConnection;
    settle: () => Promise<void>;
    closeWith: (statusCode: number | undefined, index?: number) => void;
};

function createFakeSocket(): FakeSocket {
    let listener: (update: ConnectionUpdate) => void = () => undefined;
    const socket: FakeSocket = {
        sent: [],
        ended: false,
        logoutCalls: 0,
        logoutBehavior: () => Promise.resolve(),
        user: undefined,
        getUser: () => socket.user,
        emit: (update) => {
            listener(update);
        },
        onConnectionUpdate: (next) => {
            listener = next;
        },
        sendText: (jid, text) => {
            socket.sent.push({ jid, text });

            return Promise.resolve();
        },
        logout: () => {
            socket.logoutCalls += 1;

            return socket.logoutBehavior();
        },
        end: () => {
            socket.ended = true;

            return Promise.resolve();
        },
    };

    return socket;
}

function createRoot(t: TestContext): string {
    mkdirSync(storageRoot, { recursive: true });
    const root = mkdtempSync(join(storageRoot, 'test-'));

    t.after(() => {
        rmSync(root, { recursive: true, force: true });
    });

    return root;
}

function settle(): Promise<void> {
    return new Promise((resolve) => {
        setImmediate(resolve);
    });
}

async function start(
    t: TestContext,
    options: {
        openFailures?: number;
        logoutTimeoutMs?: number;
        folder?: string;
        clock?: { now: Date };
    } = {},
): Promise<Harness> {
    const root = createRoot(t);
    const authDir = join(root, options.folder ?? 'auth');
    const sockets: FakeSocket[] = [];
    const scheduled: Harness['scheduled'] = [];
    const logs: string[] = [];
    let failuresLeft = options.openFailures ?? 0;
    const connection = startWhatsappConnection({
        authDir,
        log: (level, event, fields) => {
            logs.push(JSON.stringify({ level, event, ...fields }));
        },
        now: () => options.clock?.now ?? fixedNow,
        ...(options.logoutTimeoutMs === undefined
            ? {}
            : { logoutTimeoutMs: options.logoutTimeoutMs }),
        schedule: (run, delayMs) => {
            scheduled.push({ run, delayMs });
        },
        openSocket: () => {
            if (failuresLeft > 0) {
                failuresLeft -= 1;

                return Promise.reject(new Error(`gagal buka ${phone}`));
            }

            const socket = createFakeSocket();
            sockets.push(socket);

            return Promise.resolve(socket);
        },
    });

    t.after(async () => {
        await connection.stop();
    });
    await settle();

    return {
        authDir,
        root,
        sockets,
        scheduled,
        logs,
        connection,
        settle,
        closeWith: (statusCode, index = sockets.length - 1) => {
            sockets[index]?.emit({
                connection: 'close',
                lastDisconnect: {
                    error:
                        statusCode === undefined
                            ? new Error('tanpa kode')
                            : { output: { statusCode } },
                },
            });
        },
    };
}

function mode(path: string): number {
    return statSync(path).mode & 0o777;
}

void describe('OPS-02, OPS-04, 04-security-privacy.md §Secret: folder sesi', () => {
    void test('prepareAuthDirectory membuat folder 700 dan memperbaiki folder lama yang lebih longgar', (t) => {
        const root = createRoot(t);
        const fresh = join(root, 'baru', 'auth');
        const loose = join(root, 'lama');
        mkdirSync(loose, { mode: 0o755 });

        prepareAuthDirectory(fresh);
        prepareAuthDirectory(loose);

        assert.equal(mode(fresh), 0o700);
        assert.equal(mode(loose), 0o700);
    });

    void test('start membuat storage/auth 700 dan membuka tepat satu socket', async (t) => {
        const h = await start(t);

        assert.equal(mode(h.authDir), 0o700);
        assert.equal(h.sockets.length, 1);
        assert.equal(h.connection.getState(), 'disconnected');
        assert.equal(h.connection.getQr(), null);
    });
});

void describe('OPS-02, OPS-04: pemetaan event Baileys → status koneksi', () => {
    void test('qr → needs_pairing dan QR terakhir disimpan; open → connected dan QR dikosongkan', async (t) => {
        const h = await start(t);
        const socket = h.sockets[0];

        socket?.emit({ qr: 'qr-pertama' });
        socket?.emit({ qr: qrString });

        assert.equal(h.connection.getState(), 'needs_pairing');
        assert.equal(h.connection.getQr(), qrString);

        socket?.emit({ connection: 'open' });

        assert.equal(h.connection.getState(), 'connected');
        assert.equal(h.connection.getQr(), null);
    });

    void test('connecting tidak mengubah status; close biasa → disconnected, QR kosong, reconnect terjadwal 1 dtk', async (t) => {
        const h = await start(t);
        const socket = h.sockets[0];
        socket?.emit({ connection: 'open' });

        socket?.emit({ connection: 'connecting' });
        assert.equal(h.connection.getState(), 'connected');

        socket?.emit({ qr: qrString });
        h.closeWith(code.timedOut);

        assert.equal(h.connection.getState(), 'disconnected');
        assert.equal(h.connection.getQr(), null);
        assert.deepEqual(
            h.scheduled.map((item) => item.delayMs),
            [1000],
        );
    });
});

void describe('OPS-04: aturan reconnect', () => {
    void test('backoff 1, 2, 4, 8, 16, 30, 30 dtk selama belum pernah open, lalu kembali 1 dtk setelah open', async (t) => {
        const h = await start(t);
        const delays: number[] = [];

        for (let attempt = 0; attempt < 7; attempt += 1) {
            h.closeWith(code.connectionClosed);
            const next = h.scheduled.at(-1);
            delays.push(next?.delayMs ?? -1);
            next?.run();
            await h.settle();
        }

        assert.deepEqual(delays, [1000, 2000, 4000, 8000, 16000, 30000, 30000]);
        assert.equal(h.sockets.length, 8);

        h.sockets.at(-1)?.emit({ connection: 'open' });
        h.closeWith(code.connectionClosed);

        assert.equal(h.scheduled.at(-1)?.delayMs, 1000);
    });

    void test('kode tak dikenal atau tanpa kode juga reconnect dengan backoff', async (t) => {
        const h = await start(t);

        h.closeWith(undefined);

        assert.equal(h.connection.getState(), 'disconnected');
        assert.equal(h.scheduled.length, 1);
    });

    void test('restartRequired (515, setelah pairing) membuka socket baru segera tanpa menunggu timer', async (t) => {
        const h = await start(t);
        h.sockets[0]?.emit({ qr: qrString });

        h.closeWith(code.restartRequired);
        await h.settle();

        assert.equal(h.sockets.length, 2);
        assert.equal(h.scheduled.length, 0);
    });

    void test('connectionReplaced, forbidden, badSession, multideviceMismatch tidak reconnect otomatis', async (t) => {
        for (const statusCode of [
            code.connectionReplaced,
            code.forbidden,
            code.badSession,
            code.multideviceMismatch,
        ]) {
            const h = await start(t);
            writeFileSync(join(h.authDir, 'creds.json'), '{}');
            h.sockets[0]?.emit({ connection: 'open' });

            h.closeWith(statusCode);
            await h.settle();

            assert.equal(
                h.connection.getState(),
                'disconnected',
                String(statusCode),
            );
            assert.equal(h.sockets.length, 1, String(statusCode));
            assert.equal(h.scheduled.length, 0, String(statusCode));
            assert.equal(
                existsSync(join(h.authDir, 'creds.json')),
                true,
                `sesi tidak disentuh ${statusCode}`,
            );
        }
    });

    void test('event dari socket lama diabaikan setelah socket baru dibuka', async (t) => {
        const h = await start(t);

        h.closeWith(code.restartRequired);
        await h.settle();
        h.sockets[0]?.emit({ connection: 'open' });

        assert.equal(h.connection.getState(), 'disconnected');

        h.sockets[1]?.emit({ connection: 'open' });

        assert.equal(h.connection.getState(), 'connected');
    });

    void test('gagal membuka socket dicatat terklasifikasi (tanpa pesan error) lalu dicoba lagi dengan backoff', async (t) => {
        const h = await start(t, { openFailures: 1 });

        assert.equal(h.sockets.length, 0);
        assert.deepEqual(
            h.scheduled.map((item) => item.delayMs),
            [1000],
        );
        assert.equal(
            h.logs.some((line) => line.includes('"error_class":"Error"')),
            true,
        );
        assert.equal(h.logs.join('\n').includes(phone), false);

        h.scheduled[0]?.run();
        await h.settle();

        assert.equal(h.sockets.length, 1);
    });

    void test('stop menutup socket aktif (tanpa logout)', async (t) => {
        const h = await start(t);
        h.sockets[0]?.emit({ connection: 'open' });

        await h.connection.stop();

        assert.equal(h.sockets[0]?.ended, true);
    });

    void test('stop membatalkan semua reconnect yang sudah terjadwal (timer lama tidak membuka socket)', async (t) => {
        const h = await start(t);
        h.closeWith(code.connectionClosed);
        h.scheduled[0]?.run();
        await h.settle();
        h.closeWith(code.connectionClosed);

        assert.equal(h.scheduled.length, 2);

        await h.connection.stop();
        for (const item of h.scheduled) {
            item.run();
        }
        await h.settle();

        assert.equal(h.sockets.length, 2);
    });

    void test('stop membatalkan reconnect yang sudah terjadwal', async (t) => {
        const h = await start(t);
        h.closeWith(code.connectionClosed);

        await h.connection.stop();
        h.scheduled[0]?.run();
        await h.settle();

        assert.equal(h.sockets.length, 1);
    });
});

void describe('OPS-04, D-196: loggedOut → needs_pairing dan sesi dipindahkan, bukan dihapus', () => {
    void test('401 memindahkan storage/auth ke auth-logged-out-<waktu>, membuat auth baru 700, dan membuka socket baru yang memancarkan QR', async (t) => {
        const h = await start(t);
        writeFileSync(join(h.authDir, 'creds.json'), '{"lama":true}');
        h.sockets[0]?.emit({ connection: 'open' });

        h.closeWith(code.loggedOut);
        await h.settle();

        const moved = join(h.root, 'auth-logged-out-2026-11-13T01-02-03-456Z');

        assert.equal(h.connection.getState(), 'needs_pairing');
        assert.equal(
            existsSync(join(moved, 'creds.json')),
            true,
            'sesi lama utuh',
        );
        assert.equal(mode(moved), 0o700);
        assert.deepEqual(readdirSync(h.authDir), [], 'folder auth baru kosong');
        assert.equal(mode(h.authDir), 0o700);
        assert.equal(h.sockets.length, 2);
        assert.equal(h.scheduled.length, 0);

        h.sockets[1]?.emit({ qr: qrString });

        assert.equal(h.connection.getState(), 'needs_pairing');
        assert.equal(h.connection.getQr(), qrString);
    });
});

void describe('OPS-04, D-202: reset pairing eksplisit (Superadmin)', () => {
    const movedDir = (root: string): string =>
        join(root, 'auth-logged-out-2026-11-13T01-02-03-456Z');

    void test('connected → logout ke WhatsApp, sesi dipindah (tidak dihapus), socket baru memancarkan QR', async (t) => {
        const h = await start(t);
        writeFileSync(join(h.authDir, 'creds.json'), '{"lama":true}');
        h.sockets[0]?.emit({ connection: 'open' });

        const result = await h.connection.resetPairing();
        await h.settle();

        assert.deepEqual(result, { ok: true, deviceUnlinked: true });
        assert.equal(h.sockets[0]?.logoutCalls, 1);
        assert.equal(h.sockets[0]?.ended, true);
        assert.equal(
            existsSync(join(movedDir(h.root), 'creds.json')),
            true,
            'sesi lama utuh',
        );
        assert.equal(mode(movedDir(h.root)), 0o700);
        assert.deepEqual(readdirSync(h.authDir), [], 'folder auth baru kosong');
        assert.equal(mode(h.authDir), 0o700);
        assert.equal(h.sockets.length, 2);
        assert.equal(h.connection.getState(), 'needs_pairing');
        assert.equal(h.connection.getQr(), null);

        // Event dari socket lama diabaikan.
        h.sockets[0]?.emit({ connection: 'open' });

        assert.equal(h.connection.getState(), 'needs_pairing');

        h.sockets[1]?.emit({ qr: qrString });

        assert.equal(h.connection.getQr(), qrString);
    });

    void test('logout gagal → tetap pindah sesi dan buka socket baru, device_unlinked=false, log tanpa pesan error', async (t) => {
        const h = await start(t);
        writeFileSync(join(h.authDir, 'creds.json'), '{"lama":true}');
        h.sockets[0]?.emit({ connection: 'open' });
        h.sockets[0]!.logoutBehavior = () =>
            Promise.reject(new Error(`gagal ${phone} ${qrString}`));

        const result = await h.connection.resetPairing();
        await h.settle();

        assert.deepEqual(result, { ok: true, deviceUnlinked: false });
        assert.equal(existsSync(join(movedDir(h.root), 'creds.json')), true);
        assert.equal(h.sockets.length, 2);
        assert.equal(h.connection.getState(), 'needs_pairing');

        const output = h.logs.join('\n');

        assert.equal(output.includes('logout_failed'), true);
        assert.equal(output.includes(phone), false);
        assert.equal(output.includes('string-qr-rahasia'), false);
    });

    void test('logout tidak selesai dalam batas waktu → dilanjutkan dengan device_unlinked=false', async (t) => {
        const h = await start(t, { logoutTimeoutMs: 20 });
        h.sockets[0]?.emit({ connection: 'open' });
        h.sockets[0]!.logoutBehavior = () => new Promise<void>(() => undefined);

        const result = await h.connection.resetPairing();
        await h.settle();

        assert.deepEqual(result, { ok: true, deviceUnlinked: false });
        assert.equal(existsSync(movedDir(h.root)), true);
        assert.equal(h.sockets.length, 2);
    });

    void test('needs_pairing → no-op: tanpa logout, tanpa folder baru, tanpa socket baru', async (t) => {
        const h = await start(t);
        h.sockets[0]?.emit({ qr: qrString });

        const result = await h.connection.resetPairing();
        await h.settle();

        assert.deepEqual(result, { ok: true, deviceUnlinked: false });
        assert.equal(h.sockets[0]?.logoutCalls, 0);
        assert.equal(existsSync(movedDir(h.root)), false);
        assert.equal(h.sockets.length, 1);
        assert.equal(h.connection.getQr(), qrString, 'QR yang tampil dipakai');
    });

    void test('disconnected (menunggu reconnect) → reset tetap berjalan dan membuka socket baru', async (t) => {
        const h = await start(t);
        writeFileSync(join(h.authDir, 'creds.json'), '{"lama":true}');
        h.sockets[0]?.emit({ connection: 'open' });
        h.closeWith(code.timedOut);

        assert.equal(h.connection.getState(), 'disconnected');

        const result = await h.connection.resetPairing();
        await h.settle();

        assert.equal(result.ok, true);
        assert.equal(existsSync(join(movedDir(h.root), 'creds.json')), true);
        assert.equal(h.sockets.length, 2);
        assert.equal(h.connection.getState(), 'needs_pairing');
    });

    void test('folder sesi gagal dipindah → ok=false, status disconnected, reconnect terjadwal', async (t) => {
        const h = await start(t);
        h.sockets[0]?.emit({ connection: 'open' });
        rmSync(h.authDir, { recursive: true, force: true });

        const result = await h.connection.resetPairing();
        await h.settle();

        assert.deepEqual(result, { ok: false });
        assert.equal(h.connection.getState(), 'disconnected');
        assert.equal(h.scheduled.length, 1);
        assert.equal(h.scheduled[0]?.delayMs, 1000);
        assert.equal(h.logs.join('\n').includes('session_move_failed'), true);
    });

    void test('dua permintaan bersamaan berbagi satu reset: logout sekali, satu folder pindahan, hasil sama', async (t) => {
        const h = await start(t);
        writeFileSync(join(h.authDir, 'creds.json'), '{"lama":true}');
        h.sockets[0]?.emit({ connection: 'open' });
        let release: () => void = () => undefined;
        h.sockets[0]!.logoutBehavior = () =>
            new Promise<void>((resolve) => {
                release = resolve;
            });

        const first = h.connection.resetPairing();
        const second = h.connection.resetPairing();
        await h.settle();
        release();
        const [one, two] = await Promise.all([first, second]);
        await h.settle();

        assert.deepEqual(one, { ok: true, deviceUnlinked: true });
        assert.deepEqual(two, one);
        assert.equal(h.sockets[0]?.logoutCalls, 1);
        assert.equal(h.sockets.length, 2);
        assert.deepEqual(
            readdirSync(h.root).filter((name) => name.startsWith('auth-')),
            ['auth-logged-out-2026-11-13T01-02-03-456Z'],
        );
    });

    void test('permintaan setelah reset selesai (status needs_pairing) adalah no-op', async (t) => {
        const h = await start(t);
        h.sockets[0]?.emit({ connection: 'open' });

        await h.connection.resetPairing();
        await h.settle();
        const again = await h.connection.resetPairing();
        await h.settle();

        assert.deepEqual(again, { ok: true, deviceUnlinked: false });
        assert.equal(h.sockets.length, 2);
        assert.equal(h.sockets[0]?.logoutCalls, 1);
        assert.equal(h.sockets[1]?.logoutCalls, 0);
    });

    void test('reconnect lama yang sudah terjadwal diabaikan setelah reset: hanya socket reset yang hidup, status tetap needs_pairing', async (t) => {
        const h = await start(t);
        writeFileSync(join(h.authDir, 'creds.json'), '{"lama":true}');
        h.sockets[0]?.emit({ connection: 'open' });
        h.closeWith(code.timedOut);

        assert.equal(h.scheduled.length, 1, 'reconnect terjadwal');

        await h.connection.resetPairing();
        await h.settle();

        assert.equal(h.sockets.length, 2);

        h.scheduled[0]?.run();
        await h.settle();

        assert.equal(h.sockets.length, 2, 'timer lama tidak membuka socket');
        assert.equal(h.sockets[1]?.ended, false, 'socket reset tetap hidup');
        assert.equal(h.connection.getState(), 'needs_pairing');

        h.sockets[1]?.emit({ qr: qrString });

        assert.equal(h.connection.getQr(), qrString);
    });

    void test('reset yang gagal memindah sesi menjadwalkan reconnect baru yang tetap berlaku, timer lama diabaikan', async (t) => {
        const h = await start(t);
        h.sockets[0]?.emit({ connection: 'open' });
        h.closeWith(code.timedOut);
        rmSync(h.authDir, { recursive: true, force: true });

        const result = await h.connection.resetPairing();
        await h.settle();

        assert.deepEqual(result, { ok: false });
        assert.equal(h.scheduled.length, 2);

        h.scheduled[0]?.run();
        await h.settle();

        assert.equal(h.sockets.length, 1, 'timer lama diabaikan');

        h.scheduled[1]?.run();
        await h.settle();

        assert.equal(h.sockets.length, 2, 'timer baru membuka socket');
    });

    void test('stop() tetap tidak pernah logout', async (t) => {
        const h = await start(t);
        h.sockets[0]?.emit({ connection: 'open' });

        await h.connection.stop();

        assert.equal(h.sockets[0]?.ended, true);
        assert.equal(h.sockets[0]?.logoutCalls, 0);
    });
});

void describe('OPS-01, OPS-03: kirim teks', () => {
    void test('mengirim { text } ke JID nomor@s.whatsapp.net lewat socket aktif', async (t) => {
        const h = await start(t);
        h.sockets[0]?.emit({ connection: 'open' });

        await h.connection.sendText(phone, message);

        assert.deepEqual(h.sockets[0]?.sent, [
            { jid: `${phone}@s.whatsapp.net`, text: message },
        ]);
    });

    void test('menolak mengirim bila belum connected', async (t) => {
        const h = await start(t);

        await assert.rejects(() => h.connection.sendText(phone, message));
        assert.deepEqual(h.sockets[0]?.sent, []);
    });
});

void describe('OPS-01, domains/12-whatsapp-service/backend.md §1: log koneksi tidak memuat QR, pesan, atau nomor', () => {
    void test('semua kejadian koneksi tercatat tanpa data sensitif', async (t) => {
        const h = await start(t);
        const socket = h.sockets[0];
        socket?.emit({ qr: qrString });
        socket?.emit({ connection: 'open' });
        await h.connection.sendText(phone, message);
        h.closeWith(code.loggedOut);
        await h.settle();

        const output = h.logs.join('\n');

        assert.notEqual(output, '');
        assert.equal(output.includes('string-qr-rahasia'), false, 'string QR');
        assert.equal(output.includes('RAHASIA-123456'), false, 'isi pesan');
        assert.equal(output.includes(phone), false, 'nomor lengkap');
        assert.equal(output.includes('"status_code":401'), true);
    });
});

// MT-T11.2-01 (OPS-02, D-241 butir 2): identitas akun pengirim. Sumber Baileys: `socket.user` = `authState.creds.me`
// (`Contact`: `id` JID/LID `62xxx:NN@s.whatsapp.net`, `phoneNumber?`, `name?`, `notify?`, `verifiedName?`).
void describe('OPS-02, D-241: identitas akun pengirim di koneksi', () => {
    function open(h: Harness, user: SocketUser | undefined): void {
        const socket = h.sockets.at(-1);
        assert.ok(socket);
        socket.user = user;
        socket.emit({ connection: 'open' });
    }

    void test('belum tersambung: getAccount() null', async (t) => {
        const h = await start(t);

        assert.equal(h.connection.getAccount(), null);
    });

    void test('tersambung: nomor dari JID tanpa sufiks perangkat dan domain (format 62…), nama dari notify', async (t) => {
        const h = await start(t);

        open(h, { id: jid, notify: accountName });

        assert.deepEqual(h.connection.getAccount(), {
            phone,
            name: accountName,
        });
    });

    void test('id berupa LID: nomor diambil dari phoneNumber (PN) tanpa sufiks perangkat', async (t) => {
        const h = await start(t);

        open(h, {
            id: '1234567890123:5@lid',
            phoneNumber: `${phone}:5@s.whatsapp.net`,
            name: accountName,
        });

        assert.deepEqual(h.connection.getAccount(), {
            phone,
            name: accountName,
        });
    });

    void test('nama: notify, lalu verifiedName, lalu name; kosong/spasi → null', async (t) => {
        const h = await start(t);

        open(h, { id: jid, verifiedName: 'Nama Bisnis', name: 'Tersimpan' });
        assert.equal(h.connection.getAccount()?.name, 'Nama Bisnis');

        open(h, { id: jid, name: 'Tersimpan' });
        assert.equal(h.connection.getAccount()?.name, 'Tersimpan');

        open(h, { id: jid, notify: '   ' });
        assert.deepEqual(h.connection.getAccount(), { phone, name: null });

        open(h, { id: jid });
        assert.deepEqual(h.connection.getAccount(), { phone, name: null });
    });

    void test('hanya LID tanpa nomor, atau id bukan nomor 62: phone null (tidak menebak dari LID)', async (t) => {
        const h = await start(t);

        open(h, { id: '1234567890123:5@lid', notify: accountName });
        assert.deepEqual(h.connection.getAccount(), {
            phone: null,
            name: accountName,
        });

        open(h, { id: 'abc@s.whatsapp.net' });
        assert.equal(h.connection.getAccount()?.phone, null);
    });

    void test('tersambung tetapi socket belum punya user: account null', async (t) => {
        const h = await start(t);

        open(h, undefined);

        assert.equal(h.connection.getState(), 'connected');
        assert.equal(h.connection.getAccount(), null);
    });

    void test('dikosongkan saat terputus, saat perlu pairing (QR), dan saat loggedOut', async (t) => {
        const h = await start(t);

        open(h, { id: jid, notify: accountName });
        h.closeWith(code.connectionClosed);
        assert.equal(h.connection.getAccount(), null);

        h.scheduled.at(-1)?.run();
        await h.settle();
        open(h, { id: jid, notify: accountName });
        h.sockets.at(-1)?.emit({ qr: qrString });
        assert.equal(h.connection.getState(), 'needs_pairing');
        assert.equal(h.connection.getAccount(), null);

        open(h, { id: jid, notify: accountName });
        h.closeWith(code.loggedOut);
        assert.equal(h.connection.getAccount(), null);
    });

    void test('dikosongkan saat reset pairing', async (t) => {
        const h = await start(t);

        open(h, { id: jid, notify: accountName });
        assert.notEqual(h.connection.getAccount(), null);

        await h.connection.resetPairing();

        assert.equal(h.connection.getAccount(), null);
    });

    void test('04-security-privacy.md §Privasi (WhatsApp): nomor, JID, dan nama akun tidak pernah masuk log', async (t) => {
        const h = await start(t);

        open(h, { id: jid, notify: accountName });
        h.closeWith(code.connectionClosed);
        open(h, { id: jid, notify: accountName });
        await h.connection.resetPairing();

        const text = h.logs.join('\n');
        assert.ok(h.logs.length > 0);
        assert.equal(text.includes(phone), false);
        assert.equal(text.includes('s.whatsapp.net'), false);
        assert.equal(text.includes(accountName), false);
        assert.equal(text.includes('8123456'), false);
    });
});

// Harapan dari domains/12-whatsapp-service/spec.md §4.10 dan D-741, D-743: banyak
// sesi dalam satu layanan. Nama arsip mengikuti nama folder sesi; hapus sesi =
// logout best-effort lalu hapus folder sesi aktif.
const stamp = '2026-11-13T01-02-03-456Z';

void describe('D-741: arsip sesi logged-out mengikuti nama folder sesi', () => {
    void test('main dan branch:3: loggedOut dan reset memindah ke <kunci>-logged-out-<waktu> di folder yang sama', async (t) => {
        for (const folder of ['main', 'branch:3']) {
            const h = await start(t, { folder });
            writeFileSync(
                join(h.authDir, 'creds.json'),
                `{"kunci":"${folder}"}`,
            );
            h.sockets[0]?.emit({ connection: 'open' });

            h.closeWith(code.loggedOut);
            await h.settle();

            const moved = join(h.root, `${folder}-logged-out-${stamp}`);

            assert.equal(existsSync(join(moved, 'creds.json')), true, folder);
            assert.equal(mode(moved), 0o700, folder);
            assert.deepEqual(readdirSync(h.authDir), [], folder);
            assert.equal(h.connection.getState(), 'needs_pairing', folder);
        }

        const h = await start(t, { folder: 'branch:3' });
        writeFileSync(join(h.authDir, 'creds.json'), '{"lama":true}');
        h.sockets[0]?.emit({ connection: 'open' });

        assert.deepEqual(await h.connection.resetPairing(), {
            ok: true,
            deviceUnlinked: true,
        });
        assert.equal(
            existsSync(
                join(h.root, `branch:3-logged-out-${stamp}`, 'creds.json'),
            ),
            true,
        );
    });
});

void describe('domains/12-whatsapp-service/spec.md §4.10: waktu tersambung terakhir', () => {
    void test('null sebelum pernah open; waktu open terakhir sejak proses mulai, tetap setelah putus', async (t) => {
        const clock = { now: new Date('2026-12-18T02:00:00.000Z') };
        const h = await start(t, { clock });

        assert.equal(h.connection.getLastConnectedAt(), null);

        h.sockets[0]?.emit({ connection: 'open' });

        assert.equal(
            h.connection.getLastConnectedAt()?.toISOString(),
            '2026-12-18T02:00:00.000Z',
        );

        clock.now = new Date('2026-12-18T02:05:00.000Z');
        h.closeWith(code.connectionClosed);

        assert.equal(
            h.connection.getLastConnectedAt()?.toISOString(),
            '2026-12-18T02:00:00.000Z',
            'putus tidak mengubah waktu terakhir',
        );

        h.scheduled.at(-1)?.run();
        await h.settle();
        clock.now = new Date('2026-12-18T02:06:00.000Z');
        h.sockets.at(-1)?.emit({ connection: 'open' });

        assert.equal(
            h.connection.getLastConnectedAt()?.toISOString(),
            '2026-12-18T02:06:00.000Z',
        );
    });
});

void describe('D-743: hapus sesi (discardSession)', () => {
    const archive = (root: string): string =>
        join(root, `auth-logged-out-2026-11-01T00-00-00-000Z`);

    void test('tanpa reopen: logout, socket ditutup, folder sesi aktif dihapus, arsip tetap, tidak ada socket baru', async (t) => {
        const h = await start(t);
        writeFileSync(join(h.authDir, 'creds.json'), '{"lama":true}');
        mkdirSync(archive(h.root));
        writeFileSync(join(archive(h.root), 'creds.json'), '{"arsip":true}');
        h.sockets[0]?.emit({ connection: 'open' });

        const result = await h.connection.discardSession({ reopen: false });
        await h.settle();

        assert.deepEqual(result, { ok: true, deviceUnlinked: true });
        assert.equal(h.sockets[0]?.logoutCalls, 1);
        assert.equal(h.sockets[0]?.ended, true);
        assert.equal(existsSync(h.authDir), false, 'folder sesi aktif dihapus');
        assert.equal(
            existsSync(join(archive(h.root), 'creds.json')),
            true,
            'arsip logged-out tetap',
        );
        assert.equal(h.sockets.length, 1);
        assert.equal(h.scheduled.length, 0);
        assert.notEqual(h.connection.getState(), 'connected');
    });

    void test('dengan reopen: folder sesi baru kosong 700 dan socket baru memancarkan QR', async (t) => {
        const h = await start(t);
        writeFileSync(join(h.authDir, 'creds.json'), '{"lama":true}');
        h.sockets[0]?.emit({ connection: 'open' });

        const result = await h.connection.discardSession({ reopen: true });
        await h.settle();

        assert.deepEqual(result, { ok: true, deviceUnlinked: true });
        assert.deepEqual(readdirSync(h.authDir), []);
        assert.equal(mode(h.authDir), 0o700);
        assert.equal(h.sockets.length, 2);
        assert.equal(h.connection.getState(), 'needs_pairing');
        assert.equal(h.connection.getAccount(), null);
        assert.deepEqual(
            readdirSync(h.root).filter((name) => name.includes('logged-out')),
            [],
            'hapus sesi tidak membuat arsip',
        );

        h.sockets[1]?.emit({ qr: qrString });

        assert.equal(h.connection.getQr(), qrString);
    });

    void test('logout gagal atau lambat: sesi tetap dihapus, deviceUnlinked=false, log tanpa pesan galat', async (t) => {
        const failing = await start(t);
        failing.sockets[0]?.emit({ connection: 'open' });
        failing.sockets[0]!.logoutBehavior = () =>
            Promise.reject(new Error(`gagal ${phone}`));

        assert.deepEqual(
            await failing.connection.discardSession({ reopen: false }),
            { ok: true, deviceUnlinked: false },
        );
        assert.equal(existsSync(failing.authDir), false);

        const output = failing.logs.join('\n');

        assert.equal(output.includes('logout_failed'), true);
        assert.equal(output.includes(phone), false);

        const slow = await start(t, { logoutTimeoutMs: 20 });
        slow.sockets[0]?.emit({ connection: 'open' });
        slow.sockets[0]!.logoutBehavior = () =>
            new Promise<void>(() => undefined);

        assert.deepEqual(
            await slow.connection.discardSession({ reopen: true }),
            { ok: true, deviceUnlinked: false },
        );
        await slow.settle();
        assert.equal(slow.sockets.length, 2);
    });

    void test('folder sesi gagal dihapus: ok=false, folder masih ada, log session_delete_failed, reconnect terjadwal', async (t) => {
        const h = await start(t);
        writeFileSync(join(h.authDir, 'creds.json'), '{"lama":true}');
        h.sockets[0]?.emit({ connection: 'open' });
        // Folder induk tidak bisa ditulis: folder sesi tidak bisa dihapus.
        chmodSync(h.root, 0o500);

        let result;

        try {
            result = await h.connection.discardSession({ reopen: false });
            await h.settle();
        } finally {
            chmodSync(h.root, 0o700);
        }

        assert.deepEqual(result, { ok: false });
        assert.equal(existsSync(h.authDir), true);
        assert.equal(h.connection.getState(), 'disconnected');
        assert.deepEqual(
            h.scheduled.map((item) => item.delayMs),
            [1000],
        );
        assert.equal(
            h.logs.some(
                (line) =>
                    line.includes('session_delete_failed') &&
                    line.includes('"error_class":"Error"'),
            ),
            true,
        );
    });

    void test('bersamaan dengan reset: berjalan berurutan, tidak pernah dua socket hidup', async (t) => {
        const h = await start(t);
        writeFileSync(join(h.authDir, 'creds.json'), '{"lama":true}');
        h.sockets[0]?.emit({ connection: 'open' });
        let release: () => void = () => undefined;
        h.sockets[0]!.logoutBehavior = () =>
            new Promise<void>((resolve) => {
                release = resolve;
            });

        const reset = h.connection.resetPairing();
        const discard = h.connection.discardSession({ reopen: true });
        await h.settle();

        assert.equal(h.sockets.length, 1, 'hapus menunggu reset selesai');

        release();
        await Promise.all([reset, discard]);
        await h.settle();

        assert.equal(
            h.sockets.filter((socket) => !socket.ended).length,
            1,
            'hanya satu socket hidup',
        );
        assert.equal(
            h.sockets[1]?.ended,
            true,
            'socket reset ditutup oleh hapus',
        );
        assert.deepEqual(readdirSync(h.authDir), []);
        assert.equal(h.connection.getState(), 'needs_pairing');
    });

    void test('timer reconnect lama dan event socket lama diabaikan setelah hapus sesi', async (t) => {
        const h = await start(t);
        h.sockets[0]?.emit({ connection: 'open' });
        h.closeWith(code.timedOut);

        assert.equal(h.scheduled.length, 1);

        await h.connection.discardSession({ reopen: false });
        h.scheduled[0]?.run();
        await h.settle();
        h.sockets[0]?.emit({ connection: 'open' });

        assert.equal(h.sockets.length, 1, 'timer lama tidak membuka socket');
        assert.notEqual(h.connection.getState(), 'connected');

        const reopened = await start(t);
        reopened.sockets[0]?.emit({ connection: 'open' });
        reopened.closeWith(code.timedOut);
        await reopened.connection.discardSession({ reopen: true });
        await reopened.settle();
        reopened.scheduled[0]?.run();
        await reopened.settle();
        reopened.sockets[0]?.emit({ connection: 'open' });

        assert.equal(reopened.sockets.length, 2, 'hanya socket baru');
        assert.equal(reopened.connection.getState(), 'needs_pairing');
    });
});
