import { MAIN_SESSION, parseSessionKey } from './session-key.ts';
import type { SessionKey } from './session-key.ts';
import {
    listStoredSessions,
    migrateLegacySession,
    sessionDirectory,
} from './session-storage.ts';
import type {
    ConnectionAccount,
    ConnectionState,
    Log,
    PairingResetResult,
    StartedConnection,
} from './whatsapp-connection.ts';

// Satu program, banyak sesi (domains/12-whatsapp-service/spec.md §4.10, D-743):
// `main` selalu ada, sesi cabang dari folder tersimpan atau dari perintah reset.

export type StartConnection = (options: {
    authDir: string;
    log: Log;
}) => StartedConnection;

export type SessionSummary = {
    key: SessionKey;
    state: ConnectionState;
    account: ConnectionAccount | null;
    lastConnectedAt: Date | null;
};

export type RegistryStartResult = { ok: true } | { ok: false };

/** `notFound` = kunci tidak sah atau (untuk hapus) sesi tidak terdaftar. */
export type SessionCommandResult =
    | PairingResetResult
    | { ok: false; notFound: true };

export type SessionRegistry = {
    /** Memindah sesi versi lama lalu membuka `main` dan semua sesi cabang tersimpan. */
    start(): Promise<RegistryStartResult>;
    /** null = tidak ada sesi untuk kunci ini. */
    get(key: string): StartedConnection | null;
    list(): SessionSummary[];
    reset(key: string): Promise<SessionCommandResult>;
    remove(key: string): Promise<SessionCommandResult>;
    /** Menutup semua socket tanpa logout. */
    stop(): Promise<void>;
};

type RegistryOptions = {
    rootDir: string;
    log: Log;
    startConnection: StartConnection;
};

const NOT_FOUND = { ok: false, notFound: true } as const;
const BRANCH_PREFIX = 'branch:';

/** main lebih dulu, lalu cabang urut angka id (id sampai 20 digit: BigInt). */
function compareKeys(a: SessionKey, b: SessionKey): number {
    if (a === b) {
        return 0;
    }

    if (a === MAIN_SESSION || b === MAIN_SESSION) {
        return a === MAIN_SESSION ? -1 : 1;
    }

    const idA = BigInt(a.slice(BRANCH_PREFIX.length));
    const idB = BigInt(b.slice(BRANCH_PREFIX.length));

    return idA < idB ? -1 : 1;
}

export function createSessionRegistry(
    options: RegistryOptions,
): SessionRegistry {
    const { rootDir, log, startConnection } = options;
    const sessions = new Map<SessionKey, StartedConnection>();
    // Reset bersamaan untuk cabang baru berbagi satu pembuatan sesi.
    const creating = new Map<SessionKey, Promise<SessionCommandResult>>();

    const sessionLog =
        (key: SessionKey): Log =>
        (level, event, fields) => {
            log(level, event, { session: key, ...fields });
        };

    const open = (key: SessionKey): StartedConnection => {
        const connection = startConnection({
            authDir: sessionDirectory(rootDir, key),
            log: sessionLog(key),
        });
        sessions.set(key, connection);

        return connection;
    };

    const createBranch = (key: SessionKey): Promise<SessionCommandResult> => {
        open(key);
        sessionLog(key)('info', 'session_created', {});
        const created = Promise.resolve<SessionCommandResult>({
            ok: true,
            deviceUnlinked: false,
        }).finally(() => {
            creating.delete(key);
        });
        creating.set(key, created);

        return created;
    };

    return {
        start: () => {
            if (!migrateLegacySession(rootDir, log).ok) {
                return Promise.resolve({ ok: false });
            }

            open(MAIN_SESSION);

            for (const key of listStoredSessions(rootDir)) {
                if (key !== MAIN_SESSION) {
                    open(key);
                }
            }

            return Promise.resolve({ ok: true });
        },
        get: (key) => {
            const parsed = parseSessionKey(key);

            return parsed === null ? null : (sessions.get(parsed) ?? null);
        },
        list: () =>
            [...sessions.entries()]
                .sort(([a], [b]) => compareKeys(a, b))
                .map(([key, connection]) => ({
                    key,
                    state: connection.getState(),
                    account: connection.getAccount(),
                    lastConnectedAt: connection.getLastConnectedAt(),
                })),
        reset: (key) => {
            const parsed = parseSessionKey(key);

            if (parsed === null) {
                return Promise.resolve(NOT_FOUND);
            }

            const pending = creating.get(parsed);

            if (pending !== undefined) {
                return pending;
            }

            const existing = sessions.get(parsed);

            return existing === undefined
                ? createBranch(parsed)
                : existing.resetPairing();
        },
        remove: async (key) => {
            const parsed = parseSessionKey(key);
            const connection =
                parsed === null ? undefined : sessions.get(parsed);

            if (parsed === null || connection === undefined) {
                return NOT_FOUND;
            }

            // main tetap terdaftar dengan objek yang sama dan langsung siap QR;
            // pesan cabang yang menunggu ditutup oleh dispatcher (D-743).
            const isMain = parsed === MAIN_SESSION;
            const result = await connection.discardSession({ reopen: isMain });

            if (result.ok && !isMain) {
                sessions.delete(parsed);
            }

            return result;
        },
        stop: async () => {
            await Promise.all(
                [...sessions.values()].map((connection) => connection.stop()),
            );
        },
    };
}
