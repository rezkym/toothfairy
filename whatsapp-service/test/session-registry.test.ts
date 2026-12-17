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
import { basename, join } from 'node:path';
import { describe, test } from 'node:test';
import type { TestContext } from 'node:test';
import { fileURLToPath } from 'node:url';

import { createSessionRegistry } from '../src/session-registry.ts';
import type { SessionRegistry } from '../src/session-registry.ts';
import { startWhatsappConnection } from '../src/whatsapp-connection.ts';
import type {
    ConnectionUpdate,
    SocketUser,
    WhatsappSocket,
} from '../src/whatsapp-connection.ts';

// Harapan dari domains/12-whatsapp-service/spec.md §4.10, D-741, D-743: satu
// program banyak sesi (main dan branch:<id>), satu socket per sesi, generation
// per sesi. Koneksi nyata dari whatsapp-connection.ts dengan socket palsu: tidak
// ada Baileys sungguhan dan tidak ada jaringan.
const storageRoot = fileURLToPath(new URL('../storage', import.meta.url));
const fixedNow = new Date('2026-11-13T01:02:03.456Z');
const stamp = '2026-11-13T01-02-03-456Z';
const phone = '6281234567890';
const jid = `${phone}:12@s.whatsapp.net`;
const accountName = 'Klinik Cabang Tiga';
const loggedOut = 401;
const timedOut = 408;

type FakeSocket = WhatsappSocket & {
    emit: (update: ConnectionUpdate) => void;
    sent: { jid: string; text: string }[];
    ended: boolean;
    logoutCalls: number;
    user: SocketUser | undefined;
};

function createFakeSocket(): FakeSocket {
    let listener: (update: ConnectionUpdate) => void = () => undefined;
    const socket: FakeSocket = {
        sent: [],
        ended: false,
        logoutCalls: 0,
        user: undefined,
        getUser: () => socket.user,
        emit: (update) => {
            listener(update);
        },
        onConnectionUpdate: (next) => {
            listener = next;
        },
        sendText: (to, text) => {
            socket.sent.push({ jid: to, text });

            return Promise.resolve();
        },
        logout: () => {
            socket.logoutCalls += 1;

            return Promise.resolve();
        },
        end: () => {
            socket.ended = true;

            return Promise.resolve();
        },
    };

    return socket;
}

type Harness = {
    root: string;
    registry: SessionRegistry;
    /** Socket per nama folder sesi (= kunci), urut dibuka. */
    sockets: Map<string, FakeSocket[]>;
    scheduled: { folder: string; run: () => void; delayMs: number }[];
    logs: Record<string, unknown>[];
    socketsOf: (key: string) => FakeSocket[];
    lastSocket: (key: string) => FakeSocket;
};

function createRoot(t: TestContext): string {
    mkdirSync(storageRoot, { recursive: true });
    const root = mkdtempSync(join(storageRoot, 'test-'));

    t.after(() => {
        chmodSync(root, 0o700);
        rmSync(root, { recursive: true, force: true });
    });

    return root;
}

function settle(): Promise<void> {
    return new Promise((resolve) => {
        setImmediate(resolve);
    });
}

async function startRegistry(
    t: TestContext,
    prepare: (root: string) => void = () => undefined,
): Promise<Harness> {
    const root = createRoot(t);
    prepare(root);
    const sockets = new Map<string, FakeSocket[]>();
    const scheduled: Harness['scheduled'] = [];
    const logs: Record<string, unknown>[] = [];
    const registry = createSessionRegistry({
        rootDir: root,
        log: (level, event, fields) => {
            logs.push({ level, event, ...fields });
        },
        startConnection: ({ authDir, log }) => {
            const folder = basename(authDir);

            return startWhatsappConnection({
                authDir,
                log,
                now: () => fixedNow,
                schedule: (run, delayMs) => {
                    scheduled.push({ folder, run, delayMs });
                },
                openSocket: () => {
                    const socket = createFakeSocket();
                    sockets.set(folder, [
                        ...(sockets.get(folder) ?? []),
                        socket,
                    ]);

                    return Promise.resolve(socket);
                },
            });
        },
    });

    t.after(async () => {
        await registry.stop();
    });

    const started = await registry.start();

    assert.deepEqual(started, { ok: true });
    await settle();

    const socketsOf = (key: string): FakeSocket[] => sockets.get(key) ?? [];

    return {
        root,
        registry,
        sockets,
        scheduled,
        logs,
        socketsOf,
        lastSocket: (key) => {
            const socket = socketsOf(key).at(-1);
            assert.ok(socket, `socket ${key} belum dibuka`);

            return socket;
        },
    };
}

function storedBranches(...keys: string[]): (root: string) => void {
    return (root) => {
        for (const key of keys) {
            mkdirSync(join(root, key), { mode: 0o700 });
            writeFileSync(join(root, key, 'creds.json'), `{"kunci":"${key}"}`);
        }
    };
}

function open(h: Harness, key: string, user?: SocketUser): void {
    const socket = h.lastSocket(key);
    socket.user = user;
    socket.emit({ connection: 'open' });
}

function mode(path: string): number {
    return statSync(path).mode & 0o777;
}

void describe('D-743, Contoh C: WhatsApp memutus tautan nomor cabang 3', () => {
    void test('cabang 3 meminta QR baru; nomor utama dan cabang 5 tetap tersambung dan mengirim', async (t) => {
        const h = await startRegistry(
            t,
            storedBranches('branch:3', 'branch:5'),
        );

        for (const key of ['main', 'branch:3', 'branch:5']) {
            open(h, key);
        }

        h.lastSocket('branch:3').emit({
            connection: 'close',
            lastDisconnect: { error: { output: { statusCode: loggedOut } } },
        });
        await settle();

        assert.equal(h.registry.get('branch:3')?.getState(), 'needs_pairing');
        assert.equal(h.socketsOf('branch:3').length, 2);
        assert.equal(
            existsSync(
                join(h.root, `branch:3-logged-out-${stamp}`, 'creds.json'),
            ),
            true,
            'sesi cabang 3 diarsip di folder yang sama',
        );
        assert.equal(h.registry.get('main')?.getState(), 'connected');
        assert.equal(h.registry.get('branch:5')?.getState(), 'connected');

        await h.registry.get('main')?.sendText(phone, 'kode');
        await h.registry.get('branch:5')?.sendText(phone, 'pemberitahuan');

        assert.equal(h.lastSocket('main').sent.length, 1);
        assert.equal(h.lastSocket('branch:5').sent.length, 1);
        assert.equal(h.socketsOf('main').length, 1);
        assert.equal(h.socketsOf('branch:5').length, 1);
    });

    void test('generation per sesi: reset cabang 3 tidak membatalkan reconnect nomor utama yang terjadwal', async (t) => {
        const h = await startRegistry(t, storedBranches('branch:3'));
        open(h, 'main');
        open(h, 'branch:3');
        h.lastSocket('main').emit({
            connection: 'close',
            lastDisconnect: { error: { output: { statusCode: timedOut } } },
        });

        assert.deepEqual(
            h.scheduled.map((item) => item.folder),
            ['main'],
        );

        await h.registry.reset('branch:3');
        await settle();
        h.scheduled[0]?.run();
        await settle();

        assert.equal(
            h.socketsOf('main').length,
            2,
            'timer nomor utama tetap berlaku',
        );
        assert.equal(h.socketsOf('branch:3').length, 2);

        // Event socket lama cabang 3 tidak memengaruhi sesi mana pun.
        h.socketsOf('branch:3')[0]?.emit({ connection: 'open' });

        assert.equal(h.registry.get('branch:3')?.getState(), 'needs_pairing');
    });
});

void describe('domains/12-whatsapp-service/spec.md §4.10: sesi tersimpan dibuka saat mulai', () => {
    void test('main selalu dibuka, ditambah tiap folder cabang tersimpan (juga yang kosong); arsip dan nama asing tidak', async (t) => {
        const h = await startRegistry(t, (root) => {
            storedBranches('branch:3')(root);
            mkdirSync(join(root, 'branch:5'));
            mkdirSync(join(root, `branch:3-logged-out-${stamp}`));
            mkdirSync(join(root, 'lain'));
        });

        assert.deepEqual([...h.sockets.keys()].sort(), [
            'branch:3',
            'branch:5',
            'main',
        ]);
        assert.notEqual(
            h.registry.get('branch:3'),
            null,
            'langsung ada setelah start',
        );
        assert.notEqual(
            h.registry.get('branch:5'),
            null,
            'folder kosong tetap sesi',
        );
        assert.equal(h.registry.get('branch:9'), null);
        assert.equal(h.registry.get('lain'), null);
        assert.equal(h.registry.get('../main'), null);
        assert.equal(mode(join(h.root, 'main')), 0o700);
    });

    void test('tanpa folder apa pun: hanya main dibuat dan dibuka', async (t) => {
        const h = await startRegistry(t);

        assert.deepEqual([...h.sockets.keys()], ['main']);
        assert.deepEqual(readdirSync(h.root), ['main']);
    });
});

void describe('D-743: reset membuat sesi cabang baru', () => {
    void test('reset kunci cabang yang belum ada: folder 700 dibuat, satu socket dibuka, muncul di daftar', async (t) => {
        const h = await startRegistry(t);

        const result = await h.registry.reset('branch:7');
        await settle();

        assert.deepEqual(result, { ok: true, deviceUnlinked: false });
        assert.equal(mode(join(h.root, 'branch:7')), 0o700);
        assert.equal(h.socketsOf('branch:7').length, 1);
        assert.deepEqual(
            h.registry.list().map((item) => item.key),
            ['main', 'branch:7'],
        );
    });

    void test('dua reset bersamaan untuk cabang baru: satu socket, hasil sama', async (t) => {
        const h = await startRegistry(t);

        const [one, two] = await Promise.all([
            h.registry.reset('branch:8'),
            h.registry.reset('branch:8'),
        ]);
        await settle();

        assert.deepEqual(one, { ok: true, deviceUnlinked: false });
        assert.deepEqual(two, one);
        assert.equal(h.socketsOf('branch:8').length, 1);
    });

    void test('reset sesi yang ada memakai reset pairing; kunci tidak sah ditolak tanpa menyentuh disk', async (t) => {
        const h = await startRegistry(t);
        open(h, 'main');

        assert.deepEqual(await h.registry.reset('main'), {
            ok: true,
            deviceUnlinked: true,
        });
        assert.equal(h.socketsOf('main')[0]?.logoutCalls, 1);

        for (const key of ['branch:0', '../main', 'branch:1/../x', '']) {
            assert.deepEqual(
                await h.registry.reset(key),
                { ok: false, notFound: true },
                key,
            );
        }

        assert.deepEqual(readdirSync(h.root).sort(), [
            'main',
            `main-logged-out-${stamp}`,
        ]);
    });
});

void describe('D-743: hapus sesi', () => {
    void test('hapus cabang: logout, folder sesi dihapus, keluar dari daftar', async (t) => {
        const h = await startRegistry(t, storedBranches('branch:3'));
        open(h, 'branch:3');

        const result = await h.registry.remove('branch:3');
        await settle();

        assert.deepEqual(result, { ok: true, deviceUnlinked: true });
        assert.equal(h.socketsOf('branch:3')[0]?.logoutCalls, 1);
        assert.equal(existsSync(join(h.root, 'branch:3')), false);
        assert.equal(h.registry.get('branch:3'), null);
        assert.deepEqual(
            h.registry.list().map((item) => item.key),
            ['main'],
        );
        assert.equal(h.socketsOf('branch:3').length, 1, 'tidak dibuka lagi');
    });

    void test('hapus nomor utama: objek koneksi tetap sama dan langsung menyiapkan QR baru', async (t) => {
        const h = await startRegistry(t);
        const before = h.registry.get('main');
        open(h, 'main');

        const result = await h.registry.remove('main');
        await settle();

        assert.deepEqual(result, { ok: true, deviceUnlinked: true });
        assert.equal(h.registry.get('main'), before);
        assert.equal(before?.getState(), 'needs_pairing');
        assert.equal(h.socketsOf('main').length, 2);
        assert.deepEqual(readdirSync(join(h.root, 'main')), []);
    });

    void test('kunci tidak dikenal atau tidak sah: hasil tidak ditemukan', async (t) => {
        const h = await startRegistry(t);

        for (const key of ['branch:9', '../main', 'MAIN']) {
            assert.deepEqual(
                await h.registry.remove(key),
                { ok: false, notFound: true },
                key,
            );
        }
    });

    void test('folder sesi gagal dihapus: sesi tetap terdaftar, hasil gagal', async (t) => {
        const h = await startRegistry(t, storedBranches('branch:3'));
        open(h, 'branch:3');
        chmodSync(h.root, 0o500);

        let result;

        try {
            result = await h.registry.remove('branch:3');
        } finally {
            chmodSync(h.root, 0o700);
        }

        assert.deepEqual(result, { ok: false });
        assert.notEqual(h.registry.get('branch:3'), null);
        assert.deepEqual(
            h.registry.list().map((item) => item.key),
            ['main', 'branch:3'],
        );
    });
});

void describe('D-196: berhenti', () => {
    void test('stop menutup semua socket tanpa logout', async (t) => {
        const h = await startRegistry(t, storedBranches('branch:3'));
        open(h, 'main');
        open(h, 'branch:3');

        await h.registry.stop();

        for (const key of ['main', 'branch:3']) {
            assert.equal(h.lastSocket(key).ended, true, key);
            assert.equal(h.lastSocket(key).logoutCalls, 0, key);
        }
    });
});

void describe('domains/12-whatsapp-service/backend.md §1: daftar sesi', () => {
    void test('main lebih dulu, lalu cabang urut angka; status, akun, dan waktu tersambung terakhir', async (t) => {
        const h = await startRegistry(
            t,
            storedBranches(
                'branch:10',
                'branch:2',
                'branch:12345678901234567890',
            ),
        );
        open(h, 'branch:2', { id: jid, notify: accountName });

        assert.deepEqual(h.registry.list(), [
            {
                key: 'main',
                state: 'disconnected',
                account: null,
                lastConnectedAt: null,
            },
            {
                key: 'branch:2',
                state: 'connected',
                account: { phone, name: accountName },
                lastConnectedAt: fixedNow,
            },
            {
                key: 'branch:10',
                state: 'disconnected',
                account: null,
                lastConnectedAt: null,
            },
            {
                key: 'branch:12345678901234567890',
                state: 'disconnected',
                account: null,
                lastConnectedAt: null,
            },
        ]);
    });
});

void describe('04-security-privacy.md §Privasi (WhatsApp): log per sesi', () => {
    void test('log koneksi memuat field session = kunci, tanpa nomor, JID, atau nama akun', async (t) => {
        const h = await startRegistry(t, storedBranches('branch:3'));
        open(h, 'main');
        open(h, 'branch:3', { id: jid, notify: accountName });
        h.lastSocket('branch:3').emit({
            connection: 'close',
            lastDisconnect: { error: { output: { statusCode: loggedOut } } },
        });
        await settle();
        await h.registry.remove('branch:3');

        const states = h.logs.filter(
            (line) => line.event === 'connection_state',
        );

        assert.ok(states.some((line) => line.session === 'branch:3'));
        assert.ok(states.some((line) => line.session === 'main'));
        assert.ok(
            h.logs.every((line) => typeof line.session === 'string'),
            'setiap log koneksi menyebut sesinya',
        );

        const text = JSON.stringify(h.logs);

        assert.equal(text.includes(phone), false, 'nomor');
        assert.equal(text.includes('s.whatsapp.net'), false, 'JID');
        assert.equal(text.includes(accountName), false, 'nama akun');
    });
});
