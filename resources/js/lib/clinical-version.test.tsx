import { describe, expect, it } from 'vite-plus/test';

import { savedVersion, UNCERTAIN_SAVE_TEXT } from '@/lib/clinical-version';

// Harapan: domains/06-clinical-records/spec.md §4.18 dan backend.md §3.5 (flash `saved_version` selalu lima kunci; layar
// hanya boleh memakai versi yang keempat identitasnya cocok dengan permintaannya).
const target = {
    kind: 'periodontal',
    visit_id: 12,
    tooth_number: 16,
    follow_up_id: null,
} as const;

const saved = { ...target, version: 3 };

describe('savedVersion (PK-40)', () => {
    it('flash dengan keempat identitas cocok memberi versinya', () => {
        expect(savedVersion({ flash: { saved_version: saved } }, target)).toBe(
            3,
        );
    });

    it.each([
        ['kind', { kind: 'odontogram' as const }],
        ['visit_id', { visit_id: 13 }],
        ['tooth_number', { tooth_number: 17 }],
        ['follow_up_id', { follow_up_id: 4 }],
    ])('beda %s: bukan milik permintaan ini', (_name, other) => {
        expect(
            savedVersion(
                { flash: { saved_version: { ...saved, ...other } } },
                target,
            ),
        ).toBeNull();
    });

    it('tanpa flash: tidak ada versi', () => {
        expect(savedVersion({ flash: {} }, target)).toBeNull();
    });

    it('teks belum pasti persis seperti yang disetujui', () => {
        expect(UNCERTAIN_SAVE_TEXT).toBe(
            'Belum pasti tersimpan. Salin isian Anda bila masih diperlukan, lalu muat ulang untuk memeriksanya.',
        );
    });
});
