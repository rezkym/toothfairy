import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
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
import { stubMatchMedia } from '@/hooks/stub-match-media';

type Errors = Record<string, string>;
type Flash = Record<string, unknown>;

const server = vi.hoisted(() => ({
    reject: (_errors: Record<string, string>, _flash?: object) => {},
}));

// Form palsu menyimpan galat seperti Form Inertia; `server.reject` meniru jawaban server (galat + flash).
vi.mock('@inertiajs/react', () => ({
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

function renderIdentity(): void {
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
                birth_date: null,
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

            fireEvent.change(screen.getByLabelText(label), {
                target: {
                    value: label.startsWith('Tanggal') ? '2015-03-11' : '1',
                },
            });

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
