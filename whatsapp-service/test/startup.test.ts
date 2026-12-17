import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { describe, test } from 'node:test';
import { fileURLToPath } from 'node:url';

// Harapan dari domains/12-whatsapp-service/spec.md §4.13 dan §8 (D-740): tanpa
// konfigurasi yang sah service menolak menyala dengan satu baris log
// config_invalid dan kode keluar 1, sebelum Baileys dimuat. Hanya konfigurasi
// TIDAK sah yang dijalankan di sini: konfigurasi sah akan menyambung ke
// WhatsApp sungguhan. Lingkungan proses anak disusun dari nol agar nilai di
// .env pengembang tidak ikut terbawa.
const serverPath = fileURLToPath(new URL('../src/server.ts', import.meta.url));
const startupTimeoutMs = 20_000;
const secret = 'rahasia-uji-startup';
const password = 'sandi-uji-startup-bukan-rahasia';

const validDatabase: Record<string, string> = {
    WHATSAPP_DB_HOST: '127.0.0.1',
    WHATSAPP_DB_PORT: '3306',
    WHATSAPP_DB_DATABASE: 'toothfairy_whatsapp_uji',
    WHATSAPP_DB_USERNAME: 'pengguna_uji',
    WHATSAPP_DB_PASSWORD: password,
};

type Outcome = { status: number | null; lines: string[]; output: string };

function startWith(env: Record<string, string>): Outcome {
    const result = spawnSync(process.execPath, [serverPath], {
        env,
        encoding: 'utf8',
        timeout: startupTimeoutMs,
        killSignal: 'SIGKILL',
    });
    const output = `${result.stdout}${result.stderr}`;

    return {
        status: result.status,
        lines: output.split('\n').filter((line) => line.trim() !== ''),
        output,
    };
}

function assertRejected(outcome: Outcome, errorCode: string, label: string) {
    assert.equal(outcome.status, 1, `${label}: kode keluar`);
    assert.equal(outcome.lines.length, 1, `${label}: tepat satu baris log`);

    const entry = JSON.parse(outcome.lines[0] ?? '') as Record<string, unknown>;

    assert.equal(entry.level, 'error', label);
    assert.equal(entry.event, 'config_invalid', label);
    assert.equal(entry.error_code, errorCode, label);
    assert.equal(outcome.output.includes(secret), false, `${label}: kunci`);
    assert.equal(outcome.output.includes(password), false, `${label}: sandi`);
}

void describe('D-740: service menolak menyala tanpa konfigurasi yang sah', () => {
    void test('tanpa kunci bersama: secret_missing, juga bila database salah', () => {
        assertRejected(startWith({}), 'secret_missing', 'tanpa apa pun');
        assertRejected(
            startWith({ WHATSAPP_SERVICE_SECRET: '   ', ...validDatabase }),
            'secret_missing',
            'kunci hanya spasi',
        );
        assertRejected(
            startWith({ WHATSAPP_DB_HOST: 'a b' }),
            'secret_missing',
            'kunci kosong menang atas database salah',
        );
    });

    void test('kunci ada, tiap variabel database yang salah atau kosong ditolak dengan kodenya', () => {
        const cases: [string, string, string][] = [
            ['WHATSAPP_DB_HOST', 'a b', 'db_host_invalid'],
            ['WHATSAPP_DB_HOST', 'mysql:3306', 'db_host_invalid'],
            ['WHATSAPP_DB_PORT', '0', 'db_port_invalid'],
            ['WHATSAPP_DB_PORT', '65536', 'db_port_invalid'],
            ['WHATSAPP_DB_PORT', 'abc', 'db_port_invalid'],
            ['WHATSAPP_DB_DATABASE', '', 'db_name_invalid'],
            ['WHATSAPP_DB_DATABASE', 'nama-salah!', 'db_name_invalid'],
            ['WHATSAPP_DB_USERNAME', '', 'db_username_missing'],
            ['WHATSAPP_DB_PASSWORD', '', 'db_password_missing'],
        ];

        for (const [name, value, errorCode] of cases) {
            assertRejected(
                startWith({
                    WHATSAPP_SERVICE_SECRET: secret,
                    ...validDatabase,
                    [name]: value,
                }),
                errorCode,
                `${name}=${value}`,
            );
        }
    });

    void test('kunci ada tetapi semua variabel database tidak diisi: db_name_invalid, bukan menyala', () => {
        assertRejected(
            startWith({ WHATSAPP_SERVICE_SECRET: secret }),
            'db_name_invalid',
            'tanpa variabel database',
        );
    });

    void test('D-747: database sah tetapi WHATSAPP_CALLBACK_URL kosong atau salah: callback_url_invalid tanpa menampilkan nilainya', () => {
        const base = { WHATSAPP_SERVICE_SECRET: secret, ...validDatabase };

        assertRejected(startWith(base), 'callback_url_invalid', 'tanpa alamat');

        for (const url of [
            'ftp://web/internal',
            `http://akun:${password}@web/internal`,
        ]) {
            assertRejected(
                startWith({ ...base, WHATSAPP_CALLBACK_URL: url }),
                'callback_url_invalid',
                url.slice(0, 11),
            );
        }
    });

    void test('PORT atau HOST service yang salah tetap ditolak lebih dulu dengan kodenya sendiri', () => {
        assertRejected(
            startWith({
                WHATSAPP_SERVICE_SECRET: secret,
                PORT: 'abc',
                ...validDatabase,
            }),
            'port_invalid',
            'PORT salah',
        );
        assertRejected(
            startWith({
                WHATSAPP_SERVICE_SECRET: secret,
                HOST: 'a b',
                ...validDatabase,
            }),
            'host_invalid',
            'HOST salah',
        );
    });

    void test('memuat server.ts tidak memuat Baileys: pustaka itu baru dimuat setelah konfigurasi lolos', () => {
        const script = `
            import { registerHooks } from 'node:module';
            registerHooks({
                resolve(specifier, context, nextResolve) {
                    if (specifier === '@whiskeysockets/baileys') {
                        throw new Error('Baileys dimuat');
                    }

                    return nextResolve(specifier, context);
                },
            });
            await import(${JSON.stringify(serverPath)});
        `;
        const result = spawnSync(
            process.execPath,
            ['--input-type=module', '--eval', script],
            { env: {}, encoding: 'utf8', timeout: startupTimeoutMs },
        );

        assert.equal(result.stderr.includes('Baileys dimuat'), false);
        assert.equal(result.status, 0, result.stderr);
    });
});
