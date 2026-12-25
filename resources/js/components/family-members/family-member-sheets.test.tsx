import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
    waitFor,
} from '@testing-library/react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import {
    afterEach,
    beforeAll,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import {
    AddFamilyMemberSheet,
    CompleteIdentitySheet,
} from '@/components/family-members/family-member-sheets';
import { stubMatchMedia } from '@/test-support/hooks/stub-match-media';

type Errors = Record<string, string>;
type Flash = Record<string, unknown>;

const server = vi.hoisted(() => ({
    reject: (_errors: Record<string, string>, _flash?: object) => {},
}));

// Form palsu menyimpan galat seperti Form Inertia; `server.reject` meniru jawaban server (galat + flash).
vi.mock('@inertiajs/react', () => ({
    // Zona klinik untuk "hari ini" di isian Tanggal lahir (PK-65b); Makassar sudah Jumat 18 Desember saat Jakarta masih Kamis 17.
    usePage: () => ({ props: { clinicTimezone: 'Asia/Makassar' } }),
    Form: function FakeForm({
        children,
        onFlash,
    }: {
        children: (state: object) => ReactNode;
        onFlash?: (flash: Flash) => void;
    }) {
        const [errors, setErrors] = useState<Errors>({});
        server.reject = (next, flash) => {
            setErrors(next);

            if (flash) {
                onFlash?.(flash as Flash);
            }
        };

        return (
            <form>
                {children({
                    processing: false,
                    errors,
                    clearErrors: (...fields: string[]) =>
                        setErrors((current) =>
                            Object.fromEntries(
                                Object.entries(current).filter(
                                    ([field]) => !fields.includes(field),
                                ),
                            ),
                        ),
                })}
            </form>
        );
    },
}));

const WEAK =
    'Data ini mungkin sudah terdaftar di klinik. Silakan hubungi klinik bila perlu bantuan.';
const SAME_NIK =
    'Data ini mungkin sudah terdaftar di klinik. Silakan hubungi klinik untuk melanjutkan pendaftaran.';
const THROTTLE =
    'Terlalu banyak percobaan menyimpan data anggota keluarga. Coba lagi dalam 42 detik.';

beforeAll(() => {
    stubMatchMedia();
});

beforeEach(() => {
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
    vi.unstubAllGlobals();
});

const shared = {
    open: true,
    onOpenChange: () => {},
    onCloseAutoFocus: () => {},
    genders: [{ value: 'male', label: 'Laki-laki' }],
};

function renderAdd(): void {
    render(
        <AddFamilyMemberSheet
            {...shared}
            familyRelationships={[{ value: 'child', label: 'Anak' }]}
        />,
    );
    fireEvent.change(screen.getByLabelText('Nama lengkap'), {
        target: { value: 'Dodi' },
    });
}

function renderIdentity(overrides: { birth_date?: string | null } = {}): void {
    render(
        <CompleteIdentitySheet
            {...shared}
            patient={{
                id: 2,
                name: 'Dodi',
                medical_record_number: 'RM-2036-00002',
                relationship_to_account: 'child',
                relationship_label: 'Anak',
                nik: null,
                birth_date: overrides.birth_date ?? null,
                gender: null,
                gender_label: null,
                address: null,
                phone: '6281211112222',
            }}
        />,
    );
}

function renderIdentityOfSelf(): void {
    render(
        <CompleteIdentitySheet
            {...shared}
            patient={{
                id: 1,
                name: 'Diri',
                medical_record_number: 'RM-2036-00001',
                relationship_to_account: 'self',
                relationship_label: 'Diri sendiri',
                nik: null,
                birth_date: null,
                gender: null,
                gender_label: null,
                address: null,
            }}
        />,
    );
}

/** Tombol hari di kalender (popover tampil di luar sheet, jadi dicari lewat `screen`). */
function dayButton(label: string): HTMLButtonElement {
    return screen.getAllByRole('button', {
        name: new RegExp(`(^|, )${label}(,|$)`),
    })[0] as HTMLButtonElement;
}

/** Pilih `d` `bulan` `yyyy` lewat dropdown "Pilih tahun" dan "Pilih bulan" lalu klik hari. */
function pickBirthDate(
    year: number,
    monthIndex: number,
    monthName: string,
    day: number,
): void {
    fireEvent.click(document.getElementById('birth_date')!);
    fireEvent.change(screen.getByRole('combobox', { name: 'Pilih tahun' }), {
        target: { value: String(year) },
    });
    fireEvent.change(screen.getByRole('combobox', { name: 'Pilih bulan' }), {
        target: { value: String(monthIndex) },
    });
    fireEvent.click(dayButton(`${day} ${monthName} ${year}`));
}

const birthButton = () =>
    document.getElementById('birth_date') as HTMLButtonElement;
const hiddenBirth = () =>
    document.querySelector<HTMLInputElement>('input[name="birth_date"]');

function reject(errors: Errors, flash?: Flash): void {
    act(() => server.reject(errors, flash));
}

const alert = () => document.querySelector<HTMLElement>('[data-slot="alert"]');
const saveText = () =>
    document.querySelector('[data-test="save-family-member-button"]')!
        .textContent;
const confirmation = () =>
    document.querySelector<HTMLInputElement>('[name="confirm_new_patient"]');

/** Alert berada di atas isian pertama dan isian yang sudah diketik tetap ada. */
function expectAlertAbove(field: string, message: string): void {
    expect(alert()!.dataset.variant).toBe('warning');
    expect(alert()!.textContent).toBe(message);
    expect(
        alert()!.compareDocumentPosition(document.getElementById(field)!) &
            Node.DOCUMENT_POSITION_FOLLOWING,
    ).toBeTruthy();
}

// Harapan dari domains/01-auth-account/ui.md §4 (Tambah anggota, Lengkapi identitas), D-660, D-664.
describe('AddFamilyMemberSheet — pasien mirip', () => {
    it('V5, D-518: peringatan di atas isian, tombol menjadi "Tetap tambah anggota", penegasan ikut terkirim', () => {
        renderAdd();
        expect(saveText()).toBe('Simpan');
        expect(confirmation()).toBeNull();

        reject({ similar_patient: WEAK }, { can_confirm_similar: true });

        expectAlertAbove('name', WEAK);
        expect(saveText()).toBe('Tetap tambah anggota');
        expect(confirmation()!.value).toBe('1');
        expect(
            (screen.getByLabelText('Nama lengkap') as HTMLInputElement).value,
        ).toBe('Dodi');
    });

    it.each([
        'Nama lengkap',
        'NIK (opsional)',
        'Tanggal lahir (opsional)',
        'Nomor HP (opsional)',
    ])(
        'V5, D-518: mengubah "%s" setelah peringatan membatalkan penegasan',
        (label) => {
            renderAdd();
            reject({ similar_patient: WEAK }, { can_confirm_similar: true });
            expect(saveText()).toBe('Tetap tambah anggota');

            if (label.startsWith('Tanggal')) {
                pickBirthDate(2015, 2, 'Maret', 11);
            } else {
                fireEvent.change(screen.getByLabelText(label), {
                    target: { value: '1' },
                });
            }

            expect(alert()).toBeNull();
            expect(saveText()).toBe('Simpan');
            expect(confirmation()).toBeNull();
        },
    );

    it('V5: mengubah alamat tidak membatalkan penegasan', () => {
        renderAdd();
        reject({ similar_patient: WEAK }, { can_confirm_similar: true });

        fireEvent.change(screen.getByLabelText('Alamat (opsional)'), {
            target: { value: 'Jalan Baru' },
        });

        expect(saveText()).toBe('Tetap tambah anggota');
    });

    it('V5, D-517: NIK sama hanya menampilkan arahan ke klinik; tombol tetap "Simpan"', () => {
        renderAdd();
        reject({ similar_patient: SAME_NIK }, { can_confirm_similar: false });

        expectAlertAbove('name', SAME_NIK);
        expect(saveText()).toBe('Simpan');
        expect(confirmation()).toBeNull();
    });

    it('V7, D-660: batas laju tampil sebagai alert warning di atas isian tanpa menghapus isian', () => {
        renderAdd();
        reject({ throttle: THROTTLE });

        expectAlertAbove('name', THROTTLE);
        expect(
            (screen.getByLabelText('Nama lengkap') as HTMLInputElement).value,
        ).toBe('Dodi');
    });
});

describe('CompleteIdentitySheet — NIK dan batas laju', () => {
    it('V6, D-517: NIK yang sudah dipakai tampil sebagai galat di bawah isian NIK', () => {
        renderIdentity();
        const message =
            'NIK ini mungkin sudah terdaftar di klinik. Silakan hubungi klinik bila perlu bantuan.';
        reject({ nik: message });

        const nik = screen.getByLabelText('NIK (opsional)');
        expect(nik.getAttribute('aria-invalid')).toBe('true');
        expect(nik.getAttribute('aria-describedby')).toBe('nik-error');
        expect(document.getElementById('nik-error')!.textContent).toBe(message);
        expect(alert()).toBeNull();
    });

    it('V7, D-660: batas laju tampil sebagai alert warning di atas isian tanpa menghapus isian', () => {
        renderIdentity();
        fireEvent.change(screen.getByLabelText('NIK (opsional)'), {
            target: { value: '1371010101800001' },
        });
        reject({ throttle: THROTTLE });

        expectAlertAbove('nik', THROTTLE);
        expect(
            (screen.getByLabelText('NIK (opsional)') as HTMLInputElement).value,
        ).toBe('1371010101800001');
    });
});

const PHONE_HINT = 'Tidak dipakai untuk masuk ke akun. Contoh: 0812 3456 7890';
const PHONE_FORMAT_ERROR = 'Nomor HP tidak valid. Contoh: 0812 3456 7890.';

// PK-21, domains/01-auth-account/ui.md §3 dan §4 (Nomor HP anggota), D-659, D-667.
describe('Nomor HP anggota keluarga (PK-21)', () => {
    it('W1: Tambah anggota punya isian Nomor HP (opsional) dengan petunjuk persis, di atas NIK', () => {
        renderAdd();
        const phone = screen.getByLabelText('Nomor HP (opsional)');

        expect(phone.getAttribute('type')).toBe('tel');
        expect(phone.getAttribute('inputmode')).toBe('tel');
        expect(phone.getAttribute('autocomplete')).toBe('off');
        expect(phone.getAttribute('aria-describedby')).toBe('phone-help');
        expect(document.getElementById('phone-help')!.textContent).toBe(
            PHONE_HINT,
        );
        expect(
            phone.compareDocumentPosition(
                screen.getByLabelText('NIK (opsional)'),
            ) & Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
    });

    it('W1: galat format tampil di bawah isian dan aria-describedby menyebut galat lebih dulu', () => {
        renderAdd();
        reject({ phone: PHONE_FORMAT_ERROR });

        const phone = screen.getByLabelText('Nomor HP (opsional)');
        expect(phone.getAttribute('aria-invalid')).toBe('true');
        expect(phone.getAttribute('aria-describedby')).toBe(
            'phone-error phone-help',
        );
        expect(document.getElementById('phone-error')!.textContent).toBe(
            PHONE_FORMAT_ERROR,
        );
    });

    it('W2: Lengkapi identitas anggota menampilkan HP tersimpan dalam bentuk lokal berkelompok', () => {
        renderIdentity();

        expect(
            (screen.getByLabelText('Nomor HP (opsional)') as HTMLInputElement)
                .value,
        ).toBe('0812 1111 2222');
        expect(document.getElementById('phone-help')!.textContent).toBe(
            PHONE_HINT,
        );
    });

    it('W2, D-667: Lengkapi identitas Diri sendiri tidak punya isian Nomor HP', () => {
        renderIdentityOfSelf();

        expect(screen.queryByLabelText('Nomor HP (opsional)')).toBeNull();
        expect(document.getElementById('phone-help')).toBeNull();
        expect(screen.getByLabelText('NIK (opsional)')).toBeTruthy();
    });

    it('W4, D-518: mengubah Nomor HP setelah peringatan membatalkan peringatan dan penegasan', () => {
        renderAdd();
        reject({ similar_patient: WEAK }, { can_confirm_similar: true });
        expect(saveText()).toBe('Tetap tambah anggota');

        fireEvent.change(screen.getByLabelText('Nomor HP (opsional)'), {
            target: { value: '0812 9999 0000' },
        });

        expect(alert()).toBeNull();
        expect(saveText()).toBe('Simpan');
        expect(confirmation()).toBeNull();
    });
});

// PK-65b, D-761, D-765, design/04-components/01-buttons-forms.md §9, domains/01-auth-account/ui.md: "Tanggal lahir (opsional)" memakai `DateField`
// (tombol berkalender, pilihan bulan dan tahun 1900 sampai tahun berjalan, zona klinik) dan tetap terkirim sebagai `birth_date` `Y-m-d`.
describe('IdentityFields isian Tanggal lahir (PK-65b, D-765)', () => {
    it('Tambah anggota: tombol ber-id birth_date, label persis "Tanggal lahir (opsional)", "Pilih tanggal" saat kosong, isian tersembunyi birth_date kosong', () => {
        renderAdd();

        expect(birthButton().tagName).toBe('BUTTON');
        expect(
            document.querySelector('label[for="birth_date"]')?.textContent,
        ).toBe('Tanggal lahir (opsional)');
        expect(
            document.querySelector('label[for="birth_date"] span')?.className,
        ).toContain('text-muted-foreground');
        expect(birthButton().textContent).toBe('Pilih tanggal');
        expect(document.querySelector('input[type="date"]')).toBeNull();
        expect(hiddenBirth()!.type).toBe('hidden');
        expect(hiddenBirth()!.value).toBe('');
    });

    it('memilih tanggal lewat dropdown tahun dan bulan mengisi isian tersembunyi Y-m-d dan teks tombol "d MMM yyyy"', () => {
        renderAdd();

        pickBirthDate(2015, 2, 'Maret', 11);

        expect(hiddenBirth()!.value).toBe('2015-03-11');
        expect(birthButton().textContent).toBe('11 Mar 2015');
    });

    it('dropdown tahun berisi 1900 sampai tahun berjalan menurut zona klinik', () => {
        renderAdd();

        fireEvent.click(birthButton());
        const years = [
            ...screen
                .getByRole('combobox', { name: 'Pilih tahun' })
                .querySelectorAll('option'),
        ].map((option) => option.textContent);

        expect(years[0]).toBe('1900');
        expect(years[years.length - 1]).toBe('2026');
    });

    it('"hari ini" kalender mengikuti zona klinik (Makassar: Jumat 18, bukan Kamis 17)', () => {
        renderAdd();

        fireEvent.click(birthButton());

        expect(
            document
                .querySelector('td[data-today="true"]')
                ?.getAttribute('data-day'),
        ).toBe('2026-12-18');
    });

    it('opsional: "Hapus tanggal" mengosongkan isian tersembunyi dan teks tombol', () => {
        renderAdd();
        pickBirthDate(2015, 2, 'Maret', 11);

        fireEvent.click(birthButton());
        fireEvent.click(screen.getByText('Hapus tanggal'));

        expect(hiddenBirth()!.value).toBe('');
        expect(birthButton().textContent).toBe('Pilih tanggal');
    });

    it('Lengkapi identitas: nilai tersimpan tampil di tombol dan terkirim lewat isian tersembunyi', () => {
        renderIdentity({ birth_date: '2010-06-08' });

        expect(birthButton().textContent).toBe('8 Jun 2010');
        expect(hiddenBirth()!.value).toBe('2010-06-08');

        fireEvent.click(birthButton());

        expect(screen.getByText('Hapus tanggal')).toBeTruthy();
    });

    it('Lengkapi identitas "Diri sendiri" memakai isian yang sama', () => {
        renderIdentityOfSelf();

        expect(birthButton().tagName).toBe('BUTTON');
        expect(birthButton().textContent).toBe('Pilih tanggal');
    });

    it('galat birth_date memberi aria-invalid dan aria-describedby ke pesan di bawah isian', () => {
        renderAdd();
        reject({ birth_date: 'Tanggal lahir tidak valid.' });

        expect(birthButton().getAttribute('aria-invalid')).toBe('true');
        expect(birthButton().getAttribute('aria-describedby')).toBe(
            'birth_date-error',
        );
        expect(document.getElementById('birth_date-error')?.textContent).toBe(
            'Tanggal lahir tidak valid.',
        );
    });

    it('Esc menutup hanya kalender; sheet tetap terbuka dan fokus kembali ke tombol tanggal', async () => {
        renderAdd();
        fireEvent.click(birthButton());
        expect(
            document.querySelector('[data-slot="popover-content"]'),
        ).not.toBeNull();

        fireEvent.keyDown(document.activeElement!, { key: 'Escape' });

        expect(
            document.querySelector('[data-slot="popover-content"]'),
        ).toBeNull();
        expect(screen.getByRole('dialog')).toBeTruthy();
        await waitFor(() => expect(document.activeElement).toBe(birthButton()));
    });

    it('mengubah tanggal lahir lewat "Hapus tanggal" setelah peringatan pasien mirip juga membatalkan penegasan', () => {
        renderAdd();
        pickBirthDate(2015, 2, 'Maret', 11);
        reject({ similar_patient: WEAK }, { can_confirm_similar: true });
        expect(saveText()).toBe('Tetap tambah anggota');

        fireEvent.click(birthButton());
        fireEvent.click(screen.getByText('Hapus tanggal'));

        expect(alert()).toBeNull();
        expect(saveText()).toBe('Simpan');
        expect(confirmation()).toBeNull();
    });
});
