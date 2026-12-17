import { isIP } from 'node:net';

import { createPool } from 'mysql2/promise';
import type { Pool } from 'mysql2/promise';

// Database antrean service sendiri: domains/12-whatsapp-service/spec.md §4.13,
// skema di domains/12-whatsapp-service/data.md; tabel dibuat service (D-735).
const DEFAULT_HOST = '127.0.0.1';
const DEFAULT_PORT = 3306;
const MAX_PORT = 65_535;
// Sama dengan aturan HOST service (server.ts readConfig).
const HOSTNAME_FORMAT = /^[A-Za-z0-9.-]+$/;
const DATABASE_NAME_FORMAT = /^[A-Za-z0-9_]{1,64}$/;
const POOL_CONNECTION_LIMIT = 5;
const CONNECT_TIMEOUT_MS = 5_000;
// D-752: sambungan selalu TLS dengan sertifikat bawaan MySQL tanpa verifikasi;
// tidak ada cabang yang mematikannya dan allowPublicKeyRetrieval tidak dipakai.
const MIN_TLS_VERSION = 'TLSv1.2';

export type DatabasePool = Pool;

export type DatabaseConfig = {
    host: string;
    port: number;
    database: string;
    user: string;
    password: string;
};

export type DatabaseConfigErrorCode =
    | 'db_host_invalid'
    | 'db_port_invalid'
    | 'db_name_invalid'
    | 'db_username_missing'
    | 'db_password_missing';

export type DatabaseConfigResult =
    | { ok: true; config: DatabaseConfig }
    | { ok: false; errorCode: DatabaseConfigErrorCode };

function readHost(raw: string): string | null {
    if (raw === '') {
        return DEFAULT_HOST;
    }

    return isIP(raw) !== 0 || HOSTNAME_FORMAT.test(raw) ? raw : null;
}

function readPort(raw: string): number | null {
    if (raw === '') {
        return DEFAULT_PORT;
    }

    const port = Number(raw);

    return /^\d+$/.test(raw) && port >= 1 && port <= MAX_PORT ? port : null;
}

/** Konfigurasi database dari variabel WHATSAPP_DB_*. */
export function readDatabaseConfig(
    env: Record<string, string | undefined>,
): DatabaseConfigResult {
    const host = readHost(env.WHATSAPP_DB_HOST ?? '');
    const port = readPort(env.WHATSAPP_DB_PORT ?? '');
    const database = env.WHATSAPP_DB_DATABASE ?? '';
    const user = env.WHATSAPP_DB_USERNAME ?? '';
    const password = env.WHATSAPP_DB_PASSWORD ?? '';

    if (host === null) {
        return { ok: false, errorCode: 'db_host_invalid' };
    }

    if (port === null) {
        return { ok: false, errorCode: 'db_port_invalid' };
    }

    if (!DATABASE_NAME_FORMAT.test(database)) {
        return { ok: false, errorCode: 'db_name_invalid' };
    }

    if (user === '') {
        return { ok: false, errorCode: 'db_username_missing' };
    }

    if (password === '') {
        return { ok: false, errorCode: 'db_password_missing' };
    }

    return { ok: true, config: { host, port, database, user, password } };
}

export function createDatabasePool(config: DatabaseConfig): DatabasePool {
    return createPool({
        ...config,
        connectionLimit: POOL_CONNECTION_LIMIT,
        connectTimeout: CONNECT_TIMEOUT_MS,
        ssl: { rejectUnauthorized: false, minVersion: MIN_TLS_VERSION },
        // Semua waktu UTC (03-data-model.md §1); kolom DATETIME(3) tanpa zona.
        timezone: 'Z',
        charset: 'utf8mb4',
    });
}

const CREATE_OUTBOUND_MESSAGES = `
CREATE TABLE IF NOT EXISTS outbound_messages (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    request_id CHAR(36) NOT NULL,
    sender VARCHAR(40) NOT NULL,
    kind VARCHAR(20) NOT NULL,
    phone VARCHAR(15) NOT NULL,
    body TEXT NULL,
    priority_rank TINYINT UNSIGNED NOT NULL DEFAULT 0,
    promoted_at DATETIME(3) NULL,
    state VARCHAR(30) NOT NULL,
    attempt TINYINT UNSIGNED NOT NULL DEFAULT 0,
    first_scheduled_at DATETIME(3) NOT NULL,
    scheduled_at DATETIME(3) NOT NULL,
    error_code VARCHAR(50) NULL,
    created_at DATETIME(3) NOT NULL,
    final_at DATETIME(3) NULL,
    reported_at DATETIME(3) NULL,
    report_attempts INT UNSIGNED NOT NULL DEFAULT 0,
    report_due_at DATETIME(3) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY outbound_messages_request_id_unique (request_id),
    KEY outbound_messages_claim_index (sender, state, priority_rank, promoted_at, scheduled_at, id),
    KEY outbound_messages_report_index (reported_at, report_due_at, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci`;

const CREATE_SENDER_SLOTS = `
CREATE TABLE IF NOT EXISTS sender_slots (
    sender VARCHAR(40) NOT NULL,
    next_send_at DATETIME(3) NOT NULL,
    PRIMARY KEY (sender)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci`;

/** Membuat tabel antrean bila belum ada; aman diulang. */
export async function ensureSchema(pool: DatabasePool): Promise<void> {
    await pool.query(CREATE_OUTBOUND_MESSAGES);
    await pool.query(CREATE_SENDER_SLOTS);
}
