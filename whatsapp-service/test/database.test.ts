import assert from 'node:assert/strict';
import { after, describe, test } from 'node:test';

import {
    createDatabasePool,
    ensureSchema,
    readDatabaseConfig,
} from '../src/database.ts';
import { openTestPool, TEST_DATABASE } from './support/test-database.ts';

// Harapan dari domains/12-whatsapp-service/data.md (tabel outbound_messages dan
// sender_slots), spec.md §4.13 (database sendiri), D-735 (tabel dibuat service).
const valid = {
    WHATSAPP_DB_HOST: 'mysql',
    WHATSAPP_DB_PORT: '3307',
    WHATSAPP_DB_DATABASE: 'toothfairy_whatsapp',
    WHATSAPP_DB_USERNAME: 'pengguna_uji',
    WHATSAPP_DB_PASSWORD: 'sandi-uji-bukan-rahasia',
};

void describe('D-735, domains/12-whatsapp-service/spec.md §4.13: konfigurasi database service', () => {
    void test('konfigurasi lengkap dipakai apa adanya', () => {
        assert.deepEqual(readDatabaseConfig(valid), {
            ok: true,
            config: {
                host: 'mysql',
                port: 3307,
                database: 'toothfairy_whatsapp',
                user: 'pengguna_uji',
                password: 'sandi-uji-bukan-rahasia',
            },
        });
    });

    void test('host dan port kosong atau tidak ada memakai 127.0.0.1 dan 3306', () => {
        for (const value of [undefined, '']) {
            const result = readDatabaseConfig({
                ...valid,
                WHATSAPP_DB_HOST: value,
                WHATSAPP_DB_PORT: value,
            });

            assert.equal(result.ok, true, String(value));
            assert.equal(result.ok && result.config.host, '127.0.0.1');
            assert.equal(result.ok && result.config.port, 3306);
        }
    });

    void test('host IPv6 dan nama host diterima; spasi, skema, atau port ditolak db_host_invalid', () => {
        for (const host of ['::1', '10.0.0.5', 'mysql-staging']) {
            assert.equal(
                readDatabaseConfig({ ...valid, WHATSAPP_DB_HOST: host }).ok,
                true,
                host,
            );
        }

        for (const host of ['   ', 'a b', 'tcp://mysql', 'mysql:3306']) {
            assert.deepEqual(
                readDatabaseConfig({ ...valid, WHATSAPP_DB_HOST: host }),
                { ok: false, errorCode: 'db_host_invalid' },
                host,
            );
        }
    });

    void test('port 1 dan 65535 diterima; 0, 65536, dan bukan bilangan bulat ditolak db_port_invalid', () => {
        for (const port of ['1', '65535']) {
            const result = readDatabaseConfig({
                ...valid,
                WHATSAPP_DB_PORT: port,
            });

            assert.equal(result.ok && result.config.port, Number(port), port);
        }

        for (const port of ['0', '65536', 'abc', '33.06', '-1', '3306x']) {
            assert.deepEqual(
                readDatabaseConfig({ ...valid, WHATSAPP_DB_PORT: port }),
                { ok: false, errorCode: 'db_port_invalid' },
                port,
            );
        }
    });

    void test('nama database wajib dan hanya huruf, angka, garis bawah, 1 sampai 64 karakter', () => {
        assert.equal(
            readDatabaseConfig({
                ...valid,
                WHATSAPP_DB_DATABASE: 'a'.repeat(64),
            }).ok,
            true,
        );

        for (const name of [
            undefined,
            '',
            'a'.repeat(65),
            'toothfairy-whatsapp',
            'db`; DROP',
            'nama db',
        ]) {
            assert.deepEqual(
                readDatabaseConfig({ ...valid, WHATSAPP_DB_DATABASE: name }),
                { ok: false, errorCode: 'db_name_invalid' },
                String(name),
            );
        }
    });

    void test('username dan password wajib diisi', () => {
        for (const value of [undefined, '']) {
            assert.deepEqual(
                readDatabaseConfig({ ...valid, WHATSAPP_DB_USERNAME: value }),
                { ok: false, errorCode: 'db_username_missing' },
                String(value),
            );
            assert.deepEqual(
                readDatabaseConfig({ ...valid, WHATSAPP_DB_PASSWORD: value }),
                { ok: false, errorCode: 'db_password_missing' },
                String(value),
            );
        }
    });
});

type ColumnRow = {
    name: string;
    type: string;
    nullable: string;
    defaultValue: string | null;
    extra: string;
};

type IndexRow = {
    indexName: string;
    nonUnique: number;
    columnName: string;
    position: number;
};

void describe('D-735, domains/12-whatsapp-service/data.md: skema dibuat service', () => {
    const pool = openTestPool();

    after(() => pool.end());

    const columnsOf = async (table: string): Promise<ColumnRow[]> => {
        const [rows] = await pool.query(
            `SELECT COLUMN_NAME AS name, COLUMN_TYPE AS type, IS_NULLABLE AS nullable,
                    COLUMN_DEFAULT AS defaultValue, EXTRA AS extra
               FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?
              ORDER BY ORDINAL_POSITION`,
            [TEST_DATABASE, table],
        );

        return rows as ColumnRow[];
    };

    const indexesOf = async (table: string): Promise<IndexRow[]> => {
        const [rows] = await pool.query(
            `SELECT INDEX_NAME AS indexName, NON_UNIQUE AS nonUnique,
                    COLUMN_NAME AS columnName, SEQ_IN_INDEX AS position
               FROM information_schema.STATISTICS
              WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?
              ORDER BY INDEX_NAME, SEQ_IN_INDEX`,
            [TEST_DATABASE, table],
        );

        return (rows as IndexRow[]).map((row) => ({
            ...row,
            nonUnique: Number(row.nonUnique),
            position: Number(row.position),
        }));
    };

    void test('ensureSchema aman dijalankan dua kali', async () => {
        await ensureSchema(pool);
        await ensureSchema(pool);

        const [rows] = await pool.query(
            `SELECT TABLE_NAME AS name, ENGINE AS engine, TABLE_COLLATION AS collation
               FROM information_schema.TABLES
              WHERE TABLE_SCHEMA = ? AND TABLE_NAME IN ('outbound_messages', 'sender_slots')
              ORDER BY TABLE_NAME`,
            [TEST_DATABASE],
        );

        assert.deepEqual(rows, [
            {
                name: 'outbound_messages',
                engine: 'InnoDB',
                collation: 'utf8mb4_unicode_ci',
            },
            {
                name: 'sender_slots',
                engine: 'InnoDB',
                collation: 'utf8mb4_unicode_ci',
            },
        ]);
    });

    void test('kolom outbound_messages persis sesuai data.md', async () => {
        await ensureSchema(pool);

        const column = (
            name: string,
            type: string,
            nullable: 'YES' | 'NO',
            defaultValue: string | null = null,
            extra = '',
        ): ColumnRow => ({ name, type, nullable, defaultValue, extra });

        assert.deepEqual(await columnsOf('outbound_messages'), [
            column('id', 'bigint unsigned', 'NO', null, 'auto_increment'),
            column('request_id', 'char(36)', 'NO'),
            column('sender', 'varchar(40)', 'NO'),
            column('kind', 'varchar(20)', 'NO'),
            column('phone', 'varchar(15)', 'NO'),
            column('body', 'text', 'YES'),
            column('priority_rank', 'tinyint unsigned', 'NO', '0'),
            column('promoted_at', 'datetime(3)', 'YES'),
            column('state', 'varchar(30)', 'NO'),
            column('attempt', 'tinyint unsigned', 'NO', '0'),
            column('first_scheduled_at', 'datetime(3)', 'NO'),
            column('scheduled_at', 'datetime(3)', 'NO'),
            column('error_code', 'varchar(50)', 'YES'),
            column('created_at', 'datetime(3)', 'NO'),
            column('final_at', 'datetime(3)', 'YES'),
            column('reported_at', 'datetime(3)', 'YES'),
            column('report_attempts', 'int unsigned', 'NO', '0'),
            column('report_due_at', 'datetime(3)', 'YES'),
        ]);
    });

    void test('indeks outbound_messages: primary id, unik request_id, indeks ambil pesan, dan indeks laporan', async () => {
        await ensureSchema(pool);

        const index = (
            indexName: string,
            nonUnique: number,
            columnName: string,
            position: number,
        ): IndexRow => ({ indexName, nonUnique, columnName, position });
        const claim = 'outbound_messages_claim_index';
        const report = 'outbound_messages_report_index';

        assert.deepEqual(await indexesOf('outbound_messages'), [
            index(claim, 1, 'sender', 1),
            index(claim, 1, 'state', 2),
            index(claim, 1, 'priority_rank', 3),
            index(claim, 1, 'promoted_at', 4),
            index(claim, 1, 'scheduled_at', 5),
            index(claim, 1, 'id', 6),
            index(report, 1, 'reported_at', 1),
            index(report, 1, 'report_due_at', 2),
            index(report, 1, 'id', 3),
            index('outbound_messages_request_id_unique', 0, 'request_id', 1),
            index('PRIMARY', 0, 'id', 1),
        ]);
    });

    void test('kolom dan indeks sender_slots persis sesuai data.md', async () => {
        await ensureSchema(pool);

        assert.deepEqual(await columnsOf('sender_slots'), [
            {
                name: 'sender',
                type: 'varchar(40)',
                nullable: 'NO',
                defaultValue: null,
                extra: '',
            },
            {
                name: 'next_send_at',
                type: 'datetime(3)',
                nullable: 'NO',
                defaultValue: null,
                extra: '',
            },
        ]);
        assert.deepEqual(await indexesOf('sender_slots'), [
            {
                indexName: 'PRIMARY',
                nonUnique: 0,
                columnName: 'sender',
                position: 1,
            },
        ]);
    });
});

void describe('domains/12-whatsapp-service/spec.md §4.13: server database tidak terjangkau', () => {
    void test('ensureSchema melempar galat bila server menolak sambungan', async () => {
        const pool = createDatabasePool({
            host: '127.0.0.1',
            port: 1,
            database: TEST_DATABASE,
            user: 'tidak_ada',
            password: 'tidak-ada',
        });

        try {
            await assert.rejects(() => ensureSchema(pool));
        } finally {
            await pool.end();
        }
    });
});
