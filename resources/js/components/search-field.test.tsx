import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import {
    LIST_SEARCH_DEBOUNCE_MS,
    LIST_SEARCH_MAX_LENGTH,
    PATIENT_LIST_SEARCH_MAX_LENGTH,
    PATIENT_LIST_SEARCH_MIN_LENGTH,
} from '@/components/list-search';
import { SearchField } from '@/components/search-field';

const { get } = vi.hoisted(() => ({ get: vi.fn() }));

vi.mock('@inertiajs/react', () => ({ router: { get } }));

beforeEach(() => {
    get.mockReset();
});

afterEach(() => {
    cleanup();
});

// Harapan: D-255 (kolom cari `q`), jawaban orchestrator Q1/Q2 (q tetap, maxLength lewat prop, galat server lewat prop
// `error` dengan aria-invalid/aria-describedby/fokus, tanpa tombol hapus), design/04-components/01-buttons-forms.md §8, design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis.
// D-287 (cari otomatis 300 ms setelah berhenti mengetik, Enter mengirim langsung, tanpa tombol "Cari", `replace: true`,
// `minLength` halaman pasien, label `sr-only`, spinner "Memuat hasil" di dalam kolom), design/04-components/04-data-table.md §Bar atas, pencarian, dan Reset, design/05-ux-writing.md §5.
function renderField(props: Partial<Parameters<typeof SearchField>[0]> = {}) {
    return render(
        <SearchField
            id="patient-search"
            label="Cari pasien"
            placeholder="Nama, nomor HP, No. RM, atau NIK"
            url="/staff/patients"
            value={null}
            {...props}
        />,
    );
}

describe('SearchField tampil', () => {
    it('label terhubung ke kolom cari di dalam form role="search"', () => {
        renderField();

        expect(screen.getByRole('search')).toBeTruthy();
        expect(screen.getByLabelText('Cari pasien')).toBeTruthy();
    });

    it('nilai awal dari `value` (q yang sedang berlaku) dan placeholder dari prop', () => {
        renderField({ value: 'siti' });
        const input = screen.getByLabelText('Cari pasien') as HTMLInputElement;

        expect(input.value).toBe('siti');
        expect(input.placeholder).toBe('Nama, nomor HP, No. RM, atau NIK');
    });

    it('value null = kolom kosong', () => {
        renderField();

        expect(
            (screen.getByLabelText('Cari pasien') as HTMLInputElement).value,
        ).toBe('');
    });

    it('maxLength diteruskan ke kolom', () => {
        renderField({ maxLength: 150 });

        expect(
            (screen.getByLabelText('Cari pasien') as HTMLInputElement)
                .maxLength,
        ).toBe(150);
    });

    it('maxLength bawaan 100 (batas daftar admin dan operasional) bila prop tidak diberikan', () => {
        renderField();

        expect(
            (screen.getByLabelText('Cari pasien') as HTMLInputElement)
                .maxLength,
        ).toBe(100);
        expect(LIST_SEARCH_MAX_LENGTH).toBe(100);
    });

    it('batas kolom cari pasien, riwayat, dan kontrol 150, satu konstanta bersama', () => {
        expect(PATIENT_LIST_SEARCH_MAX_LENGTH).toBe(150);

        renderField({ maxLength: PATIENT_LIST_SEARCH_MAX_LENGTH });

        expect(
            (screen.getByLabelText('Cari pasien') as HTMLInputElement)
                .maxLength,
        ).toBe(150);
    });

    it('D-287: tanpa tombol "Cari" dan tanpa tombol hapus (hanya kolom cari); label tetap ada tetapi sr-only', () => {
        renderField();

        expect(screen.queryByRole('button')).toBeNull();
        expect(screen.getByLabelText('Cari pasien').getAttribute('type')).toBe(
            'search',
        );
        expect(
            document.querySelector('label[for="patient-search"]')?.className,
        ).toContain('sr-only');
    });

    it('D-287: tombol "Cari" tidak ada walau ada kata cari yang berlaku', () => {
        renderField({ value: 'siti' });

        expect(screen.queryByRole('button', { name: /Cari/ })).toBeNull();
    });
});

describe('SearchField kirim saat Enter (submit langsung)', () => {
    it('D-287: Enter (submit) mengirim ?q= ke url langsung, state dan gulir dipertahankan, `replace: true`', () => {
        renderField();
        fireEvent.change(screen.getByLabelText('Cari pasien'), {
            target: { value: 'siti' },
        });
        fireEvent.submit(screen.getByRole('search'));

        expect(get).toHaveBeenCalledTimes(1);
        expect(get.mock.calls[0][0]).toBe('/staff/patients');
        expect(get.mock.calls[0][1]).toEqual({ q: 'siti' });
        expect(get.mock.calls[0][2]).toMatchObject({
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    });

    it('filter lain (`params`) dipertahankan dan halaman tidak ikut (kembali ke halaman 1)', () => {
        renderField({ params: { role: 'doctor', page: 3 } });
        fireEvent.change(screen.getByLabelText('Cari pasien'), {
            target: { value: ' Budi ' },
        });
        fireEvent.submit(screen.getByRole('search'));

        expect(get.mock.calls[0][1]).toEqual({ role: 'doctor', q: 'Budi' });
    });

    it('kata kunci kosong/spasi: `q` dibuang dari query (kembali ke daftar penuh)', () => {
        renderField({ value: 'siti', params: { role: 'doctor' } });
        fireEvent.change(screen.getByLabelText('Cari pasien'), {
            target: { value: '   ' },
        });
        fireEvent.submit(screen.getByRole('search'));

        expect(get.mock.calls[0][1]).toEqual({ role: 'doctor' });
    });

    it('D-287: saat memuat ikon cari berganti spinner "Memuat hasil" di dalam kolom; selesai kembali ikon', () => {
        renderField();
        expect(screen.queryByLabelText('Memuat hasil')).toBeNull();
        fireEvent.change(screen.getByLabelText('Cari pasien'), {
            target: { value: 'siti' },
        });
        fireEvent.submit(screen.getByRole('search'));
        const options = get.mock.calls[0][2];

        act(() => {
            options.onStart();
        });
        expect(screen.getByLabelText('Memuat hasil')).toBeTruthy();

        act(() => {
            options.onFinish();
        });
        expect(screen.queryByLabelText('Memuat hasil')).toBeNull();
    });
});

describe('SearchField cari otomatis (D-287)', () => {
    beforeEach(() => {
        vi.useFakeTimers();
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    function type(text: string): void {
        fireEvent.change(screen.getByLabelText('Cari pasien'), {
            target: { value: text },
        });
    }

    function wait(ms: number): void {
        act(() => {
            vi.advanceTimersByTime(ms);
        });
    }

    it('D-287: jeda 300 ms (LIST_SEARCH_DEBOUNCE_MS): belum terkirim sebelum jeda, terkirim sekali sesudahnya', () => {
        expect(LIST_SEARCH_DEBOUNCE_MS).toBe(300);
        renderField();

        type('siti');
        wait(LIST_SEARCH_DEBOUNCE_MS - 1);
        expect(get).not.toHaveBeenCalled();

        wait(1);
        expect(get).toHaveBeenCalledTimes(1);
        expect(get.mock.calls[0][0]).toBe('/staff/patients');
        expect(get.mock.calls[0][1]).toEqual({ q: 'siti' });
        expect(get.mock.calls[0][2]).toMatchObject({
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    });

    it('D-287: mengetik lagi dalam jeda mengulang hitungan; hanya kata terakhir yang terkirim', () => {
        renderField();

        type('si');
        wait(200);
        type('siti');
        wait(200);
        expect(get).not.toHaveBeenCalled();

        wait(100);
        expect(get).toHaveBeenCalledTimes(1);
        expect(get.mock.calls[0][1]).toEqual({ q: 'siti' });
    });

    it('D-287: Enter mengirim langsung tanpa menunggu jeda, dan jeda yang tersisa dibatalkan (tidak terkirim dua kali)', () => {
        renderField();

        type('siti');
        fireEvent.submit(screen.getByRole('search'));
        expect(get).toHaveBeenCalledTimes(1);

        wait(LIST_SEARCH_DEBOUNCE_MS * 2);
        expect(get).toHaveBeenCalledTimes(1);
    });

    it('D-287: kata yang sama dengan yang sedang berlaku (`value`) tidak dikirim ulang', () => {
        renderField({ value: 'siti' });

        type('siti');
        wait(LIST_SEARCH_DEBOUNCE_MS);
        fireEvent.submit(screen.getByRole('search'));

        expect(get).not.toHaveBeenCalled();
    });

    it('D-287: filter lain (`params`) dipertahankan, `page` dibuang, kata dipangkas', () => {
        renderField({ params: { role: 'doctor', page: 3 } });

        type(' Budi ');
        wait(LIST_SEARCH_DEBOUNCE_MS);

        expect(get.mock.calls[0][1]).toEqual({ role: 'doctor', q: 'Budi' });
    });

    it('D-287: kata kosong/spasi dikirim sebagai kosong: `q` dibuang dari query (kembali ke daftar penuh)', () => {
        renderField({ value: 'siti', params: { role: 'doctor' } });

        type('   ');
        wait(LIST_SEARCH_DEBOUNCE_MS);

        expect(get.mock.calls[0][1]).toEqual({ role: 'doctor' });
    });

    it('D-287: `name` mengganti kunci query (audit log memakai `causer`)', () => {
        renderField({ name: 'causer' });

        type('budi');
        wait(LIST_SEARCH_DEBOUNCE_MS);

        expect(get.mock.calls[0][1]).toEqual({ causer: 'budi' });
    });

    it('D-287 (2): `minLength` 2 (halaman pasien): 1 huruf tidak dikirim, 2 huruf dikirim; kosong tetap dikirim', () => {
        expect(PATIENT_LIST_SEARCH_MIN_LENGTH).toBe(2);
        renderField({
            minLength: PATIENT_LIST_SEARCH_MIN_LENGTH,
            value: 'siti',
        });

        type('s');
        wait(LIST_SEARCH_DEBOUNCE_MS);
        fireEvent.submit(screen.getByRole('search'));
        expect(get).not.toHaveBeenCalled();

        type('si');
        wait(LIST_SEARCH_DEBOUNCE_MS);
        expect(get).toHaveBeenCalledTimes(1);
        expect(get.mock.calls[0][1]).toEqual({ q: 'si' });

        type('');
        wait(LIST_SEARCH_DEBOUNCE_MS);
        expect(get).toHaveBeenCalledTimes(2);
        expect(get.mock.calls[1][1]).toEqual({});
    });
});

describe('SearchField galat dari server (design/04-components/01-buttons-forms.md §8)', () => {
    it('menampilkan pesan, menandai aria-invalid, menautkan aria-describedby, dan memindah fokus', () => {
        renderField({ error: 'Ketik minimal 2 huruf.' });
        const input = screen.getByLabelText('Cari pasien');
        const message = screen.getByText('Ketik minimal 2 huruf.');

        expect(input.getAttribute('aria-invalid')).toBe('true');
        expect(input.getAttribute('aria-describedby')).toBe(
            message.closest('p')?.id,
        );
        expect(document.activeElement).toBe(input);
    });

    it('tanpa galat: tanpa aria-invalid dan aria-describedby', () => {
        renderField();
        const input = screen.getByLabelText('Cari pasien');

        expect(input.getAttribute('aria-invalid')).toBeNull();
        expect(input.getAttribute('aria-describedby')).toBeNull();
    });
});
