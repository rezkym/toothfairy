import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import {
    firstErrors,
    postJson,
    SESSION_EXPIRED,
    sessionExpired,
    xsrfToken,
} from '@/lib/json-post';

const mocks = vi.hoisted(() => ({
    reload: vi.fn(),
    error: vi.fn(),
}));

vi.mock('@inertiajs/react', () => ({ router: { reload: mocks.reload } }));
vi.mock('sonner', () => ({ toast: { error: mocks.error } }));

// Harapan dari kontrak POST JSON 05-code-style-react.md §4.6 (D-83: header X-XSRF-TOKEN = cookie XSRF-TOKEN yang di-decode,
// tanpa X-Inertia, no-store) dan teks galat sesi D-84; dipakai bersama dialog undangan, dialog reset manual (D-205), dan dua alur kalender asisten (walk-in dan pindah jadwal).
const fetchMock = vi.fn();

beforeEach(() => {
    vi.stubGlobal('fetch', fetchMock);
});

afterEach(() => {
    vi.unstubAllGlobals();
    fetchMock.mockReset();
    mocks.reload.mockReset();
    mocks.error.mockReset();
    document.cookie =
        'XSRF-TOKEN=; path=/; expires=Thu, 01 Jan 1970 00:00:00 GMT';
});

describe('xsrfToken', () => {
    it('mengembalikan nilai cookie XSRF-TOKEN yang di-decode, atau null bila tidak ada', () => {
        expect(xsrfToken()).toBeNull();

        document.cookie = 'XSRF-TOKEN=abc%3D%3D; path=/';

        expect(xsrfToken()).toBe('abc==');
    });
});

describe('postJson', () => {
    it('POST asal yang sama, JSON, no-store, dengan X-XSRF-TOKEN dan tanpa X-Inertia', async () => {
        const response = { status: 201 };
        fetchMock.mockResolvedValueOnce(response);

        await expect(postJson('/x', { a: 1 }, 'tok')).resolves.toBe(response);

        const [url, init] = fetchMock.mock.calls[0];
        expect(url).toBe('/x');
        expect(init).toMatchObject({
            method: 'POST',
            credentials: 'same-origin',
            cache: 'no-store',
            body: JSON.stringify({ a: 1 }),
        });
        expect(init.headers).toEqual({
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-XSRF-TOKEN': 'tok',
        });
    });
});

describe('firstErrors', () => {
    it('mengambil pesan pertama tiap field dari respons 422 Laravel', () => {
        expect(
            firstErrors({ errors: { reason: ['A', 'B'], account: ['C'] } }),
        ).toEqual({ reason: 'A', account: 'C' });
        expect(firstErrors(null)).toEqual({});
    });
});

describe('sessionExpired', () => {
    it('menampilkan toast error tetap tampil lalu memuat ulang halaman (05-code-style-react.md §4.6, D-84)', () => {
        sessionExpired();

        expect(SESSION_EXPIRED).toBe(
            'Sesi Anda berakhir. Halaman dimuat ulang, silakan coba lagi.',
        );
        expect(mocks.error).toHaveBeenCalledWith(SESSION_EXPIRED, {
            duration: Infinity,
        });
        expect(mocks.reload).toHaveBeenCalledOnce();
    });
});
