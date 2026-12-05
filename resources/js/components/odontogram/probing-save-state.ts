export type ProbingSaveState = 'idle' | 'saving' | 'saved' | 'error';

/** Keterangan status simpan otomatis panel probing (`role="status"`). */
export const SAVE_STATUS_TEXT: Record<ProbingSaveState, string> = {
    idle: 'Tersimpan otomatis saat angka diisi.',
    saving: 'Menyimpan…',
    saved: 'Tersimpan.',
    error: 'Belum tersimpan. Periksa koneksi lalu coba lagi.',
};

export const READ_ONLY_STATUS_TEXT = 'Hanya-baca.';
