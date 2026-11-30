import { describe, expect, it } from 'vite-plus/test';

import {
    DEFAULT_QUERY_KEYS,
    filterQuery,
    nextSort,
    paginationQuery,
    parseQuery,
    perPageKey,
    readSort,
    resetQuery,
    searchQuery,
    sortQuery,
} from '@/components/data-table/data-table-query';

// Harapan: D-265 (urut kolom di server lewat query string; siklus asc → desc → bawaan; page kembali ke 1; filter lain
// terbawa; kunci per daftar agar halaman multi-daftar tidak bentrok) dan jawaban orchestrator Q3 (state dibaca dari URL).
// D-286 (kunci `perPage` = `per_page`; mengganti jumlah baris kembali ke halaman 1; halaman 1 dan jumlah baris bawaan
// tidak ditulis ke URL), D-291 (filter berlabel dan "Reset" bar atas: `filterQuery`, `resetQuery`).
const ASSISTANT_KEYS = {
    page: 'assistants_page',
    sort: 'assistants_sort',
    direction: 'assistants_direction',
};

describe('kunci query bawaan', () => {
    it('D-286: page, sort, direction, dan perPage (per_page)', () => {
        expect(DEFAULT_QUERY_KEYS).toEqual({
            page: 'page',
            sort: 'sort',
            direction: 'direction',
            perPage: 'per_page',
        });
    });

    it('D-286: perPageKey memakai `perPage` daftar itu; kosong = per_page', () => {
        expect(perPageKey(ASSISTANT_KEYS)).toBe('per_page');
        expect(
            perPageKey({ ...ASSISTANT_KEYS, perPage: 'assistants_per_page' }),
        ).toBe('assistants_per_page');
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

describe('paginationQuery (D-286)', () => {
    const current = { pageSize: 10 };

    it('halaman 3 ditulis sebagai page=3 (pageIndex mulai 0); filter, cari, dan urut terbawa', () => {
        expect(
            paginationQuery(
                { q: 'siti', sort: 'name', direction: 'desc', role: 'doctor' },
                DEFAULT_QUERY_KEYS,
                { pageIndex: 2, pageSize: 10 },
                current,
                10,
            ),
        ).toEqual({
            q: 'siti',
            sort: 'name',
            direction: 'desc',
            role: 'doctor',
            page: '3',
        });
    });

    it('halaman 1 dan jumlah baris bawaan tidak ditulis ke URL', () => {
        expect(
            paginationQuery(
                { page: '4', per_page: '25', q: 'a' },
                DEFAULT_QUERY_KEYS,
                { pageIndex: 0, pageSize: 10 },
                { pageSize: 25 },
                10,
            ),
        ).toEqual({ q: 'a' });
    });

    it('mengganti jumlah baris menulis per_page dan kembali ke halaman 1', () => {
        expect(
            paginationQuery(
                { page: '4', q: 'a' },
                DEFAULT_QUERY_KEYS,
                { pageIndex: 3, pageSize: 25 },
                current,
                10,
            ),
        ).toEqual({ q: 'a', per_page: '25' });
    });

    it('pindah halaman tidak mengubah per_page yang berlaku', () => {
        expect(
            paginationQuery(
                { per_page: '25' },
                DEFAULT_QUERY_KEYS,
                { pageIndex: 1, pageSize: 25 },
                { pageSize: 25 },
                10,
            ),
        ).toEqual({ per_page: '25', page: '2' });
    });

    it('kunci per daftar: hanya kunci daftar itu yang diganti, daftar lain tidak disentuh', () => {
        const keys = {
            page: 'schedules_page',
            sort: 'schedules_sort',
            direction: 'schedules_direction',
            perPage: 'schedules_per_page',
        };

        expect(
            paginationQuery(
                { schedules_page: '2', exceptions_page: '5', page: '7' },
                keys,
                { pageIndex: 2, pageSize: 10 },
                current,
                10,
            ),
        ).toEqual({ exceptions_page: '5', page: '7', schedules_page: '3' });
    });
});

describe('filterQuery (D-291)', () => {
    it('mengganti filter, membuang kunci halaman semua daftar, membawa q, urut, dan jumlah baris', () => {
        expect(
            filterQuery(
                {
                    role: 'doctor',
                    page: '3',
                    q: 'a',
                    sort: 'name',
                    per_page: '25',
                },
                ['page'],
                'role',
                'admin',
            ),
        ).toEqual({ q: 'a', sort: 'name', per_page: '25', role: 'admin' });
    });

    it('nilai null membuang filter ("Semua" tidak ditulis ke URL)', () => {
        expect(
            filterQuery({ role: 'doctor', page: '3' }, ['page'], 'role', null),
        ).toEqual({});
    });
});

describe('resetQuery (D-291)', () => {
    it('membuang kata cari, filter, dan kunci halaman; urut dan per_page terbawa', () => {
        expect(
            resetQuery(
                {
                    q: 'a',
                    role: 'doctor',
                    page: '3',
                    sort: 'name',
                    direction: 'desc',
                    per_page: '25',
                },
                ['q', 'role', 'page'],
            ),
        ).toEqual({ sort: 'name', direction: 'desc', per_page: '25' });
    });
});
