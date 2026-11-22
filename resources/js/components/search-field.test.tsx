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
    LIST_SEARCH_MAX_LENGTH,
    PATIENT_LIST_SEARCH_MAX_LENGTH,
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

// Harapan: D-255 (kolom cari `q`, tanpa debounce: kirim saat submit/Enter seperti `staff/patients/index` D-133 butir 2 dan
// `UserFilters`), jawaban orchestrator Q1/Q2 (q tetap, maxLength lewat prop, galat server lewat prop `error` dengan
// aria-invalid/aria-describedby/fokus, tanpa tombol hapus), design/04 §2.1 (label di atas field), design/07 §5.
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

    it('tombol "Cari" bertipe submit; tidak ada tombol hapus', () => {
        renderField();

        expect(
            screen.getByRole('button', { name: 'Cari' }).getAttribute('type'),
        ).toBe('submit');
        expect(screen.getAllByRole('button')).toHaveLength(1);
    });
});

describe('SearchField kirim saat submit', () => {
    it('submit mengirim ?q= ke url dengan state dipertahankan', () => {
        renderField();
        fireEvent.change(screen.getByLabelText('Cari pasien'), {
            target: { value: 'siti' },
        });
        fireEvent.submit(screen.getByRole('search'));

        expect(get).toHaveBeenCalledTimes(1);
        expect(get.mock.calls[0][0]).toBe('/staff/patients');
        expect(get.mock.calls[0][1]).toEqual({ q: 'siti' });
        expect(get.mock.calls[0][2]).toMatchObject({ preserveState: true });
    });

    it('mengetik saja tidak mengirim apa pun (tanpa debounce)', () => {
        renderField();
        fireEvent.change(screen.getByLabelText('Cari pasien'), {
            target: { value: 'siti' },
        });

        expect(get).not.toHaveBeenCalled();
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

    it('saat memuat tombol nonaktif; selesai kembali aktif', () => {
        renderField();
        fireEvent.submit(screen.getByRole('search'));
        const options = get.mock.calls[0][2];

        act(() => {
            options.onStart();
        });
        expect(
            (screen.getByRole('button', { name: /Cari/ }) as HTMLButtonElement)
                .disabled,
        ).toBe(true);
    });
});

describe('SearchField galat dari server (design/04 §2.1)', () => {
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
