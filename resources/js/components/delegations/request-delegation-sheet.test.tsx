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
    DelegationDoctorOption,
    DelegationFieldOption,
    DelegationRequestPrefill,
} from '@/components/delegations/delegation-options';
import { RequestDelegationSheet } from '@/components/delegations/request-delegation-sheet';

const post = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({
    router: { post },
    usePage: () => ({
        props: {
            maxDelegationValidUntil: '2036-11-30T16:15:00.000000Z',
            clinicTimezone: 'Asia/Jakarta',
        },
    }),
}));

// Harapan: domains/06-clinical-records/ui.md §2.6 baris `staff/delegations/index` (Asisten: "Minta izin edit" → form di sheet: dokter + cabang dari
// assignment aktif, field checklist tanpa Catatan internal (boleh kosong bila centang izin tampilan), berlaku sampai wajib
// [D-38], centang "Boleh mengatur apa yang dilihat pasien", alasan wajib), kontrak D-172 (POST staff.delegation-requests.store
// body doctor_id, branch_id, requested_fields[] selalu hadir, requested_valid_until, can_manage_visibility, reason; 422 per key),
// kontrak D-173 (`doctorOptions`, `prefill` mengisi hanya dokter + cabang + centang), design/04-components/01-buttons-forms.md §5 (galat di bawah field +
// fokus ke galat pertama), teks D-174 (judul/deskripsi/label/tombol "Ajukan permintaan") dan helper zona D-171.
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

const MAKASSAR: DelegationDoctorOption = {
    doctor_id: 5,
    doctor_name: 'drg. Rina',
    branch_id: 2,
    branch_name: 'Cabang Makassar',
    branch_timezone: 'Asia/Makassar',
};

const CEMPAKA: DelegationDoctorOption = {
    doctor_id: 5,
    doctor_name: 'drg. Rina',
    branch_id: 3,
    branch_name: 'Cabang Cempaka',
    branch_timezone: 'Asia/Jakarta',
};

const onOpenChange = vi.fn();

beforeEach(() => {
    // PK-65b: jam dibekukan agar kalender tanggal "Berlaku sampai" terbuka di November 2036.
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(new Date('2036-11-10T03:00:00Z'));
    vi.stubGlobal('matchMedia', () => ({
        matches: false,
        addEventListener: () => {},
        removeEventListener: () => {},
    }));
    // jsdom tidak punya ResizeObserver yang dipakai Radix Checkbox (pola grant-delegation-sheet.test).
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

function renderSheet(
    doctorOptions: DelegationDoctorOption[] = [MAKASSAR],
    prefill: DelegationRequestPrefill | null = null,
) {
    return render(
        <RequestDelegationSheet
            doctorOptions={doctorOptions}
            fields={FIELDS}
            prefill={prefill}
            open
            onOpenChange={onOpenChange}
            onCloseAutoFocus={() => {}}
        />,
    );
}

function submit() {
    fireEvent.click(screen.getByRole('button', { name: 'Ajukan permintaan' }));
}

function lastOptions() {
    return post.mock.calls[0][2];
}

describe('RequestDelegationSheet (D-172, D-173, D-174)', () => {
    it('D-502/D-597 §4.8: batas 30 hari mengikuti waktu cabang Makassar: 1 Desember aktif, 2 Desember nonaktif', () => {
        renderSheet();
        fireEvent.click(screen.getByLabelText('Berlaku sampai'));
        fireEvent.click(
            screen.getByRole('button', { name: 'Ke bulan berikutnya' }),
        );

        expect(dayButton('1 Desember 2036').disabled).toBe(false);
        expect(dayButton('2 Desember 2036').disabled).toBe(true);
    });

    it('D-597 §4.8: galat batas dari server terhubung ke Berlaku sampai', () => {
        renderSheet();
        submit();
        const message = 'Berlaku sampai paling lama 30 hari dari sekarang.';
        act(() => {
            lastOptions().onError({ requested_valid_until: message });
        });
        expect(
            document.getElementById('requested_valid_until-error')?.textContent,
        ).toBe(message);
        expect(
            screen
                .getByLabelText('Berlaku sampai')
                .getAttribute('aria-describedby'),
        ).toContain('requested_valid_until-error');
    });

    it('judul, deskripsi, label field berurutan, tanpa Catatan internal, tombol Ajukan permintaan + Kembali', () => {
        renderSheet([MAKASSAR, CEMPAKA]);

        expect(
            screen.getByRole('dialog', { name: 'Minta izin edit' }),
        ).not.toBeNull();
        expect(
            screen.getByText(
                'Dokter akan meninjau permintaan ini. Bila disetujui, Anda dapat mengubah field yang dipilih pada kunjungan dokter itu di cabang tersebut sampai waktu berakhir.',
            ),
        ).not.toBeNull();
        expect(screen.getByLabelText('Dokter dan cabang')).not.toBeNull();
        expect(
            screen.getByRole('group', { name: 'Field yang ingin diubah' }),
        ).not.toBeNull();
        FIELDS.forEach((field) =>
            expect(
                screen.getByLabelText(field.label).getAttribute('role'),
            ).toBe('checkbox'),
        );
        expect(screen.queryByLabelText('Catatan internal')).toBeNull();
        expect(
            screen
                .getByLabelText('Boleh mengatur apa yang dilihat pasien')
                .getAttribute('role'),
        ).toBe('checkbox');
        const validUntil = screen.getByLabelText('Berlaku sampai');
        expect(validUntil.tagName).toBe('BUTTON');
        expect(validUntil.id).toBe('requested_valid_until');
        expect(validUntil.textContent).toBe('Pilih tanggal');
        expect(
            document.querySelector('input[type="datetime-local"]'),
        ).toBeNull();
        const time = screen.getByLabelText('Jam') as HTMLInputElement;
        expect(time.id).toBe('requested_valid_until-time');
        expect(time.type).toBe('text');
        expect(time.getAttribute('inputmode')).toBe('numeric');
        expect(time.value).toBe('');
        expect(screen.getByLabelText('Alasan').tagName).toBe('TEXTAREA');
        expect(
            screen.getByRole('button', { name: 'Ajukan permintaan' }),
        ).not.toBeNull();
        expect(screen.getByRole('button', { name: 'Kembali' })).not.toBeNull();
        expect(screen.queryByRole('button', { name: 'Simpan' })).toBeNull();
    });

    it('satu opsi terpilih otomatis dengan teks "{dokter} · {cabang}" dan bantuan zona cabang', () => {
        renderSheet([MAKASSAR]);

        expect(screen.getByLabelText('Dokter dan cabang').textContent).toBe(
            'drg. Rina · Cabang Makassar',
        );
        expect(
            screen.getByText('Waktu setempat cabang (WITA).'),
        ).not.toBeNull();
    });

    it('kirim POST staff.delegation-requests.store dengan body D-172: ISO ber-offset zona cabang, field urut enum, reason', () => {
        renderSheet([MAKASSAR]);

        fireEvent.click(screen.getByLabelText('Odontogram'));
        fireEvent.click(screen.getByLabelText('Keluhan'));
        fireEvent.click(screen.getByLabelText('Berlaku sampai'));
        fireEvent.click(dayButton('20 November 2036'));
        fireEvent.change(screen.getByLabelText('Jam'), {
            target: { value: '17:00' },
        });
        fireEvent.change(screen.getByLabelText('Alasan'), {
            target: { value: 'Membantu melengkapi catatan.' },
        });
        submit();

        expect(post).toHaveBeenCalledTimes(1);
        expect(post.mock.calls[0][0]).toBe('/staff/delegation-requests');
        expect(post.mock.calls[0][1]).toEqual({
            doctor_id: 5,
            branch_id: 2,
            requested_fields: ['complaint', 'odontogram'],
            can_manage_visibility: false,
            requested_valid_until: '2036-11-20T17:00:00+08:00',
            reason: 'Membantu melengkapi catatan.',
        });
    });

    it('prefill D-173 memilih pasangan dokter + cabang dan mencentang izin tampilan; field, tanggal, alasan kosong', () => {
        renderSheet([MAKASSAR, CEMPAKA], {
            doctor_id: 5,
            branch_id: 3,
            can_manage_visibility: true,
        });

        expect(screen.getByLabelText('Dokter dan cabang').textContent).toBe(
            'drg. Rina · Cabang Cempaka',
        );
        expect(
            screen
                .getByLabelText('Boleh mengatur apa yang dilihat pasien')
                .getAttribute('aria-checked'),
        ).toBe('true');
        FIELDS.forEach((field) =>
            expect(
                screen.getByLabelText(field.label).getAttribute('aria-checked'),
            ).toBe('false'),
        );
        expect(screen.getByLabelText('Berlaku sampai').textContent).toBe(
            'Pilih tanggal',
        );
        expect((screen.getByLabelText('Jam') as HTMLInputElement).value).toBe(
            '',
        );
        expect(
            (screen.getByLabelText('Alasan') as HTMLTextAreaElement).value,
        ).toBe('');
        expect(screen.getByText('Waktu setempat cabang (WIB).')).not.toBeNull();

        fireEvent.click(screen.getByLabelText('Berlaku sampai'));
        fireEvent.click(dayButton('20 November 2036'));
        fireEvent.change(screen.getByLabelText('Jam'), {
            target: { value: '17:00' },
        });
        fireEvent.change(screen.getByLabelText('Alasan'), {
            target: { value: 'Perlu mengatur tampilan.' },
        });
        submit();

        expect(post.mock.calls[0][1]).toEqual({
            doctor_id: 5,
            branch_id: 3,
            requested_fields: [],
            can_manage_visibility: true,
            requested_valid_until: '2036-11-20T17:00:00+07:00',
            reason: 'Perlu mengatur tampilan.',
        });
    });

    it('422 D-172: galat di bawah field (doctor_id di pemilih, requested_fields.N di checklist) + aria, fokus ke galat pertama', () => {
        renderSheet([MAKASSAR]);
        submit();

        act(() => {
            lastOptions().onStart();
            lastOptions().onError({
                doctor_id:
                    'Anda tidak memiliki penugasan aktif dengan dokter di cabang tersebut.',
                'requested_fields.0':
                    'Field delegasi yang dipilih tidak valid.',
                requested_valid_until: 'Berlaku sampai harus di masa depan.',
                reason: 'Alasan wajib diisi.',
            });
            lastOptions().onFinish();
        });

        const picker = screen.getByLabelText('Dokter dan cabang');
        expect(picker.getAttribute('aria-invalid')).toBe('true');
        expect(
            document.getElementById(
                picker.getAttribute('aria-describedby') ?? '',
            )?.textContent,
        ).toBe(
            'Anda tidak memiliki penugasan aktif dengan dokter di cabang tersebut.',
        );
        expect(
            document.getElementById('requested_fields-error')?.textContent,
        ).toBe('Field delegasi yang dipilih tidak valid.');
        expect(
            document.getElementById('requested_valid_until-error')?.textContent,
        ).toBe('Berlaku sampai harus di masa depan.');
        const reason = screen.getByLabelText('Alasan');
        expect(reason.getAttribute('aria-invalid')).toBe('true');
        expect(document.getElementById('reason-error')?.textContent).toBe(
            'Alasan wajib diisi.',
        );
        expect(document.activeElement).toBe(picker);
        expect(onOpenChange).not.toHaveBeenCalled();
    });

    it('sukses menutup sheet; toast dari flash server (tanpa toast klien)', () => {
        renderSheet([MAKASSAR]);
        submit();

        act(() => {
            lastOptions().onSuccess();
        });

        expect(onOpenChange).toHaveBeenCalledWith(false);
    });
});

describe('RequestDelegationSheet isian Berlaku sampai (PK-65b)', () => {
    it('PK-65b: tanggal terisi tetapi "Jam" kosong: requested_valid_until terkirim kosong (server yang menolak)', () => {
        renderSheet([MAKASSAR]);

        fireEvent.click(screen.getByLabelText('Berlaku sampai'));
        fireEvent.click(dayButton('20 November 2036'));
        expect(screen.getByLabelText('Berlaku sampai').textContent).toBe(
            '20 Nov 2036',
        );
        submit();

        expect(post.mock.calls[0][1].requested_valid_until).toBe('');
    });

    it('PK-65b: tanggal dan jam terisi: requested_valid_until terkirim ber-offset zona cabang', () => {
        renderSheet([MAKASSAR]);

        fireEvent.click(screen.getByLabelText('Berlaku sampai'));
        fireEvent.click(dayButton('20 November 2036'));
        fireEvent.change(screen.getByLabelText('Jam'), {
            target: { value: '17:00' },
        });
        submit();

        expect(post.mock.calls[0][1].requested_valid_until).toBe(
            '2036-11-20T17:00:00+08:00',
        );
    });
});
