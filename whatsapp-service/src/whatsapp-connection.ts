import { chmodSync, mkdirSync, renameSync } from 'node:fs';
import { dirname, join } from 'node:path';

import makeWASocket, {
    DisconnectReason,
    useMultiFileAuthState,
} from '@whiskeysockets/baileys';

export type ConnectionState = 'connected' | 'disconnected' | 'needs_pairing';

export type LogLevel = 'info' | 'warn' | 'error';

export type LogFields = Record<string, string | number | boolean | null>;

export type Log = (level: LogLevel, event: string, fields?: LogFields) => void;

/**
 * Hasil reset pairing eksplisit (D-202): `deviceUnlinked` = WhatsApp sudah
 * menghapus tautan perangkat lama; `ok: false` = sesi gagal dipindah.
 */
export type PairingResetResult =
    | { ok: true; deviceUnlinked: boolean }
    | { ok: false };

/**
 * Akun WhatsApp pengirim (OPS-02, D-241 butir 2). `phone` = `62…` tanpa `+`, sufiks perangkat, atau domain; null bila
 * nomor tidak diketahui (mis. akun hanya punya LID). `name` = nama tampilan akun, null bila tidak ada.
 */
export type ConnectionAccount = {
    phone: string | null;
    name: string | null;
};

/** Bagian `Contact` Baileys (`socket.user` = `authState.creds.me`) yang dipakai untuk identitas akun. */
export type SocketUser = {
    id: string;
    phoneNumber?: string;
    name?: string;
    notify?: string;
    verifiedName?: string;
};

export interface WhatsappConnection {
    getState(): ConnectionState;
    getAccount(): ConnectionAccount | null;
    getQr(): string | null;
    sendText(phone: string, message: string): Promise<void>;
    resetPairing(): Promise<PairingResetResult>;
}

export type StartedConnection = WhatsappConnection & {
    stop(): Promise<void>;
};

export type ConnectionUpdate = {
    connection?: 'open' | 'connecting' | 'close';
    lastDisconnect?: { error?: unknown };
    qr?: string;
};

/** Bagian socket Baileys yang dipakai service; palsu di test (D-196). */
export type WhatsappSocket = {
    onConnectionUpdate(listener: (update: ConnectionUpdate) => void): void;
    sendText(jid: string, text: string): Promise<void>;
    getUser(): SocketUser | undefined;
    logout(): Promise<void>;
    end(): Promise<void>;
};

type StartOptions = {
    authDir: string;
    log: Log;
    openSocket?: (authDir: string) => Promise<WhatsappSocket>;
    schedule?: (run: () => void, delayMs: number) => void;
    now?: () => Date;
    logoutTimeoutMs?: number;
};

const SESSION_DIRECTORY_MODE = 0o700;
const BASE_RECONNECT_DELAY_MS = 1000;
const MAX_RECONNECT_DELAY_MS = 30_000;
const LOGOUT_TIMEOUT_MS = 3000;

// Penyebab berhenti yang tidak membaik dengan reconnect otomatis: butuh
// tindakan operator (D-196). loggedOut ditangani terpisah.
const NO_RECONNECT_REASONS: ReadonlySet<number> = new Set([
    DisconnectReason.connectionReplaced,
    DisconnectReason.forbidden,
    DisconnectReason.badSession,
    DisconnectReason.multideviceMismatch,
]);

const PHONE_PATTERN = /^62\d{8,13}$/;
const PHONE_JID_DOMAIN = 's.whatsapp.net';

/** `62xxx:NN@s.whatsapp.net` → `62xxx`; LID, domain lain, atau bentuk tak valid → null (nomor tidak pernah ditebak dari LID). */
function phoneFromJid(jid: string | undefined): string | null {
    if (jid === undefined) {
        return null;
    }

    const [userPart, domain, ...rest] = jid.split('@');
    const digits = userPart?.split(':')[0] ?? '';

    if (domain !== PHONE_JID_DOMAIN || rest.length > 0) {
        return null;
    }

    return PHONE_PATTERN.test(digits) ? digits : null;
}

function accountFromUser(
    user: SocketUser | undefined,
): ConnectionAccount | null {
    if (user === undefined) {
        return null;
    }

    const name = [user.notify, user.verifiedName, user.name]
        .map((candidate) => candidate?.trim() ?? '')
        .find((candidate) => candidate !== '');

    return {
        phone: phoneFromJid(user.phoneNumber) ?? phoneFromJid(user.id),
        name: name ?? null,
    };
}

const noop = (): void => undefined;

type SilentLogger = {
    level: string;
    child(bindings: Record<string, unknown>): SilentLogger;
    trace(object: unknown, message?: string): void;
    debug(object: unknown, message?: string): void;
    info(object: unknown, message?: string): void;
    warn(object: unknown, message?: string): void;
    error(object: unknown, message?: string): void;
};

// Log internal Baileys bisa memuat JID/isi pesan; dibungkam seluruhnya.
const silentLogger: SilentLogger = {
    level: 'silent',
    child: () => silentLogger,
    trace: noop,
    debug: noop,
    info: noop,
    warn: noop,
    error: noop,
};

export function errorClass(error: unknown): string {
    return error instanceof Error ? error.name : 'unknown';
}

function statusCodeOf(error: unknown): number | undefined {
    if (typeof error !== 'object' || error === null || !('output' in error)) {
        return undefined;
    }

    const { output } = error;

    if (
        typeof output === 'object' &&
        output !== null &&
        'statusCode' in output &&
        typeof output.statusCode === 'number'
    ) {
        return output.statusCode;
    }

    return undefined;
}

/** Folder sesi Baileys: permission 700 (04-security-privacy.md §Secret). */
export function prepareAuthDirectory(authDir: string): void {
    mkdirSync(authDir, { recursive: true, mode: SESSION_DIRECTORY_MODE });
    // `mode` pada mkdir tidak mengubah folder yang sudah ada dan tunduk umask.
    chmodSync(authDir, SESSION_DIRECTORY_MODE);
}

async function openBaileysSocket(authDir: string): Promise<WhatsappSocket> {
    const { state, saveCreds } = await useMultiFileAuthState(authDir);
    // markOnlineOnConnect: false agar ponsel klinik tetap menerima notifikasi.
    const socket = makeWASocket({
        auth: state,
        logger: silentLogger,
        markOnlineOnConnect: false,
    });

    socket.ev.on('creds.update', saveCreds);

    return {
        onConnectionUpdate: (listener) => {
            socket.ev.on('connection.update', listener);
        },
        sendText: async (jid, text) => {
            await socket.sendMessage(jid, { text });
        },
        getUser: () => socket.user,
        logout: async () => {
            await socket.logout();
        },
        end: async () => {
            await socket.end(undefined);
        },
    };
}

function scheduleWithTimer(run: () => void, delayMs: number): void {
    setTimeout(run, delayMs);
}

/**
 * Menyambung ke WhatsApp dan menjaga status koneksi + QR terakhir
 * (domains/12-whatsapp-service/spec.md §A. Keadaan sekarang (kode), butir 4.5). Aturan reconnect: D-196.
 */
export function startWhatsappConnection(
    options: StartOptions,
): StartedConnection {
    const {
        authDir,
        log,
        openSocket = openBaileysSocket,
        schedule = scheduleWithTimer,
        now = () => new Date(),
        logoutTimeoutMs = LOGOUT_TIMEOUT_MS,
    } = options;

    let state: ConnectionState = 'disconnected';
    let qr: string | null = null;
    let account: ConnectionAccount | null = null;
    let socket: WhatsappSocket | null = null;
    let generation = 0;
    let failures = 0;
    let stopped = false;
    let resetting: Promise<PairingResetResult> | null = null;

    const setState = (next: ConnectionState): void => {
        if (next !== state) {
            state = next;
            log('info', 'connection_state', { state });
        }
    };

    const scheduleReconnect = (): void => {
        const delayMs = Math.min(
            BASE_RECONNECT_DELAY_MS * 2 ** failures,
            MAX_RECONNECT_DELAY_MS,
        );
        failures += 1;

        // Timer membawa generation saat dijadwalkan: bila sejak itu ada socket
        // baru (mis. reset pairing, D-202) atau ada socket aktif, timer basi
        // dan dilewati agar tidak ada dua socket memakai kredensial yang sama.
        const scheduledGeneration = generation;

        schedule(() => {
            if (scheduledGeneration === generation && socket === null) {
                void connect();
            }
        }, delayMs);
    };

    // Sesi lama dipindahkan, tidak dihapus: kredensial yang sudah ditolak
    // WhatsApp tidak berguna, tetapi keputusan membuangnya ada pada operator.
    const moveSessionAside = (): boolean => {
        const stamp = now()
            .toISOString()
            .replaceAll(':', '-')
            .replace('.', '-');

        try {
            renameSync(
                authDir,
                join(dirname(authDir), `auth-logged-out-${stamp}`),
            );
            prepareAuthDirectory(authDir);
            log('warn', 'session_moved', {});

            return true;
        } catch (error) {
            log('error', 'session_move_failed', {
                error_class: errorClass(error),
            });

            return false;
        }
    };

    const handleClose = (statusCode: number | undefined): void => {
        qr = null;
        account = null;
        socket = null;

        if (statusCode === DisconnectReason.loggedOut) {
            setState('needs_pairing');
            log('warn', 'connection_closed', {
                status_code: statusCode,
                action: 'pair_again',
            });

            if (moveSessionAside()) {
                void connect();
            }

            return;
        }

        setState('disconnected');

        if (statusCode === DisconnectReason.restartRequired) {
            log('info', 'connection_closed', {
                status_code: statusCode,
                action: 'reconnect_now',
            });
            void connect();

            return;
        }

        if (statusCode !== undefined && NO_RECONNECT_REASONS.has(statusCode)) {
            log('error', 'connection_closed', {
                status_code: statusCode,
                action: 'none',
            });

            return;
        }

        log('warn', 'connection_closed', {
            status_code: statusCode ?? null,
            action: 'reconnect_later',
        });
        scheduleReconnect();
    };

    const handleUpdate = (update: ConnectionUpdate): void => {
        if (update.qr !== undefined) {
            qr = update.qr;
            account = null;
            setState('needs_pairing');
        }

        if (update.connection === 'open') {
            qr = null;
            failures = 0;
            account = accountFromUser(socket?.getUser());
            setState('connected');
        }

        if (update.connection === 'close') {
            handleClose(statusCodeOf(update.lastDisconnect?.error));
        }
    };

    async function connect(): Promise<void> {
        if (stopped) {
            return;
        }

        generation += 1;
        const mine = generation;

        try {
            const opened = await openSocket(authDir);

            if (stopped || mine !== generation) {
                await opened.end();

                return;
            }

            socket = opened;
            opened.onConnectionUpdate((update) => {
                if (mine === generation) {
                    handleUpdate(update);
                }
            });
        } catch (error) {
            log('error', 'socket_open_failed', {
                error_class: errorClass(error),
            });

            if (!stopped && mine === generation) {
                scheduleReconnect();
            }
        }
    }

    // Logout ke WhatsApp hanya di sini (reset eksplisit Superadmin, D-202):
    // menghapus tautan perangkat di ponsel agar tidak tertinggal perangkat usang.
    // Gagal/lambat tidak menghalangi reset; hasilnya dilaporkan ke Superadmin.
    const logoutBestEffort = async (
        current: WhatsappSocket,
    ): Promise<boolean> => {
        let timer: NodeJS.Timeout | undefined;

        try {
            await Promise.race([
                current.logout(),
                new Promise<never>((_resolve, reject) => {
                    timer = setTimeout(() => {
                        reject(new Error('logout timeout'));
                    }, logoutTimeoutMs);
                }),
            ]);

            return true;
        } catch (error) {
            log('warn', 'logout_failed', { error_class: errorClass(error) });

            return false;
        } finally {
            clearTimeout(timer);
        }
    };

    const runPairingReset = async (): Promise<PairingResetResult> => {
        const stateBefore = state;
        const current = socket;

        // Event socket lama diabaikan mulai sekarang (mekanisme generation).
        generation += 1;
        socket = null;

        const deviceUnlinked =
            current === null ? false : await logoutBestEffort(current);

        try {
            await current?.end();
        } catch (error) {
            log('error', 'socket_end_failed', {
                error_class: errorClass(error),
            });
        }

        qr = null;
        account = null;

        if (!moveSessionAside()) {
            setState('disconnected');
            scheduleReconnect();
            log('error', 'pairing_reset', {
                state_before: stateBefore,
                ok: false,
            });

            return { ok: false };
        }

        setState('needs_pairing');
        void connect();
        log('info', 'pairing_reset', {
            state_before: stateBefore,
            ok: true,
            device_unlinked: deviceUnlinked,
        });

        return { ok: true, deviceUnlinked };
    };

    prepareAuthDirectory(authDir);
    void connect();

    return {
        getState: () => state,
        getQr: () => qr,
        getAccount: () => account,
        sendText: async (phone, message) => {
            if (socket === null || state !== 'connected') {
                throw new Error('whatsapp not connected');
            }

            await socket.sendText(`${phone}@s.whatsapp.net`, message);
        },
        resetPairing: () => {
            // Sudah menunggu pairing: QR yang tampil dipakai; tidak memindah folder lagi.
            if (state === 'needs_pairing' && resetting === null) {
                return Promise.resolve({ ok: true, deviceUnlinked: false });
            }

            // Permintaan bersamaan berbagi satu reset.
            resetting ??= runPairingReset().finally(() => {
                resetting = null;
            });

            return resetting;
        },
        // Hanya menutup socket; tidak pernah logout (itu memutus tautan perangkat).
        stop: async () => {
            stopped = true;
            generation += 1;

            try {
                await socket?.end();
            } catch (error) {
                log('error', 'socket_end_failed', {
                    error_class: errorClass(error),
                });
            }

            socket = null;
        },
    };
}
