import {
    cleanup,
    fireEvent,
    render,
    screen,
    waitFor,
} from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { WalkInPatientField } from '@/components/booking/walk-in-patient-field';
import { stubMatchMedia } from '@/test-support/hooks/stub-match-media';
import type {
    WalkInNewPatient,
    WalkInPatient,
    WalkInPatientMode,
} from '@/components/booking/walk-in-patient-field';

vi.mock('@inertiajs/react', () => ({
    // Zona klinik untuk "hari ini" di isian Tanggal lahir (PK-65b); Makassar sudah Jumat 18 Desember saat Jakarta masih Kamis 17.
    usePage: () => ({ props: { clinicTimezone: 'Asia/Makassar' } }),
}));

// Harapan dari domains/04-booking/ui.md §2.6 (petugas: kolom cari + hasil baris + "Pasien baru": akun sementara / tanpa
// akun / tambah ke akun keluarga), kontrak JSON pencarian D-128 (domains/04-booking/backend.md §5: q min 2, `{data: [...]}`,
// whitelist identitas), teks D-129 butir 2b/2c/2d.
const SITI: WalkInPatient = {
    id: 7,
    name: 'Siti Aminah',
    medical_record_number: 'RM-2026-00012',
    phone: '6281234567890',
    account_user_id: null,
    relationship_to_account: null,
    relationship_label: null,
    account_name: null,
    account_phone: null,
};

const DODI: WalkInPatient = {
    id: 8,
    name: 'Dodi Aminah',
    medical_record_number: 'RM-2026-00013',
    phone: null,
    account_user_id: 3,
    relationship_to_account: 'child',
    relationship_label: 'Anak',
    account_name: 'Hendra Gunawan',
    account_phone: '6281311112222',
};

const EMPTY_NEW: WalkInNewPatient = {
    name: '',
    phone: '',
    account_user_id: null,
    relationship_to_account: 'other',
    nik: '',
    birth_date: '',
};

const RELATIONSHIPS = [
    { value: 'child', label: 'Anak' },
    { value: 'spouse', label: 'Pasangan' },
    { value: 'parent', label: 'Orang tua' },
    { value: 'other', label: 'Lainnya' },
];

const fetchMock = vi.fn();

beforeEach(() => {
    vi.stubGlobal('fetch', fetchMock);
    stubMatchMedia();
    // 2026-12-17 20:00 UTC = Jumat 18 Desember 2026 04.00 WITA.
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(new Date('2026-12-17T20:00:00Z'));
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe(): void {}
            unobserve(): void {}
            disconnect(): void {}
        },
    );
});

afterEach(() => {
    vi.useRealTimers();
    cleanup();
    fetchMock.mockReset();
    vi.unstubAllGlobals();
});

function respond(data: unknown[]): void {
    fetchMock.mockResolvedValueOnce({
        ok: true,
        json: async () => ({ data }),
    });
}

function renderField(
    overrides: Partial<{
        selectedPatient: WalkInPatient | null;
        mode: WalkInPatientMode;
        newPatient: WalkInNewPatient;
        errors: Record<string, string>;
        onSelectPatient: (patient: WalkInPatient) => void;
        onChangePatient: () => void;
        onModeChange: (mode: WalkInPatientMode) => void;
        onNewPatientChange: (data: Partial<WalkInNewPatient>) => void;
    }> = {},
) {
    return render(
        <WalkInPatientField
            selectedPatient={overrides.selectedPatient ?? null}
            mode={overrides.mode ?? 'existing'}
            newPatient={overrides.newPatient ?? EMPTY_NEW}
            errors={overrides.errors ?? {}}
            familyRelationships={RELATIONSHIPS}
            onSelectPatient={overrides.onSelectPatient ?? (() => {})}
            onChangePatient={overrides.onChangePatient ?? (() => {})}
            onModeChange={overrides.onModeChange ?? (() => {})}
            onNewPatientChange={overrides.onNewPatientChange ?? (() => {})}
        />,
    );
}

function search(query: string): void {
    fireEvent.change(screen.getByLabelText('Cari pasien'), {
        target: { value: query },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Cari' }));
}

describe('WalkInPatientField pencarian (domains/04-booking/ui.md §2.6, D-128, D-129)', () => {
    it('kolom "Cari pasien" berplaceholder, tombol "Cari", tombol "Pasien baru"', () => {
        renderField();

        expect(
            screen.getByLabelText('Cari pasien').getAttribute('placeholder'),
        ).toBe('Nama, nomor HP, No. RM, atau NIK');
        expect(screen.getByRole('button', { name: 'Cari' })).not.toBeNull();
        expect(
            screen.getByRole('button', { name: 'Pasien baru' }),
        ).not.toBeNull();
    });

    it('kata kunci < 2 huruf: "Ketik minimal 2 huruf." tanpa request', () => {
        renderField();
        search(' S ');

        expect(screen.getByText('Ketik minimal 2 huruf.')).not.toBeNull();
        expect(fetchMock).not.toHaveBeenCalled();
    });

    it('meminta staff.walk-in.patients dengan q sebagai JSON; baris hasil nama + No. RM + HP + akun', async () => {
        respond([SITI, DODI]);
        renderField();
        search('Aminah');

        await screen.findByText('Siti Aminah');

        const [url, init] = fetchMock.mock.calls[0];

        expect(url).toBe('/staff/walk-in/patients?q=Aminah');
        expect(init.headers.Accept).toBe('application/json');

        const rows = screen.getAllByRole('button', { name: /Aminah/ });

        // D-280 (2), design/05-ux-writing.md §15.3: nomor HP pasien terkelompok (lama: "…RM-2026-000126281234567890 · Tanpa akun"); null tetap "—".
        expect(rows.map((row) => row.textContent)).toEqual([
            'Siti AminahRM-2026-000120812 3456 7890 · Tanpa akun',
            'Dodi AminahRM-2026-00013— · Akun Hendra Gunawan (Anak)',
        ]);
    });

    it('tidak ditemukan dan gagal jaringan memakai kalimat D-129', async () => {
        respond([]);
        renderField();
        search('Zulkarnain');

        expect(
            await screen.findByText(
                'Pasien tidak ditemukan. Periksa ejaan atau daftarkan sebagai pasien baru.',
            ),
        ).not.toBeNull();

        fetchMock.mockRejectedValueOnce(new TypeError('Failed to fetch'));
        search('Zulkarnain');

        expect(
            await screen.findByText(
                'Gagal mencari pasien. Periksa koneksi lalu coba lagi.',
            ),
        ).not.toBeNull();
    });

    it('D-252: baris hasil cari memakai Button kit setinggi minimal 44px', async () => {
        respond([SITI]);
        renderField();
        search('Siti');

        const row = await screen.findByRole('button', { name: /Siti/ });

        expect(row.getAttribute('data-slot')).toBe('button');
        expect(row.className).toContain('min-h-11');
    });

    it('memilih baris memanggil onSelectPatient dengan pasien itu', async () => {
        const onSelectPatient = vi.fn();
        respond([SITI]);
        renderField({ onSelectPatient });
        search('Siti');

        fireEvent.click(await screen.findByRole('button', { name: /Siti/ }));

        expect(onSelectPatient).toHaveBeenCalledWith(SITI);
    });

    it('pasien terpilih: kartu nama + No. RM + tombol "Ganti pasien", tanpa kolom cari', () => {
        const onChangePatient = vi.fn();
        renderField({ selectedPatient: SITI, onChangePatient });

        const card = document.querySelector(
            '[data-test="walk-in-selected-patient"]',
        ) as HTMLElement;

        expect(card.textContent).toContain('Siti Aminah');
        expect(card.textContent).toContain('RM-2026-00012');
        expect(card.textContent).toContain('0812 3456 7890 · Tanpa akun');
        expect(card.textContent).not.toContain('6281234567890');
        expect(screen.queryByLabelText('Cari pasien')).toBeNull();

        fireEvent.click(screen.getByRole('button', { name: 'Ganti pasien' }));
        expect(onChangePatient).toHaveBeenCalledTimes(1);
    });
});

describe('WalkInPatientField pasien baru (domains/04-booking/spec.md §4.8, D-129 butir 2c/2d)', () => {
    it('menu "Pasien baru" berisi tiga mode berurutan; memilih memanggil onModeChange', async () => {
        const onModeChange = vi.fn();
        renderField({ onModeChange });

        fireEvent.keyDown(screen.getByRole('button', { name: 'Pasien baru' }), {
            key: 'Enter',
        });

        const items = await screen.findAllByRole('menuitem');

        expect(items.map((item) => item.textContent)).toEqual([
            'Buat akun sementara',
            'Pasien tanpa akun',
            'Tambah ke akun keluarga',
        ]);

        fireEvent.click(items[0]);
        expect(onModeChange).toHaveBeenCalledWith('temporary_account');
    });

    it.each([
        ['temporary_account', 'Buat akun sementara'],
        ['offline', 'Pasien tanpa akun'],
    ] as const)(
        'mode %s: judul, "Nama lengkap" + "Nomor HP", "Batal" kembali ke pencarian',
        (mode, title) => {
            const onModeChange = vi.fn();
            const onNewPatientChange = vi.fn();
            renderField({ mode, onModeChange, onNewPatientChange });

            expect(screen.getByText(title)).not.toBeNull();
            expect(screen.queryByLabelText('Cari pasien')).toBeNull();

            fireEvent.change(screen.getByLabelText('Nama lengkap'), {
                target: { value: 'Ahmad Fauzi' },
            });
            fireEvent.change(screen.getByLabelText('Nomor HP'), {
                target: { value: '0812' },
            });
            expect(onNewPatientChange.mock.calls).toEqual([
                [{ name: 'Ahmad Fauzi' }],
                [{ phone: '0812' }],
            ]);

            fireEvent.click(screen.getByRole('button', { name: 'Batal' }));
            expect(onModeChange).toHaveBeenCalledWith('existing');
        },
    );

    it('mode akun keluarga: cari akun (staff.walk-in.accounts), pilih → account_user_id; tanpa "Nomor HP"; hubungan dari props', async () => {
        const onNewPatientChange = vi.fn();
        respond([{ id: 3, name: 'Hendra Gunawan', phone: '6281311112222' }]);
        renderField({ mode: 'family_member', onNewPatientChange });

        const input = screen.getByLabelText('Cari akun keluarga');

        expect(input.getAttribute('placeholder')).toBe(
            'Nama atau nomor HP pemilik akun',
        );
        expect(screen.queryByLabelText('Nomor HP')).toBeNull();
        expect(screen.getByLabelText('Hubungan keluarga').textContent).toBe(
            'Lainnya',
        );

        fireEvent.change(input, { target: { value: 'Hendra' } });
        fireEvent.click(screen.getByRole('button', { name: 'Cari akun' }));

        const row = await screen.findByRole('button', { name: /Hendra/ });

        expect(fetchMock.mock.calls[0][0]).toBe(
            '/staff/walk-in/accounts?q=Hendra',
        );
        // D-278 (1), design/05-ux-writing.md §15.3: nomor HP dikelompokkan dan diawali 0 (lama: "Hendra Gunawan6281311112222").
        expect(row.textContent).toBe('Hendra Gunawan0813 1111 2222');

        fireEvent.click(row);
        expect(onNewPatientChange).toHaveBeenCalledWith({
            account_user_id: 3,
        });
    });

    it('D-278 (1): akun terpilih menampilkan nomor HP terformat 0813 1111 2222, bukan 6281311112222', async () => {
        respond([{ id: 3, name: 'Hendra Gunawan', phone: '6281311112222' }]);
        renderField({ mode: 'family_member' });

        fireEvent.change(screen.getByLabelText('Cari akun keluarga'), {
            target: { value: 'Hendra' },
        });
        fireEvent.click(screen.getByRole('button', { name: 'Cari akun' }));
        fireEvent.click(await screen.findByRole('button', { name: /Hendra/ }));

        const selected = document.querySelector(
            '[data-test="walk-in-selected-account"]',
        ) as HTMLElement;

        expect(selected.textContent).toContain('Hendra Gunawan');
        expect(selected.textContent).toContain('0813 1111 2222');
        expect(selected.textContent).not.toContain('6281311112222');
    });

    it('V1, D-493, D-517: "NIK (opsional)" dan "Tanggal lahir (opsional)" hanya tampil untuk pasien tanpa akun dan anggota akun', () => {
        const onNewPatientChange = vi.fn();

        for (const mode of ['offline', 'family_member'] as const) {
            const { unmount } = renderField({ mode, onNewPatientChange });
            const nik = screen.getByLabelText('NIK (opsional)');
            const birthDate = screen.getByLabelText('Tanggal lahir (opsional)');
            expect(nik.getAttribute('inputmode')).toBe('numeric');
            expect(birthDate.tagName).toBe('BUTTON');
            expect(birthDate.id).toBe('walk-in-birth-date');
            expect(birthDate.textContent).toBe('Pilih tanggal');

            fireEvent.change(nik, { target: { value: '1371010101800001' } });
            pickBirthDate(birthDate);
            expect(onNewPatientChange).toHaveBeenCalledWith({
                nik: '1371010101800001',
            });
            expect(onNewPatientChange).toHaveBeenLastCalledWith({
                birth_date: '1980-05-02',
            });
            unmount();
        }

        renderField({ mode: 'temporary_account' });
        expect(screen.queryByLabelText('NIK (opsional)')).toBeNull();
        expect(screen.queryByLabelText('Tanggal lahir (opsional)')).toBeNull();
    });

    it('akun keluarga tidak ditemukan: "Akun tidak ditemukan."', async () => {
        respond([]);
        renderField({ mode: 'family_member' });

        fireEvent.change(screen.getByLabelText('Cari akun keluarga'), {
            target: { value: 'Tidakada' },
        });
        fireEvent.click(screen.getByRole('button', { name: 'Cari akun' }));

        await waitFor(() =>
            expect(screen.getByText('Akun tidak ditemukan.')).not.toBeNull(),
        );
    });
});

// Mode ubah jadwal petugas (domains/04-booking/ui.md §2.1 "pasien terkunci", D-143 butir 4): pasien terpilih tampil tanpa "Ganti pasien".
describe('WalkInPatientField terkunci (domains/04-booking/ui.md §2.1, D-143)', () => {
    it('locked → kartu pasien terpilih tampil, tanpa tombol "Ganti pasien" dan tanpa pencarian/"Pasien baru"', () => {
        render(
            <WalkInPatientField
                selectedPatient={SITI}
                locked
                mode="existing"
                newPatient={EMPTY_NEW}
                errors={{}}
                familyRelationships={RELATIONSHIPS}
                onSelectPatient={() => {}}
                onChangePatient={() => {}}
                onModeChange={() => {}}
                onNewPatientChange={() => {}}
            />,
        );

        const selected = document.querySelector(
            '[data-test="walk-in-selected-patient"]',
        ) as HTMLElement;

        expect(selected.textContent).toContain('Siti Aminah');
        expect(selected.textContent).toContain('RM-2026-00012');
        expect(
            screen.queryByRole('button', { name: 'Ganti pasien' }),
        ).toBeNull();
        expect(
            screen.queryByRole('button', { name: 'Pasien baru' }),
        ).toBeNull();
        expect(screen.queryByLabelText('Cari pasien')).toBeNull();
    });
});

/** Tanggal lahir 2 Mei 1980 lewat kalender (dropdown tahun dan bulan, lalu klik hari); popover tampil di luar panel, jadi dicari lewat `screen`. */
function pickBirthDate(button: HTMLElement): void {
    fireEvent.click(button);
    fireEvent.change(screen.getByRole('combobox', { name: 'Pilih tahun' }), {
        target: { value: '1980' },
    });
    fireEvent.change(screen.getByRole('combobox', { name: 'Pilih bulan' }), {
        target: { value: '4' },
    });
    fireEvent.click(
        screen.getAllByRole('button', {
            name: /(^|, )2 Mei 1980(,|$)/,
        })[0],
    );
}

function birthButton(): HTMLButtonElement {
    return document.getElementById('walk-in-birth-date') as HTMLButtonElement;
}

function dayButton(label: string): HTMLButtonElement {
    return screen.getAllByRole('button', {
        name: new RegExp(`(^|, )${label}(,|$)`),
    })[0] as HTMLButtonElement;
}

// PK-65b, design/04-components/01-buttons-forms.md §9 dan D-761, domains/04-booking/ui.md §2.6: "Tanggal lahir (opsional)" pasien baru petugas adalah
// `DateField` terkendali dengan zona klinik, opsional ("Hapus tanggal"), tanpa batas baru, dengan pilihan bulan dan tahun (1900 sampai tahun berjalan).
describe('WalkInPatientField isian Tanggal lahir (PK-65b)', () => {
    it('PK-65b: tombol kalender ber-id walk-in-birth-date, label persis "Tanggal lahir (opsional)", teks "Pilih tanggal" saat kosong', () => {
        renderField({ mode: 'offline' });

        expect(birthButton().tagName).toBe('BUTTON');
        expect(
            document.querySelector('label[for="walk-in-birth-date"]')
                ?.textContent,
        ).toBe('Tanggal lahir (opsional)');
        expect(
            document.querySelector('label[for="walk-in-birth-date"] span')
                ?.className,
        ).toContain('text-muted-foreground');
        expect(birthButton().textContent).toBe('Pilih tanggal');
        expect(document.querySelector('input[type="date"]')).toBeNull();
    });

    it('PK-65b: nilai dari pemanggil tampil "d MMM yyyy"', () => {
        renderField({
            mode: 'offline',
            newPatient: { ...EMPTY_NEW, birth_date: '1980-05-02' },
        });

        expect(birthButton().textContent).toBe('2 Mei 1980');
    });

    it('PK-65b: lompat tahun lewat dropdown "Pilih tahun" (1900 sampai tahun berjalan) lalu klik hari mengirim Y-m-d', () => {
        const onNewPatientChange = vi.fn();
        renderField({ mode: 'offline', onNewPatientChange });

        fireEvent.click(birthButton());
        const years = [
            ...screen
                .getByRole('combobox', { name: 'Pilih tahun' })
                .querySelectorAll('option'),
        ].map((option) => option.textContent);

        expect(years[0]).toBe('1900');
        expect(years[years.length - 1]).toBe('2026');

        fireEvent.change(
            screen.getByRole('combobox', { name: 'Pilih tahun' }),
            { target: { value: '1958' } },
        );
        fireEvent.click(dayButton('14 Desember 1958'));

        expect(onNewPatientChange).toHaveBeenCalledWith({
            birth_date: '1958-12-14',
        });
    });

    it('PK-65b: opsional: "Hapus tanggal" mengosongkan nilai jadi string kosong', () => {
        const onNewPatientChange = vi.fn();
        renderField({
            mode: 'family_member',
            newPatient: { ...EMPTY_NEW, birth_date: '1980-05-02' },
            onNewPatientChange,
        });

        fireEvent.click(birthButton());
        fireEvent.click(screen.getByText('Hapus tanggal'));

        expect(onNewPatientChange).toHaveBeenCalledWith({ birth_date: '' });
    });

    it('PK-65b: tanpa batas baru: tanggal sesudah hari ini di tahun berjalan tetap bisa dipilih (server penentu)', () => {
        renderField({ mode: 'offline' });

        fireEvent.click(birthButton());

        expect(dayButton('31 Desember 2026').disabled).toBe(false);
    });

    it('PK-65b: "hari ini" kalender mengikuti zona klinik (Makassar: Jumat 18, bukan Kamis 17)', () => {
        renderField({ mode: 'offline' });

        fireEvent.click(birthButton());

        expect(
            document
                .querySelector('td[data-today="true"]')
                ?.getAttribute('data-day'),
        ).toBe('2026-12-18');
    });

    it('PK-65b: galat birth_date memberi aria-invalid dan aria-describedby ke pesan di bawah isian', () => {
        renderField({
            mode: 'offline',
            errors: { birth_date: 'Tanggal lahir tidak valid.' },
        });

        expect(birthButton().getAttribute('aria-invalid')).toBe('true');
        expect(birthButton().getAttribute('aria-describedby')).toBe(
            'walk-in-birth-date-error',
        );
        expect(
            document.getElementById('walk-in-birth-date-error')?.textContent,
        ).toBe('Tanggal lahir tidak valid.');
    });

    it('PK-65b: akun sementara tidak menampilkan isian Tanggal lahir', () => {
        renderField({ mode: 'temporary_account' });

        expect(birthButton()).toBeNull();
    });
});
