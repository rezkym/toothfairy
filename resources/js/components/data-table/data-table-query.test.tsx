import { describe, expect, it } from 'vite-plus/test';

import {
    DEFAULT_QUERY_KEYS,
    nextSort,
    parseQuery,
    readSort,
    searchQuery,
    sortQuery,
} from '@/components/data-table/data-table-query';

// Harapan: D-265 (urut kolom di server lewat query string; siklus asc → desc → bawaan; page kembali ke 1; filter lain
// terbawa; kunci per daftar agar halaman multi-daftar tidak bentrok) dan jawaban orchestrator Q3 (state dibaca dari URL).
const ASSISTANT_KEYS = {
    page: 'assistants_page',
    sort: 'assistants_sort',
    direction: 'assistants_direction',
};

describe('kunci query bawaan', () => {
    it('page, sort, direction', () => {
        expect(DEFAULT_QUERY_KEYS).toEqual({
            page: 'page',
            sort: 'sort',
            direction: 'direction',
        });
    });
});

describe('parseQuery', () => {
    it('membaca query string dari URL halaman Inertia', () => {
        expect(
            parseQuery('/staff/sessions?date=2026-11-20&q=siti%20a'),
        ).toEqual({ date: '2026-11-20', q: 'siti a' });
    });

    it('URL tanpa query menghasilkan objek kosong', () => {
        expect(parseQuery('/staff/sessions')).toEqual({});
    });
});

describe('readSort', () => {
    it('tanpa sort di URL = null (urutan bawaan)', () => {
        expect(readSort({ q: 'a' }, DEFAULT_QUERY_KEYS)).toBeNull();
    });

    it('membaca kolom dan arah', () => {
        expect(
            readSort({ sort: 'name', direction: 'desc' }, DEFAULT_QUERY_KEYS),
        ).toEqual({ column: 'name', direction: 'desc' });
    });

    it('sort tanpa direction = asc', () => {
        expect(readSort({ sort: 'name' }, DEFAULT_QUERY_KEYS)).toEqual({
            column: 'name',
            direction: 'asc',
        });
    });

    it('memakai kunci milik daftar itu saja', () => {
        const query = {
            sort: 'status',
            assistants_sort: 'name',
            assistants_direction: 'asc',
        };

        expect(readSort(query, ASSISTANT_KEYS)).toEqual({
            column: 'name',
            direction: 'asc',
        });
    });
});

describe('nextSort (siklus urut)', () => {
    it('belum diurutkan → asc', () => {
        expect(nextSort(null, 'name')).toEqual({
            column: 'name',
            direction: 'asc',
        });
    });

    it('asc → desc', () => {
        expect(nextSort({ column: 'name', direction: 'asc' }, 'name')).toEqual({
            column: 'name',
            direction: 'desc',
        });
    });

    it('desc → kembali ke bawaan (null)', () => {
        expect(
            nextSort({ column: 'name', direction: 'desc' }, 'name'),
        ).toBeNull();
    });

    it('kolom lain yang sedang diurutkan → kolom baru mulai dari asc', () => {
        expect(
            nextSort({ column: 'status', direction: 'desc' }, 'name'),
        ).toEqual({ column: 'name', direction: 'asc' });
    });
});

describe('sortQuery', () => {
    it('mengisi sort dan direction, membuang page daftar ini, membawa filter lain', () => {
        const query = {
            date: '2026-11-20',
            doctor_id: '3',
            q: 'siti',
            page: '4',
        };

        expect(
            sortQuery(query, DEFAULT_QUERY_KEYS, {
                column: 'name',
                direction: 'asc',
            }),
        ).toEqual({
            date: '2026-11-20',
            doctor_id: '3',
            q: 'siti',
            sort: 'name',
            direction: 'asc',
        });
    });

    it('sort null menghapus sort dan direction (kembali ke bawaan)', () => {
        const query = { q: 'siti', sort: 'name', direction: 'desc', page: '2' };

        expect(sortQuery(query, DEFAULT_QUERY_KEYS, null)).toEqual({
            q: 'siti',
        });
    });

    it('kunci daftar lain tidak disentuh', () => {
        const query = {
            q: 'a',
            assistants_page: '3',
            invites_page: '2',
            invites_sort: 'name',
            invites_direction: 'desc',
        };

        expect(
            sortQuery(query, ASSISTANT_KEYS, {
                column: 'branch',
                direction: 'asc',
            }),
        ).toEqual({
            q: 'a',
            invites_page: '2',
            invites_sort: 'name',
            invites_direction: 'desc',
            assistants_sort: 'branch',
            assistants_direction: 'asc',
        });
    });
});

describe('searchQuery', () => {
    it('membuang q dan semua kunci halaman yang disebut, membawa sisanya (urut ikut terbawa)', () => {
        const query = {
            q: 'lama',
            date: '2026-11-20',
            sort: 'name',
            direction: 'asc',
            assistants_page: '2',
            invites_page: '3',
            invites_sort: 'name',
        };

        expect(searchQuery(query, ['assistants_page', 'invites_page'])).toEqual(
            {
                date: '2026-11-20',
                sort: 'name',
                direction: 'asc',
                invites_sort: 'name',
            },
        );
    });
});
