import assert from 'node:assert/strict';
import { createServer } from 'node:net';
import type { AddressInfo, Socket } from 'node:net';
import { describe, test } from 'node:test';

import { createConnection } from 'mysql2/promise';

import { createDatabasePool } from '../src/database.ts';
import { testDatabaseConfig } from './support/test-database.ts';

// Harapan dari domains/12-whatsapp-service/spec.md §4.13 dan D-752: sambungan
// service ke MySQL selalu TLS (sertifikat bawaan MySQL, tanpa verifikasi, minimal
// TLS 1.2) dan tidak pernah turun ke sambungan tanpa TLS.
const MIN_TLS_VERSIONS = ['TLSv1.2', 'TLSv1.3'];
const CLIENT_PROTOCOL_41 = 0x0200;
const CLIENT_SECURE_CONNECTION = 0x8000;
const CLIENT_PLUGIN_AUTH_UPPER = 0x0008;
const SCRAMBLE_PART_ONE = Buffer.from('abcdefgh');
const SCRAMBLE_PART_TWO = Buffer.from('ijklmnopqrst\0');
const FAKE_PASSWORD = 'sandi-uji-bukan-rahasia';

type StatusRow = { Variable_name: string; Value: string };

/** Paket sambutan MySQL (protokol 10) yang TIDAK menawarkan CLIENT_SSL. */
function handshakeWithoutTls(): Buffer {
    const uint16 = (value: number): Buffer => {
        const buffer = Buffer.alloc(2);
        buffer.writeUInt16LE(value);

        return buffer;
    };
    const payload = Buffer.concat([
        Buffer.from([0x0a]),
        Buffer.from('8.4.0-tanpa-tls\0'),
        Buffer.from([1, 0, 0, 0]),
        SCRAMBLE_PART_ONE,
        Buffer.from([0]),
        uint16(CLIENT_PROTOCOL_41 | CLIENT_SECURE_CONNECTION),
        Buffer.from([45]),
        uint16(2),
        uint16(CLIENT_PLUGIN_AUTH_UPPER),
        Buffer.from([21]),
        Buffer.alloc(10),
        SCRAMBLE_PART_TWO,
        Buffer.from('caching_sha2_password\0'),
    ]);
    const header = Buffer.alloc(4);
    header.writeUIntLE(payload.length, 0, 3);

    return Buffer.concat([header, payload]);
}

type FakeServer = {
    port: number;
    receivedBytes: () => number;
    connectionClosed: () => Promise<void>;
    close: () => Promise<void>;
};

/** Server TCP lokal yang berpura-pura MySQL tanpa TLS dan mencatat byte masuk. */
async function startFakeServerWithoutTls(): Promise<FakeServer> {
    let received = 0;
    let markClosed: () => void = () => undefined;
    const closed = new Promise<void>((resolve) => {
        markClosed = resolve;
    });
    const sockets = new Set<Socket>();
    const server = createServer((socket) => {
        sockets.add(socket);
        socket.on('error', () => undefined);
        socket.on('data', (chunk) => {
            received += chunk.length;
            socket.destroy();
        });
        socket.on('close', markClosed);
        socket.write(handshakeWithoutTls());
    });

    await new Promise<void>((resolve) => {
        server.listen(0, '127.0.0.1', resolve);
    });

    return {
        port: (server.address() as AddressInfo).port,
        receivedBytes: () => received,
        connectionClosed: () => closed,
        close: () =>
            new Promise<void>((resolve) => {
                for (const socket of sockets) {
                    socket.destroy();
                }

                server.close(() => {
                    resolve();
                });
            }),
    };
}

/**
 * Keadaan "akun belum pernah login sejak MySQL menyala": ALTER USER dengan sandi
 * yang sama mengosongkan ingatan MySQL tentang akun itu, sehingga login berikutnya
 * wajib TLS atau kunci RSA. Dijalankan lewat sambungan TLS tersendiri agar tidak
 * bergantung pada kode yang diuji.
 */
async function forgetAccountAuthentication(): Promise<void> {
    const config = testDatabaseConfig();
    const connection = await createConnection({
        ...config,
        ssl: { rejectUnauthorized: false },
    });

    try {
        await connection.query('ALTER USER CURRENT_USER() IDENTIFIED BY ?', [
            config.password,
        ]);
    } finally {
        await connection.end();
    }
}

void describe('D-752, domains/12-whatsapp-service/spec.md §4.13: sambungan database selalu TLS', () => {
    void test('akun belum pernah login sejak MySQL menyala: pool tetap tersambung', async () => {
        await forgetAccountAuthentication();

        const pool = createDatabasePool(testDatabaseConfig());

        try {
            const [rows] = await pool.query('SELECT 1 AS tersambung');

            assert.deepEqual(rows, [{ tersambung: 1 }]);
        } finally {
            await pool.end();
        }
    });

    void test('sambungan pool memakai TLS minimal 1.2', async () => {
        const pool = createDatabasePool(testDatabaseConfig());

        try {
            const [rows] = await pool.query(
                "SHOW SESSION STATUS WHERE Variable_name IN ('Ssl_cipher', 'Ssl_version')",
            );
            const status = new Map(
                (rows as StatusRow[]).map((row) => [
                    row.Variable_name,
                    row.Value,
                ]),
            );

            assert.notEqual(status.get('Ssl_cipher') ?? '', '', 'Ssl_cipher');
            assert.equal(
                MIN_TLS_VERSIONS.includes(status.get('Ssl_version') ?? ''),
                true,
                'Ssl_version',
            );
        } finally {
            await pool.end();
        }
    });

    // Jalur: createDatabasePool -> pool.pool.config.connectionConfig.ssl, opsi
    // yang diteruskan mysql2 ke tls.connect. Batas minimal tidak terlihat dari
    // versi yang tercapai (MySQL menawarkan 1.3), jadi konfigurasinya diperiksa.
    // Harapan memakai literal sengaja, supaya penurunan batas ikut gagal.
    void test('D-752: konfigurasi pool mewajibkan TLS minimal 1.2, tanpa pemeriksaan sertifikat dan tanpa kunci publik', async () => {
        const pool = createDatabasePool(testDatabaseConfig());

        try {
            // Tipe mysql2 tidak memuat connectionConfig; diambil lewat Reflect.
            const connectionConfig: unknown = Reflect.get(
                pool.pool.config,
                'connectionConfig',
            );
            const ssl: unknown = Reflect.get(connectionConfig as object, 'ssl');

            assert.equal(typeof ssl, 'object', 'ssl harus berupa opsi TLS');
            assert.notEqual(ssl, null, 'ssl tidak boleh kosong');
            assert.deepEqual(ssl, {
                rejectUnauthorized: false,
                minVersion: 'TLSv1.2',
            });
            assert.notEqual(
                Reflect.get(
                    connectionConfig as object,
                    'allowPublicKeyRetrieval',
                ),
                true,
                'allowPublicKeyRetrieval',
            );
        } finally {
            await pool.end();
        }
    });

    void test('MySQL tanpa TLS: sambungan ditolak, tidak turun ke tanpa TLS, tidak ada sandi terkirim', async (t) => {
        const fake = await startFakeServerWithoutTls();
        t.after(() => fake.close());
        const pool = createDatabasePool({
            host: '127.0.0.1',
            port: fake.port,
            database: 'toothfairy_whatsapp_uji',
            user: 'pengguna_uji',
            password: FAKE_PASSWORD,
        });
        t.after(() => pool.end());

        await assert.rejects(
            () => pool.query('SELECT 1'),
            (error: unknown) => {
                assert.equal(error instanceof Error, true);
                assert.equal(
                    error instanceof Error && 'code' in error
                        ? error.code
                        : undefined,
                    'HANDSHAKE_NO_SSL_SUPPORT',
                );

                return true;
            },
        );
        await fake.connectionClosed();

        assert.equal(
            fake.receivedBytes(),
            0,
            'byte yang diterima server palsu',
        );
    });
});
