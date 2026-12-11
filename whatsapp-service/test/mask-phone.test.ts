import assert from 'node:assert/strict';
import { describe, test } from 'node:test';

import { maskPhone } from '../src/mask-phone.ts';

// Kontrak 04-security-privacy.md §Privasi (WhatsApp) [DL-23]: 6281234567890 -> 6281****7890.
// Perilaku nomor pendek/aneh: keputusan D-195.
void describe('OPS-01, DL-23: penyamaran nomor di log', () => {
    void test('menyisakan 4 digit awal dan 4 digit akhir dengan empat bintang', () => {
        assert.equal(maskPhone('6281234567890'), '6281****7890');
    });

    void test('tetap memakai empat bintang untuk nomor yang lebih panjang', () => {
        assert.equal(maskPhone('62812345678901'), '6281****8901');
    });

    void test('nomor 10 digit tetap menyembunyikan dua digit tengah', () => {
        assert.equal(maskPhone('6281234567'), '6281****4567');
    });

    void test('nomor kurang dari 10 digit disembunyikan seluruhnya', () => {
        assert.equal(maskPhone('628123456'), '****');
        assert.equal(maskPhone('1234'), '****');
    });

    void test('input bukan hanya digit disembunyikan seluruhnya tanpa melempar error', () => {
        const odd = ['', '+6281234567890', '62 8123 4567 890', 'abcdefghijkl'];

        for (const phone of odd) {
            assert.doesNotThrow(() => maskPhone(phone));
            assert.equal(maskPhone(phone), '****', JSON.stringify(phone));
        }
    });
});
