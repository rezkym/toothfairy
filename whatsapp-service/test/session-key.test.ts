import assert from 'node:assert/strict';
import { describe, test } from 'node:test';

import { MAIN_SESSION, parseSessionKey } from '../src/session-key.ts';

// Harapan dari domains/12-whatsapp-service/spec.md §4.10: kunci sesi `main` dan
// `branch:<id>`; nama folder sesi hanya dari kunci yang lolos pola ini.
void describe('domains/12-whatsapp-service/spec.md §4.10: kunci sesi', () => {
    void test('main dan branch:<id> diterima apa adanya', () => {
        assert.equal(MAIN_SESSION, 'main');

        for (const key of [
            'main',
            'branch:1',
            'branch:3',
            'branch:10',
            'branch:12345678901234567890',
        ]) {
            assert.equal(parseSessionKey(key), key, key);
        }
    });

    void test('bentuk lain ditolak sebelum menyentuh disk', () => {
        for (const key of [
            'branch:0',
            'branch:01',
            'branch:',
            'branch:1/../main',
            '../main',
            'MAIN',
            '',
            'main/',
            ' main',
            'branch:1 ',
            'branch:-1',
            'branch:1.5',
            'branch:123456789012345678901',
            'main-logged-out-2026-11-13T01-02-03-456Z',
        ]) {
            assert.equal(parseSessionKey(key), null, JSON.stringify(key));
        }
    });
});
