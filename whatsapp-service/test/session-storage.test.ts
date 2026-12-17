import assert from 'node:assert/strict';
import {
    chmodSync,
    existsSync,
    mkdirSync,
    mkdtempSync,
    readdirSync,
    readFileSync,
    rmSync,
    statSync,
    writeFileSync,
} from 'node:fs';
import { join } from 'node:path';
import { describe, test } from 'node:test';
import type { TestContext } from 'node:test';
import { fileURLToPath } from 'node:url';

import { createSessionRegistry } from '../src/session-registry.ts';
import {
    listStoredSessions,
    migrateLegacySession,
    planLegacyMove,
} from '../src/session-storage.ts';
import type { StartedConnection } from '../src/whatsapp-connection.ts';

// Harapan dari domains/12-whatsapp-service/spec.md §4.10 dan D-742: sesi lama di
// akar storage/auth/ dipindah ke storage/auth/main/ saat mulai, creds.json paling
// akhir, tanpa menimpa atau menghapus apa pun. Folder test di storage/test-<acak>;
// storage/auth sungguhan tidak disentuh.
const storageRoot = fileURLToPath(new URL('../storage', import.meta.url));
const phone = '6281234567890';

// Isi tetap; nama berkas kunci Baileys (`<kategori>-<id>.json`) bisa memuat nomor.
const legacyFiles: Record<string, string> = {
    'creds.json': '{"noiseKey":"kredensial-utama"}',
    'pre-key-1.json': '{"private":"kunci-satu"}',
    [`session-${phone}.0.json`]: '{"session":"isi-sesi"}',
    'app-state-sync-key-AAAAAAAA.json': '{"keyData":"kunci-app"}',
};

type LogLine = { level: string; event: string } & Record<string, unknown>;

function createRoot(t: TestContext): string {
    mkdirSync(storageRoot, { recursive: true });
    const root = mkdtempSync(join(storageRoot, 'test-'));

    t.after(() => {
        // Izin dikembalikan dulu, juga bila test gagal di tengah.
        chmodSync(root, 0o700);
        rmSync(root, { recursive: true, force: true });
    });

    return root;
}

function writeFiles(dir: string, files: Record<string, string>): void {
    mkdirSync(dir, { recursive: true });

    for (const [name, content] of Object.entries(files)) {
        writeFileSync(join(dir, name), content);
    }
}

/** Nama → isi untuk berkas biasa di satu folder (tanpa subfolder). */
function filesIn(dir: string): Record<string, string> {
    if (!existsSync(dir)) {
        return {};
    }

    return Object.fromEntries(
        readdirSync(dir, { withFileTypes: true })
            .filter((entry) => entry.isFile())
            .map((entry) => [
                entry.name,
                readFileSync(join(dir, entry.name), 'utf8'),
            ])
            .sort(([a], [b]) => String(a).localeCompare(String(b))),
    );
}

function sorted(files: Record<string, string>): Record<string, string> {
    return Object.fromEntries(
        Object.entries(files).sort(([a], [b]) => a.localeCompare(b)),
    );
}

function capture(): {
    lines: LogLine[];
    log: Parameters<typeof migrateLegacySession>[1];
} {
    const lines: LogLine[] = [];

    return {
        lines,
        log: (level, event, fields) => {
            lines.push({ level, event, ...fields });
        },
    };
}

function mode(path: string): number {
    return statSync(path).mode & 0o777;
}

function assertNoSensitiveLog(lines: LogLine[]): void {
    const text = JSON.stringify(lines);

    assert.equal(text.includes(phone), false, 'nomor dari nama berkas');
    assert.equal(text.includes('kredensial-utama'), false, 'isi kredensial');
    assert.equal(text.includes('session-'), false, 'nama berkas sesi');
}

/** Registry dengan pembuka koneksi palsu yang mencatat setiap pemanggilan. */
function registryProbe(root: string): {
    opened: string[];
    start: () => Promise<{ ok: boolean }>;
} {
    const opened: string[] = [];
    const registry = createSessionRegistry({
        rootDir: root,
        log: () => undefined,
        startConnection: ({ authDir }) => {
            opened.push(authDir);

            return fakeConnection();
        },
    });

    return { opened, start: () => registry.start() };
}

function fakeConnection(): StartedConnection {
    return {
        getState: () => 'disconnected',
        getQr: () => null,
        getAccount: () => null,
        getLastConnectedAt: () => null,
        sendText: () => Promise.reject(new Error('palsu')),
        resetPairing: () =>
            Promise.resolve({ ok: true, deviceUnlinked: false }),
        discardSession: () =>
            Promise.resolve({ ok: true, deviceUnlinked: false }),
        stop: () => Promise.resolve(),
    };
}

void describe('D-742, Contoh A: sesi lama dipindah ke storage/auth/main/', () => {
    void test('semua berkas .json pindah dengan isi sama persis, main/ izin 700, satu log session_migrated', (t) => {
        const root = createRoot(t);
        writeFiles(root, legacyFiles);
        const { lines, log } = capture();

        const result = migrateLegacySession(root, log);

        assert.deepEqual(result, { ok: true });
        assert.deepEqual(filesIn(join(root, 'main')), sorted(legacyFiles));
        assert.deepEqual(
            filesIn(root),
            {},
            'akar tidak lagi memuat berkas sesi',
        );
        assert.equal(mode(join(root, 'main')), 0o700);
        assert.deepEqual(lines, [
            { level: 'info', event: 'session_migrated', files: 4 },
        ]);
        assertNoSensitiveLog(lines);
    });

    void test('D-742: creds.json selalu dipindah paling akhir', () => {
        assert.deepEqual(
            planLegacyMove([
                'creds.json',
                'pre-key-1.json',
                'app-state-sync-key-AAAAAAAA.json',
            ]),
            [
                'pre-key-1.json',
                'app-state-sync-key-AAAAAAAA.json',
                'creds.json',
            ],
        );
        assert.deepEqual(planLegacyMove(['pre-key-1.json', 'creds.json']), [
            'pre-key-1.json',
            'creds.json',
        ]);
        assert.deepEqual(planLegacyMove(['creds.json']), ['creds.json']);
    });
});

void describe('D-742, Contoh B: pemindahan yang terhenti dilanjutkan', () => {
    void test('terhenti setelah 0, 1, 2, atau 3 berkas: dijalankan lagi, semua berkas utuh di main/', (t) => {
        const others = Object.keys(legacyFiles).filter(
            (name) => name !== 'creds.json',
        );

        for (
            let movedBefore = 0;
            movedBefore <= others.length;
            movedBefore += 1
        ) {
            const root = createRoot(t);
            writeFiles(root, legacyFiles);
            mkdirSync(join(root, 'main'), { mode: 0o700 });

            // Keadaan setelah terhenti: sebagian berkas sudah di main/, creds.json masih di akar.
            for (const name of others.slice(0, movedBefore)) {
                writeFileSync(
                    join(root, 'main', name),
                    legacyFiles[name] ?? '',
                );
                rmSync(join(root, name));
            }

            const { lines, log } = capture();
            const result = migrateLegacySession(root, log);
            const label = `terhenti setelah ${movedBefore} berkas`;

            assert.deepEqual(result, { ok: true }, label);
            assert.deepEqual(
                filesIn(join(root, 'main')),
                sorted(legacyFiles),
                label,
            );
            assert.deepEqual(filesIn(root), {}, label);
            assert.deepEqual(
                lines,
                [
                    {
                        level: 'info',
                        event: 'session_migrated',
                        files: Object.keys(legacyFiles).length - movedBefore,
                    },
                ],
                label,
            );
        }
    });

    void test('nama berkas yang sama sudah ada di main/ dan di akar: tidak ada yang diubah, log error, tidak ada koneksi dibuka', async (t) => {
        const root = createRoot(t);
        writeFiles(root, legacyFiles);
        writeFiles(join(root, 'main'), { 'pre-key-1.json': '{"lain":true}' });
        const rootBefore = filesIn(root);
        const mainBefore = filesIn(join(root, 'main'));
        const { lines, log } = capture();

        const result = migrateLegacySession(root, log);

        assert.deepEqual(result, { ok: false });
        assert.deepEqual(filesIn(root), rootBefore);
        assert.deepEqual(filesIn(join(root, 'main')), mainBefore);
        assert.equal(lines.length, 1);
        assert.equal(lines[0]?.level, 'error');
        assert.equal(lines[0]?.event, 'session_migration_failed');
        assertNoSensitiveLog(lines);

        const probe = registryProbe(root);

        assert.deepEqual(await probe.start(), { ok: false });
        assert.deepEqual(probe.opened, [], 'tidak ada koneksi dibuka');
        assert.deepEqual(filesIn(root), rootBefore);
    });
});

void describe('D-742: keadaan lain saat mulai', () => {
    void test('creds.json ada di akar dan di main/: main/ dipakai, akar dibiarkan, log warn legacy_session_ignored', (t) => {
        const root = createRoot(t);
        writeFiles(root, legacyFiles);
        writeFiles(join(root, 'main'), {
            'creds.json': '{"noiseKey":"kredensial-baru"}',
        });
        const { lines, log } = capture();

        const result = migrateLegacySession(root, log);

        assert.deepEqual(result, { ok: true });
        assert.deepEqual(filesIn(root), sorted(legacyFiles));
        assert.deepEqual(filesIn(join(root, 'main')), {
            'creds.json': '{"noiseKey":"kredensial-baru"}',
        });
        assert.deepEqual(lines, [
            { level: 'warn', event: 'legacy_session_ignored' },
        ]);
    });

    void test('tanpa creds.json di akar: tidak ada yang dilakukan dan tidak ada log', (t) => {
        const root = createRoot(t);
        writeFiles(root, { 'pre-key-1.json': '{"sisa":true}' });
        const { lines, log } = capture();

        assert.deepEqual(migrateLegacySession(root, log), { ok: true });
        assert.deepEqual(filesIn(root), { 'pre-key-1.json': '{"sisa":true}' });
        assert.equal(existsSync(join(root, 'main')), false);
        assert.deepEqual(lines, []);

        const missing = join(root, 'belum-ada');

        assert.deepEqual(migrateLegacySession(missing, log), { ok: true });
        assert.equal(existsSync(missing), false);
    });

    void test('folder dan berkas bukan .json di akar tidak disentuh', (t) => {
        const root = createRoot(t);
        writeFiles(root, legacyFiles);
        writeFiles(root, { 'catatan.txt': 'catatan operator' });
        writeFiles(join(root, 'folder.json'), { 'isi.json': '{"a":1}' });
        writeFiles(join(root, 'auth-logged-out-2026-11-13T01-02-03-456Z'), {
            'creds.json': '{"lama":true}',
        });
        writeFiles(join(root, 'branch:3'), { 'creds.json': '{"cabang":3}' });
        const { log } = capture();

        assert.deepEqual(migrateLegacySession(root, log), { ok: true });
        assert.deepEqual(filesIn(root), { 'catatan.txt': 'catatan operator' });
        assert.deepEqual(filesIn(join(root, 'folder.json')), {
            'isi.json': '{"a":1}',
        });
        assert.deepEqual(
            filesIn(join(root, 'auth-logged-out-2026-11-13T01-02-03-456Z')),
            { 'creds.json': '{"lama":true}' },
        );
        assert.deepEqual(filesIn(join(root, 'branch:3')), {
            'creds.json': '{"cabang":3}',
        });
        assert.deepEqual(filesIn(join(root, 'main')), sorted(legacyFiles));
    });

    void test('gagal memindah: log error dengan nama kelas galat, berkas tetap di akar, tidak ada koneksi dibuka', async (t) => {
        const root = createRoot(t);
        writeFiles(root, legacyFiles);
        mkdirSync(join(root, 'main'), { mode: 0o700 });
        // Akar tidak bisa ditulis: rename keluar dari akar ditolak sistem berkas.
        chmodSync(root, 0o500);
        const { lines, log } = capture();

        const result = migrateLegacySession(root, log);

        chmodSync(root, 0o700);
        assert.deepEqual(result, { ok: false });
        assert.deepEqual(filesIn(root), sorted(legacyFiles));
        assert.deepEqual(filesIn(join(root, 'main')), {});
        assert.deepEqual(lines, [
            {
                level: 'error',
                event: 'session_migration_failed',
                reason: 'move_failed',
                error_class: 'Error',
            },
        ]);

        chmodSync(root, 0o500);
        const probe = registryProbe(root);
        const started = await probe.start();
        chmodSync(root, 0o700);

        assert.deepEqual(started, { ok: false });
        assert.deepEqual(probe.opened, [], 'tidak ada koneksi dibuka');
    });

    void test('dijalankan dua kali: kali kedua tidak melakukan apa pun', (t) => {
        const root = createRoot(t);
        writeFiles(root, legacyFiles);
        const first = capture();
        const second = capture();

        migrateLegacySession(root, first.log);
        const result = migrateLegacySession(root, second.log);

        assert.deepEqual(result, { ok: true });
        assert.deepEqual(filesIn(join(root, 'main')), sorted(legacyFiles));
        assert.deepEqual(second.lines, []);
    });
});

void describe('domains/12-whatsapp-service/spec.md §4.10: daftar sesi tersimpan', () => {
    void test('hanya folder yang namanya kunci sah; arsip logged-out, nama asing, dan berkas diabaikan', (t) => {
        const root = createRoot(t);

        for (const dir of [
            'main',
            'branch:3',
            'branch:12',
            'branch:3-logged-out-2026-11-13T01-02-03-456Z',
            'main-logged-out-2026-11-13T01-02-03-456Z',
            'auth-logged-out-2026-11-13T01-02-03-456Z',
            'branch:01',
            'lain',
        ]) {
            mkdirSync(join(root, dir));
        }

        writeFiles(root, { 'branch:4': 'bukan folder', 'creds.json': '{}' });

        assert.deepEqual(listStoredSessions(root).sort(), [
            'branch:12',
            'branch:3',
            'main',
        ]);
        assert.deepEqual(listStoredSessions(join(root, 'belum-ada')), []);
    });
});
