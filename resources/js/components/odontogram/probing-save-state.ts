export type ProbingSaveState = 'idle' | 'saving' | 'saved' | 'error';

/** Keterangan status simpan otomatis panel probing (`role="status"`). */
export const SAVE_STATUS_TEXT: Record<ProbingSaveState, string> = {
    idle: 'Tersimpan otomatis saat angka diisi.',
    saving: 'Menyimpan…',
    saved: 'Tersimpan.',
    error: 'Belum tersimpan. Periksa koneksi lalu coba lagi.',
};

export const READ_ONLY_STATUS_TEXT = 'Hanya-baca.';

/** "16", "16 dan 17", "16, 17, dan 18". */
function joinNumbers(numbers: number[]): string {
    if (numbers.length < 3) {
        return numbers.join(' dan ');
    }

    return `${numbers.slice(0, -1).join(', ')}, dan ${numbers.at(-1)}`;
}

/** Pesan gigi yang berhenti disimpan: gigi berteks sama digabung ("Gigi 16 dan 17: …"), teks berbeda baris terpisah. */
export function blockedToothLines(
    blocked: ReadonlyMap<number, string>,
): string[] {
    const teeth = new Map<string, number[]>();

    for (const [tooth, message] of [...blocked].sort(([a], [b]) => a - b)) {
        teeth.set(message, [...(teeth.get(message) ?? []), tooth]);
    }

    return [...teeth].map(
        ([message, numbers]) => `Gigi ${joinNumbers(numbers)}: ${message}`,
    );
}
