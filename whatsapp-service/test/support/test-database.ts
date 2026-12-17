import { randomUUID } from 'node:crypto';

import { createDatabasePool, readDatabaseConfig } from '../../src/database.ts';
import type { DatabaseConfig, DatabasePool } from '../../src/database.ts';

// Selalu database testing ini, apa pun isi WHATSAPP_DB_DATABASE, agar test tidak
// pernah menyentuh database development (domains/12-whatsapp-service/tests.md §3).
export const TEST_DATABASE = 'toothfairy_whatsapp_testing';

// Kunci bersama untuk test yang memanggil failInterrupted (menyentuh semua baris).
export const FAIL_INTERRUPTED_LOCK =
    'toothfairy_whatsapp_testing_fail_interrupted';
const LOCK_TIMEOUT_SECONDS = 120;

export function testDatabaseConfig(): DatabaseConfig {
    const result = readDatabaseConfig({
        ...process.env,
        WHATSAPP_DB_DATABASE: TEST_DATABASE,
    });

    if (!result.ok) {
        throw new Error(
            `Database testing service WhatsApp belum dikonfigurasi di whatsapp-service/.env (${result.errorCode}).`,
        );
    }

    return result.config;
}

/** Pool ke database testing; pemanggil menutupnya dengan `pool.end()`. */
export function openTestPool(): DatabasePool {
    return createDatabasePool(testDatabaseConfig());
}

/** Awalan sender unik per berkas test agar berkas yang berjalan bersamaan tidak saling mengganggu. */
export function uniqueSenderPrefix(): string {
    return `t${randomUUID().slice(0, 8)}`;
}

export async function deleteRowsOfSenders(
    pool: DatabasePool,
    prefix: string,
): Promise<void> {
    const pattern = `${prefix}%`;

    await pool.query('DELETE FROM outbound_messages WHERE sender LIKE ?', [
        pattern,
    ]);
    await pool.query('DELETE FROM sender_slots WHERE sender LIKE ?', [pattern]);
}

/** Memegang GET_LOCK lewat koneksi tersendiri; hasilnya fungsi pelepas kunci. */
export async function holdFailInterruptedLock(
    pool: DatabasePool,
): Promise<() => Promise<void>> {
    const connection = await pool.getConnection();
    const [rows] = await connection.query('SELECT GET_LOCK(?, ?) AS acquired', [
        FAIL_INTERRUPTED_LOCK,
        LOCK_TIMEOUT_SECONDS,
    ]);
    const acquired = (rows as { acquired: number | null }[])[0]?.acquired;

    if (acquired !== 1) {
        connection.release();
        throw new Error('Kunci test failInterrupted tidak didapat.');
    }

    return async () => {
        await connection.query('SELECT RELEASE_LOCK(?)', [
            FAIL_INTERRUPTED_LOCK,
        ]);
        connection.release();
    };
}
