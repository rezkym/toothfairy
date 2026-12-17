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

import type {
    DelegationAssistantOption,
    DelegationFieldOption,
} from '@/components/delegations/delegation-options';
import { GrantDelegationSheet } from '@/components/delegations/grant-delegation-sheet';

const post = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({
    router: { post },
    usePage: () => ({
        props: {
            maxDelegationValidUntil: '2026-11-30T16:15:00.000000Z',
            clinicTimezone: 'Asia/Jakarta',
        },
    }),
}));

// Harapan: domains/06-clinical-records/ui.md §2.6 baris `staff/delegations/index` (form di sheet: asisten, field checklist tanpa Catatan internal
// [D-36], centang "Boleh mengatur apa yang dilihat pasien" [D-25], cabang, berlaku sampai wajib [D-38]), kontrak D-169
// (POST staff.delegations.store body assistant_user_id, branch_id, allowed_fields[] selalu hadir, can_manage_visibility,
// valid_until; 422 per key), opsi `assistants`/`fields` D-170 (+ branch_timezone D-171 a1), design/04-components/01-buttons-forms.md §5 (galat di bawah
// field + aria-describedby + fokus ke galat pertama), teks dan bentuk D-171 (a)(b)(c).
const FIELDS: DelegationFieldOption[] = [
    { value: 'complaint', label: 'Keluhan' },
    { value: 'findings', label: 'Hasil pemeriksaan' },
    { value: 'diagnosis', label: 'Diagnosis' },
    { value: 'treatment', label: 'Tindakan' },
    { value: 'medication', label: 'Obat/resep' },
    { value: 'summary', label: 'Ringkasan pemeriksaan' },
    { value: 'recommendation', label: 'Rekomendasi perawatan' },
    { value: 'odontogram', label: 'Odontogram' },
];

const SARI: DelegationAssistantOption = {
    assistant_user_id: 11,
    name: 'Sari Asisten',
    branch_id: 2,
    branch_name: 'Cabang Makassar',
    branch_timezone: 'Asia/Makassar',
};

const BUDI: DelegationAssistantOption = {
    assistant_user_id: 12,
    name: 'Budi Asisten',
    branch_id: 3,
    branch_name: 'Cabang Cempaka',
    branch_timezone: 'Asia/Jakarta',
};

const onOpenChange = vi.fn();

beforeEach(() => {
    // PK-65b: jam dibekukan agar kalender tanggal "Berlaku sampai" terbuka di November 2026.
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(new Date('2026-11-10T03:00:00Z'));
    vi.stubGlobal('matchMedia', () => ({
        matches: false,
        addEventListener: () => {},
        removeEventListener: () => {},
    }));
    // jsdom tidak punya ResizeObserver yang dipakai Radix Checkbox (pola link-account-dialog.test).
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
    post.mockReset();
    onOpenChange.mockReset();
    vi.unstubAllGlobals();
});

/** Hari di kalender terbuka menurut namanya, mis. "20 November 2026". */
function dayButton(label: string): HTMLButtonElement {
    return screen.getAllByRole('button', {
        name: new RegExp(`(^|, )${label}(,|$)`),
    })[0] as HTMLButtonElement;
}

function renderSheet(assistants: DelegationAssistantOption[] = [SARI]) {
    return render(
        <GrantDelegationSheet
            assistants={assistants}
            fields={FIELDS}
            open
            onOpenChange={onOpenChange}
            onCloseAutoFocus={() => {}}
        />,
    );
}

function submit() {
    fireEvent.click(screen.getByRole('button', { name: 'Simpan' }));
}

function lastOptions() {
    return post.mock.calls[0][2];
}

describe('GrantDelegationSheet (D-169, D-170, D-171)', () => {
    it('D-502/D-597 §4.7: batas 30 hari mengikuti waktu cabang Makassar: 1 Desember aktif, 2 Desember nonaktif', () => {
        renderSheet();
        fireEvent.click(screen.getByLabelText('Berlaku sampai'));
        fireEvent.click(
            screen.getByRole('button', { name: 'Ke bulan berikutnya' }),
        );

        expect(dayButton('1 Desember 2026').disabled).toBe(false);
        expect(dayButton('2 Desember 2026').disabled).toBe(true);
    });

    it('D-597 §4.7: galat batas dari server terhubung ke Berlaku sampai', () => {
        renderSheet();
        submit();
        const message = 'Berlaku sampai paling lama 30 hari dari sekarang.';
        act(() => {
            lastOptions().onError({ valid_until: message });
        });
        expect(document.getElementById('valid_until-error')?.textContent).toBe(
            message,
        );
        expect(
            screen
                .getByLabelText('Berlaku sampai')
                .getAttribute('aria-describedby'),
        ).toContain('valid_until-error');
    });

    it('judul, deskripsi, label field sesuai urutan domains/06-clinical-records/ui.md §2.6, tanpa Catatan internal, tombol Simpan + Kembali', () => {
        renderSheet([SARI, BUDI]);

        expect(
            screen.getByRole('dialog', { name: 'Beri delegasi' }),
        ).not.toBeNull();
        expect(
            screen.getByText(
                'Asisten dapat mengubah field yang dipilih pada kunjungan Anda di cabang itu sampai waktu berakhir.',
            ),
        ).not.toBeNull();
        expect(screen.getByLabelText('Asisten dan cabang')).not.toBeNull();
        expect(
            screen.getByRole('group', { name: 'Field yang boleh diubah' }),
        ).not.toBeNull();
        const boxes = FIELDS.map((field) => screen.getByLabelText(field.label));
        boxes.forEach((box) =>
            expect(box.getAttribute('role')).toBe('checkbox'),
        );
        expect(screen.queryByLabelText('Catatan internal')).toBeNull();
        expect(
            screen
                .getByLabelText('Boleh mengatur apa yang dilihat pasien')
                .getAttribute('role'),
        ).toBe('checkbox');
        const validUntil = screen.getByLabelText('Berlaku sampai');
        expect(validUntil.tagName).toBe('BUTTON');
        expect(validUntil.id).toBe('valid_until');
        expect(validUntil.textContent).toBe('Pilih tanggal');
        expect(
            document.querySelector('input[type="datetime-local"]'),
        ).toBeNull();
        const time = screen.getByLabelText('Jam') as HTMLInputElement;
        expect(time.id).toBe('valid_until-time');
        expect(time.type).toBe('text');
        expect(time.getAttribute('inputmode')).toBe('numeric');
        expect(time.value).toBe('');
        expect(screen.getByRole('button', { name: 'Simpan' })).not.toBeNull();
        expect(screen.getByRole('button', { name: 'Kembali' })).not.toBeNull();
    });

    it('satu opsi terpilih otomatis dan teks bantuan menyebut zona cabang; tanpa pilihan tanpa teks zona', () => {
        renderSheet([SARI]);

        expect(screen.getByLabelText('Asisten dan cabang').textContent).toBe(
            'Sari Asisten · Cabang Makassar',
        );
        expect(document.getElementById('valid_until-help')?.textContent).toBe(
            'Waktu setempat cabang (WITA).',
        );
        cleanup();

        renderSheet([SARI, BUDI]);
        expect(document.getElementById('valid_until-help')).toBeNull();
    });

    it('Simpan mengirim pasangan asisten + cabang, field urut enum, izin tampilan, dan berlaku sampai ber-offset zona cabang', () => {
        renderSheet([SARI]);

        fireEvent.click(screen.getByLabelText('Odontogram'));
        fireEvent.click(screen.getByLabelText('Keluhan'));
        fireEvent.click(
            screen.getByLabelText('Boleh mengatur apa yang dilihat pasien'),
        );
        fireEvent.click(screen.getByLabelText('Berlaku sampai'));
        fireEvent.click(dayButton('20 November 2026'));
        fireEvent.change(screen.getByLabelText('Jam'), {
            target: { value: '17:00' },
        });
        submit();

        expect(post).toHaveBeenCalledTimes(1);
        expect(post.mock.calls[0][0]).toBe('/staff/delegations');
        expect(post.mock.calls[0][1]).toEqual({
            assistant_user_id: 11,
            branch_id: 2,
            allowed_fields: ['complaint', 'odontogram'],
            can_manage_visibility: true,
            valid_until: '2026-11-20T17:00:00+08:00',
        });
    });

    it('tanpa centang tetap mengirim allowed_fields kosong dan izin tampilan false; tanpa pilihan ID null, tanggal kosong', () => {
        renderSheet([SARI, BUDI]);

        submit();

        expect(post.mock.calls[0][1]).toEqual({
            assistant_user_id: null,
            branch_id: null,
            allowed_fields: [],
            can_manage_visibility: false,
            valid_until: '',
        });
    });

    it('galat 422 tampil di bawah field terkait, terhubung aria-describedby, fokus ke galat pertama', () => {
        renderSheet([SARI]);

        submit();
        act(() => {
            lastOptions().onStart();
            lastOptions().onError({
                allowed_fields:
                    'Pilih minimal satu field, atau izinkan mengatur apa yang dilihat pasien.',
                valid_until: 'Berlaku sampai harus di masa depan.',
            });
            lastOptions().onFinish();
        });

        expect(
            document.getElementById('allowed_fields-error')?.textContent,
        ).toBe(
            'Pilih minimal satu field, atau izinkan mengatur apa yang dilihat pasien.',
        );
        expect(document.getElementById('valid_until-error')?.textContent).toBe(
            'Berlaku sampai harus di masa depan.',
        );
        expect(
            screen
                .getByLabelText('Berlaku sampai')
                .getAttribute('aria-describedby'),
        ).toContain('valid_until-error');
        expect(
            screen.getByLabelText('Keluhan').getAttribute('aria-invalid'),
        ).toBe('true');
        expect(document.activeElement).toBe(screen.getByLabelText('Keluhan'));
        expect(onOpenChange).not.toHaveBeenCalled();
    });

    it('galat asisten (assistant_user_id) tampil di bawah pemilih asisten dan cabang', () => {
        renderSheet([SARI]);

        submit();
        act(() => {
            lastOptions().onError({
                assistant_user_id:
                    'Asisten ini tidak memiliki penugasan aktif di cabang tersebut.',
            });
        });

        expect(
            document.getElementById('assistant_option-error')?.textContent,
        ).toBe(
            'Asisten ini tidak memiliki penugasan aktif di cabang tersebut.',
        );
        expect(
            screen
                .getByLabelText('Asisten dan cabang')
                .getAttribute('aria-describedby'),
        ).toContain('assistant_option-error');
    });

    it('sukses menutup sheet (toast datang dari flash server)', () => {
        renderSheet([SARI]);

        submit();
        act(() => {
            lastOptions().onSuccess();
        });

        expect(onOpenChange).toHaveBeenCalledWith(false);
    });
});

describe('GrantDelegationSheet isian Berlaku sampai (PK-65b)', () => {
    it('PK-65b: tanggal terisi tetapi "Jam" kosong: valid_until terkirim kosong (server yang menolak)', () => {
        renderSheet([SARI]);

        fireEvent.click(screen.getByLabelText('Berlaku sampai'));
        fireEvent.click(dayButton('20 November 2026'));
        expect(screen.getByLabelText('Berlaku sampai').textContent).toBe(
            '20 Nov 2026',
        );
        submit();

        expect(post.mock.calls[0][1].valid_until).toBe('');
    });

    it('PK-65b: tanggal dan jam terisi: valid_until terkirim ber-offset zona cabang', () => {
        renderSheet([SARI]);

        fireEvent.click(screen.getByLabelText('Berlaku sampai'));
        fireEvent.click(dayButton('20 November 2026'));
        fireEvent.change(screen.getByLabelText('Jam'), {
            target: { value: '17:00' },
        });
        submit();

        expect(post.mock.calls[0][1].valid_until).toBe(
            '2026-11-20T17:00:00+08:00',
        );
    });
});
