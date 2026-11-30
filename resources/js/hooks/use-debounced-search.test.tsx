import { act, cleanup, renderHook } from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { LIST_SEARCH_DEBOUNCE_MS } from '@/components/list-search';
import { useDebouncedSearch } from '@/hooks/use-debounced-search';
import type { DebouncedVisitOptions } from '@/hooks/use-debounced-search';

vi.mock('@inertiajs/react', () => ({ router: { get: vi.fn() } }));

type Visit = (keyword: string, options: DebouncedVisitOptions) => void;

function setup(
    options: { value?: string | null; minLength?: number; visit?: Visit } = {},
) {
    const visit = vi.fn<Visit>(options.visit);
    const hook = renderHook(
        (props: { value: string | null }) =>
            useDebouncedSearch({
                value: props.value,
                minLength: options.minLength,
                visit,
            }),
        { initialProps: { value: options.value ?? null } },
    );

    return { visit, ...hook };
}

/** Event Inertia yang dikirim ke `document` (`inertia:before` / `inertia:finish`). */
function inertiaEvent(
    name: 'before' | 'finish',
    visit: {
        id: string;
        method?: string;
        async?: boolean;
        preserveState?: unknown;
    },
) {
    act(() => {
        document.dispatchEvent(
            new CustomEvent(`inertia:${name}`, {
                detail: { visit: { method: 'get', ...visit } },
            }),
        );
    });
}

beforeEach(() => {
    vi.useFakeTimers();
});

afterEach(() => {
    cleanup();
    vi.useRealTimers();
});

function wait(ms: number) {
    act(() => {
        vi.advanceTimersByTime(ms);
    });
}

// Harapan: D-287 (1): kata cari dikirim 300 ms (`LIST_SEARCH_DEBOUNCE_MS`) setelah berhenti mengetik; Enter mengirim langsung;
// kata yang sama dengan yang berlaku atau sedang diminta tidak dikirim ulang; kata kosong dikirim (kembali ke daftar penuh);
// kunjungan memakai `preserveState`, `preserveScroll`, dan `replace: true`.
describe('useDebouncedSearch kirim otomatis (D-287 (1))', () => {
    it('konstanta jeda = 300 ms', () => {
        expect(LIST_SEARCH_DEBOUNCE_MS).toBe(300);
    });

    it('mengirim 300 ms setelah berhenti mengetik, bukan sebelumnya; kata dipangkas', () => {
        const { visit, result } = setup();

        act(() => result.current.change('  siti '));

        expect(result.current.query).toBe('  siti ');

        wait(299);
        expect(visit).not.toHaveBeenCalled();

        wait(1);
        expect(visit).toHaveBeenCalledTimes(1);
        expect(visit).toHaveBeenCalledWith(
            'siti',
            expect.objectContaining({
                preserveState: true,
                preserveScroll: true,
                replace: true,
            }),
        );
    });

    it('mengetik lagi di dalam jeda mengulang hitungan: hanya kata terakhir yang dikirim, sekali', () => {
        const { visit, result } = setup();

        act(() => result.current.change('s'));
        wait(200);
        act(() => result.current.change('si'));
        wait(200);

        expect(visit).not.toHaveBeenCalled();

        wait(100);

        expect(visit).toHaveBeenCalledTimes(1);
        expect(visit).toHaveBeenCalledWith('si', expect.anything());
    });

    it('Enter (submit) mengirim langsung tanpa menunggu jeda dan tidak mengirim lagi sesudahnya', () => {
        const { visit, result } = setup();

        act(() => result.current.change('siti'));
        act(() => result.current.submit());

        expect(visit).toHaveBeenCalledTimes(1);
        expect(visit).toHaveBeenCalledWith('siti', expect.anything());

        wait(LIST_SEARCH_DEBOUNCE_MS * 2);

        expect(visit).toHaveBeenCalledTimes(1);
    });

    it('kata yang sama dengan kata yang berlaku (value) tidak dikirim', () => {
        const { visit, result } = setup({ value: 'siti' });

        act(() => result.current.change('siti '));
        wait(LIST_SEARCH_DEBOUNCE_MS);
        act(() => result.current.submit());

        expect(visit).not.toHaveBeenCalled();
    });

    it('kata yang sama dengan yang sedang diminta tidak dikirim ulang', () => {
        const { visit, result } = setup({
            visit: (_, options) => options.onStart?.({} as never),
        });

        act(() => result.current.change('budi'));
        wait(LIST_SEARCH_DEBOUNCE_MS);
        expect(visit).toHaveBeenCalledTimes(1);

        act(() => result.current.submit());
        act(() => result.current.change('budi'));
        wait(LIST_SEARCH_DEBOUNCE_MS);

        expect(visit).toHaveBeenCalledTimes(1);
    });

    it('kata kosong dikirim sebagai "" (kembali ke daftar penuh); hanya spasi dianggap kosong', () => {
        const { visit, result } = setup({ value: 'siti' });

        act(() => result.current.change('   '));
        wait(LIST_SEARCH_DEBOUNCE_MS);

        expect(visit).toHaveBeenCalledTimes(1);
        expect(visit).toHaveBeenCalledWith('', expect.anything());
    });

    it('kata kosong tidak dikirim bila memang belum ada kata cari yang berlaku', () => {
        const { visit, result } = setup({ value: null });

        act(() => result.current.change(' '));
        wait(LIST_SEARCH_DEBOUNCE_MS);

        expect(visit).not.toHaveBeenCalled();
    });

    it('indikator memuat (processing) menyala saat kunjungan mulai dan mati saat selesai', () => {
        let finish: () => void = () => undefined;
        const { result } = setup({
            visit: (_, options) => {
                options.onStart?.({} as never);
                finish = () => options.onFinish?.({} as never);
            },
        });

        expect(result.current.processing).toBe(false);

        act(() => result.current.submit());
        act(() => result.current.change('siti'));
        act(() => result.current.submit());

        expect(result.current.processing).toBe(true);

        act(() => finish());

        expect(result.current.processing).toBe(false);
    });
});

// Harapan: D-287 (2): halaman pasien, riwayat, dan kontrol minimal 2 huruf (`PATIENT_LIST_SEARCH_MIN_LENGTH`): kata cari tidak
// kosong yang lebih pendek tidak dikirim; kata kosong tetap dikirim.
describe('useDebouncedSearch minLength (D-287 (2))', () => {
    it('1 huruf tidak dikirim (otomatis maupun Enter); 2 huruf dikirim', () => {
        const { visit, result } = setup({ minLength: 2 });

        act(() => result.current.change('s'));
        wait(LIST_SEARCH_DEBOUNCE_MS);
        act(() => result.current.submit());

        expect(visit).not.toHaveBeenCalled();

        act(() => result.current.change('si'));
        wait(LIST_SEARCH_DEBOUNCE_MS);

        expect(visit).toHaveBeenCalledTimes(1);
        expect(visit).toHaveBeenCalledWith('si', expect.anything());
    });

    it('kata kosong tetap dikirim walau di bawah minLength', () => {
        const { visit, result } = setup({ value: 'siti', minLength: 2 });

        act(() => result.current.change(''));
        wait(LIST_SEARCH_DEBOUNCE_MS);

        expect(visit).toHaveBeenCalledWith('', expect.anything());
    });
});

// Harapan: D-287 (4) (perbaikan balapan cari + filter): bila filter berubah (kunjungan GET lain yang menjaga keadaan halaman)
// saat jeda cari berjalan, jeda dibatalkan supaya kiriman cari tidak membawa filter lama; setelah kunjungan filter selesai,
// kata cari terkini dikirim sekali lagi dengan filter baru.
describe('useDebouncedSearch balapan cari + filter (D-287 (4))', () => {
    it('filter berganti dalam jeda: jeda dibatalkan, kata cari tidak dikirim dengan filter lama', () => {
        const { visit, result } = setup();

        act(() => result.current.change('siti'));
        wait(100);
        inertiaEvent('before', { id: 'filter-1', preserveState: true });
        wait(LIST_SEARCH_DEBOUNCE_MS * 2);

        expect(visit).not.toHaveBeenCalled();
    });

    it('setelah kunjungan filter selesai, kata cari terkini dikirim sekali lagi, tepat satu kali', () => {
        const { visit, result } = setup();

        act(() => result.current.change('sit'));
        wait(100);
        act(() => result.current.change('siti'));
        inertiaEvent('before', { id: 'filter-1', preserveState: true });

        expect(visit).not.toHaveBeenCalled();

        inertiaEvent('finish', { id: 'filter-1' });

        expect(visit).toHaveBeenCalledTimes(1);
        expect(visit).toHaveBeenCalledWith(
            'siti',
            expect.objectContaining({ replace: true, preserveState: true }),
        );

        wait(LIST_SEARCH_DEBOUNCE_MS * 2);
        inertiaEvent('finish', { id: 'filter-1' });

        expect(visit).toHaveBeenCalledTimes(1);
    });

    it('kiriman cari yang sedang berjalan (belum selesai) juga dibatalkan lalu dikirim ulang setelah filter selesai', () => {
        const { visit, result } = setup({
            visit: (_, options) => options.onStart?.({} as never),
        });

        act(() => result.current.change('siti'));
        wait(LIST_SEARCH_DEBOUNCE_MS);
        expect(visit).toHaveBeenCalledTimes(1);
        expect(result.current.processing).toBe(true);

        inertiaEvent('before', { id: 'filter-1', preserveState: true });

        expect(result.current.processing).toBe(false);

        inertiaEvent('finish', { id: 'filter-1' });

        expect(visit).toHaveBeenCalledTimes(2);
        expect(visit).toHaveBeenLastCalledWith('siti', expect.anything());
    });

    it('kunjungan selain GET yang menjaga keadaan halaman (POST, async, tanpa preserveState) tidak membatalkan jeda', () => {
        const { visit, result } = setup();

        act(() => result.current.change('siti'));
        inertiaEvent('before', {
            id: 'post-1',
            method: 'post',
            preserveState: true,
        });
        inertiaEvent('before', {
            id: 'async-1',
            async: true,
            preserveState: true,
        });
        inertiaEvent('before', { id: 'nav-1', preserveState: false });
        wait(LIST_SEARCH_DEBOUNCE_MS);

        expect(visit).toHaveBeenCalledTimes(1);
        expect(visit).toHaveBeenCalledWith('siti', expect.anything());
    });

    it('tanpa kata cari yang belum terkirim, kunjungan filter diabaikan (tidak ada kiriman ulang)', () => {
        const { visit } = setup();

        inertiaEvent('before', { id: 'filter-1', preserveState: true });
        inertiaEvent('finish', { id: 'filter-1' });

        expect(visit).not.toHaveBeenCalled();
    });

    it('kunjungan milik hook sendiri tidak dikira kunjungan filter', () => {
        const { visit, result } = setup({
            visit: (_, options) => {
                inertiaEvent('before', { id: 'own', preserveState: true });
                options.onStart?.({} as never);
            },
        });

        act(() => result.current.change('siti'));
        wait(LIST_SEARCH_DEBOUNCE_MS);
        inertiaEvent('finish', { id: 'own' });
        wait(LIST_SEARCH_DEBOUNCE_MS);

        expect(visit).toHaveBeenCalledTimes(1);
        expect(result.current.processing).toBe(true);
    });

    it('hanya selesainya kunjungan filter yang ditunggu yang memicu kirim ulang', () => {
        const { visit, result } = setup();

        act(() => result.current.change('siti'));
        inertiaEvent('before', { id: 'filter-1', preserveState: true });
        inertiaEvent('finish', { id: 'kunjungan-lain' });

        expect(visit).not.toHaveBeenCalled();

        inertiaEvent('finish', { id: 'filter-1' });

        expect(visit).toHaveBeenCalledTimes(1);
    });

    it('kiriman ulang memakai kata yang berlaku terbaru dari props, bukan tangkapan lama', () => {
        const { visit, result, rerender } = setup({ value: null });

        act(() => result.current.change('siti'));
        inertiaEvent('before', { id: 'filter-1', preserveState: true });
        // Halaman dirender ulang dengan kata cari yang kebetulan sudah sama dengan yang diketik.
        rerender({ value: 'siti' });
        inertiaEvent('finish', { id: 'filter-1' });

        expect(visit).not.toHaveBeenCalled();
    });

    it('listener event dilepas saat komponen dilepas', () => {
        const remove = vi.spyOn(document, 'removeEventListener');
        const { unmount } = setup();

        unmount();

        expect(remove).toHaveBeenCalledWith(
            'inertia:before',
            expect.any(Function),
        );
        expect(remove).toHaveBeenCalledWith(
            'inertia:finish',
            expect.any(Function),
        );
    });
});
