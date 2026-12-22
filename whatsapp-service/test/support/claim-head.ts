import type {
    ClaimedMessage,
    ExpiredMessage,
    MessageStore,
} from '../../src/message-store.ts';

/**
 * Mengambil pesan seperti sebelum ada pertanyaan ke aplikasi: pemberitahuan
 * terdepan dianggap sudah dijawab boleh. Hanya untuk test; kode `src/` selalu
 * mengambil pemberitahuan lewat jawaban aplikasi
 * (domains/12-whatsapp-service/spec.md §4.20).
 */
export async function claimHead(
    store: MessageStore,
    sender: string,
    connected: boolean,
    nowMs: number,
    onExpired?: (message: ExpiredMessage) => void,
): Promise<ClaimedMessage | null> {
    const head = await store.nextNotificationToCheck(sender, nowMs, []);

    return store.claimNext(
        sender,
        connected,
        nowMs,
        head?.requestId ?? null,
        onExpired,
    );
}
