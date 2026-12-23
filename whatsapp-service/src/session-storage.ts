import { existsSync, readdirSync, renameSync } from 'node:fs';
import { join } from 'node:path';

import { errorClass } from './http-routes.ts';
import { MAIN_SESSION, parseSessionKey } from './session-key.ts';
import type { SessionKey } from './session-key.ts';
import { prepareAuthDirectory } from './whatsapp-connection.ts';
import type { Log } from './whatsapp-connection.ts';

// Folder sesi per kunci: storage/auth/<kunci>/ (domains/12-whatsapp-service/spec.md §4.10).
const CREDENTIALS_FILE = 'creds.json';
const SESSION_FILE_SUFFIX = '.json';

export type MigrationResult = { ok: true } | { ok: false };

export function sessionDirectory(rootDir: string, key: SessionKey): string {
    return join(rootDir, key);
}

/**
 * Urutan pindah sesi lama (D-742): creds.json paling akhir. Selama creds.json
 * masih di akar, pemindahan yang terhenti dilanjutkan saat mulai berikutnya
 * dan tautan perangkat tidak hilang.
 */
export function planLegacyMove(fileNames: string[]): string[] {
    return [
        ...fileNames.filter((name) => name !== CREDENTIALS_FILE),
        ...fileNames.filter((name) => name === CREDENTIALS_FILE),
    ];
}

function legacySessionFiles(rootDir: string): string[] {
    return readdirSync(rootDir, { withFileTypes: true })
        .filter(
            (entry) =>
                entry.isFile() && entry.name.endsWith(SESSION_FILE_SUFFIX),
        )
        .map((entry) => entry.name);
}

/**
 * Sesi tunggal versi lama (berkas langsung di storage/auth/) dipindah ke
 * storage/auth/main/ sebelum koneksi pertama dibuka (D-742). Tidak ada yang
 * ditimpa atau dihapus; `ok: false` = service menolak menyala.
 */
export function migrateLegacySession(
    rootDir: string,
    log: Log,
): MigrationResult {
    const mainDir = sessionDirectory(rootDir, MAIN_SESSION);

    if (!existsSync(join(rootDir, CREDENTIALS_FILE))) {
        return { ok: true };
    }

    if (existsSync(join(mainDir, CREDENTIALS_FILE))) {
        log('warn', 'legacy_session_ignored', {});

        return { ok: true };
    }

    try {
        const files = planLegacyMove(legacySessionFiles(rootDir));

        // Semua nama diperiksa sebelum berkas pertama dipindah.
        if (files.some((name) => existsSync(join(mainDir, name)))) {
            log('error', 'session_migration_failed', {
                reason: 'name_collision',
            });

            return { ok: false };
        }

        prepareAuthDirectory(mainDir);

        for (const name of files) {
            renameSync(join(rootDir, name), join(mainDir, name));
        }

        log('info', 'session_migrated', { files: files.length });

        return { ok: true };
    } catch (error) {
        log('error', 'session_migration_failed', {
            reason: 'move_failed',
            error_class: errorClass(error),
        });

        return { ok: false };
    }
}

/** Kunci sesi yang foldernya tersimpan; arsip `*-logged-out-*` dan nama lain diabaikan. */
export function listStoredSessions(rootDir: string): SessionKey[] {
    if (!existsSync(rootDir)) {
        return [];
    }

    return readdirSync(rootDir, { withFileTypes: true })
        .filter((entry) => entry.isDirectory())
        .map((entry) => parseSessionKey(entry.name))
        .filter((key) => key !== null);
}
