import {
    act,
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

import { staffFollowUp } from '@/test-support/follow-ups/follow-up-fixture';
import { FollowUpSheet } from '@/components/follow-ups/follow-up-sheet';

const post = vi.hoisted(() => vi.fn());
const patch = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({ router: { post, patch } }));

// Harapan: kontrak D-188 (POST `staff.visits.follow-ups.store` body {due_on, note}; PATCH `staff.follow-ups.update` {due_on?,
// note?}; 422 key `due_on` "Tanggal kontrol tidak boleh sebelum hari ini." / "Isi tanggal kontrol atau saran kontrol."; toast
// dari flash server), design/04-components/01-buttons-forms.md §3, §5 (label di atas, "(opsional)", galat di bawah field + aria-invalid/aria-describedby, fokus
// ke galat pertama), design/04-components/05-overlays-feedback.md §2 (sheet; "Kembali" + "Simpan"), design/05-ux-writing.md §15.1 (zona cabang), keputusan D-190 (b)(d): judul
// "Tambah/Ubah jadwal kontrol {nama}", isian tanggal berkalender tanpa batas di browser, teks bantuan menyebut zona, tanpa validasi klien.
const onOpenChange = vi.fn();

beforeEach(() => {
    // 2036-11-10 17:00 UTC = Rabu 11 November 01.00 WITA, tetapi masih Selasa 10 November di Jakarta (PK-65b: kalender membuka bulan ini).
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(new Date('2036-11-10T17:00:00Z'));
    vi.stubGlobal('matchMedia', () => ({
        matches: false,
        addEventListener: () => {},
        removeEventListener: () => {},
    }));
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
    patch.mockReset();
    onOpenChange.mockReset();
    vi.unstubAllGlobals();
});

function renderSheet(followUp: ReturnType<typeof staffFollowUp> | null = null) {
    return render(
        <FollowUpSheet
            visitId={12}
            patientName="Siti Aminah"
            branchTimezone="Asia/Makassar"
            followUp={followUp}
            open
            onOpenChange={onOpenChange}
            onCloseAutoFocus={() => {}}
        />,
    );
}

function field(id: string): HTMLInputElement {
    return document.getElementById(id) as HTMLInputElement;
}

describe('FollowUpSheet (D-188, D-190 b/d)', () => {
    it('tambah: judul menyebut pasien, dua field opsional, teks bantuan berzona, tombol kalender tanpa batas, "Kembali" + "Simpan"', () => {
        renderSheet();

        expect(
            screen.getByText('Tambah jadwal kontrol Siti Aminah'),
        ).not.toBeNull();
        expect(screen.getByLabelText('Tanggal kontrol (opsional)')).toBe(
            field('due_on'),
        );
        expect(field('due_on').tagName).toBe('BUTTON');
        expect(field('due_on').textContent).toBe('Pilih tanggal');
        expect(document.querySelector('input[type="date"]')).toBeNull();
        expect(screen.getByLabelText('Saran kontrol (opsional)').tagName).toBe(
            'TEXTAREA',
        );
        expect(
            screen.getByText(
                'Isi tanggal kontrol, saran kontrol, atau keduanya. Tanggal mengikuti waktu setempat cabang (WITA).',
            ).id,
        ).toBe('due_on-help');
        expect(field('due_on').getAttribute('aria-describedby')).toBe(
            'due_on-help',
        );
        expect(screen.getByRole('button', { name: 'Kembali' })).not.toBeNull();
        expect(screen.getByRole('button', { name: 'Simpan' })).not.toBeNull();
    });

    it('tambah: kosong dikirim null ke staff.visits.follow-ups.store; isi dikirim apa adanya', () => {
        renderSheet();

        fireEvent.click(screen.getByRole('button', { name: 'Simpan' }));
        expect(post).toHaveBeenCalledWith(
            '/staff/visits/12/follow-ups',
            { due_on: null, note: null },
            expect.anything(),
        );

        fireEvent.click(field('due_on'));
        fireEvent.click(
            screen.getAllByRole('button', {
                name: /(^|, )18 November 2036(,|$)/,
            })[0],
        );
        fireEvent.change(field('note'), {
            target: { value: 'Kontrol tambalan.' },
        });
        fireEvent.click(screen.getByRole('button', { name: 'Simpan' }));
        expect(post).toHaveBeenLastCalledWith(
            '/staff/visits/12/follow-ups',
            { due_on: '2036-11-18', note: 'Kontrol tambalan.' },
            expect.anything(),
        );
    });

    it('ubah: judul "Ubah jadwal kontrol {nama}", nilai terisi, PATCH staff.follow-ups.update hanya due_on + note', () => {
        renderSheet(staffFollowUp());

        expect(
            screen.getByText('Ubah jadwal kontrol Siti Aminah'),
        ).not.toBeNull();
        expect(field('due_on').textContent).toBe('18 Nov 2036');
        expect(field('note').value).toBe('Kontrol tambalan gigi geraham kiri.');

        fireEvent.change(field('note'), { target: { value: '' } });
        fireEvent.click(screen.getByRole('button', { name: 'Simpan' }));
        expect(patch).toHaveBeenCalledWith(
            '/staff/follow-ups/4',
            { due_on: '2036-11-18', note: null, base_version: 1 },
            expect.anything(),
        );
        expect(post).not.toHaveBeenCalled();
    });

    it('422: pesan server di bawah field, aria-invalid + aria-describedby ke galat, fokus ke field; sukses menutup sheet', () => {
        renderSheet();

        fireEvent.click(screen.getByRole('button', { name: 'Simpan' }));
        const options = post.mock.calls[0][2];
        act(() => {
            options.onStart();
            options.onError({
                due_on: 'Tanggal kontrol tidak boleh sebelum hari ini.',
            });
            options.onFinish();
        });

        expect(
            screen.getByText('Tanggal kontrol tidak boleh sebelum hari ini.'),
        ).not.toBeNull();
        expect(field('due_on').getAttribute('aria-invalid')).toBe('true');
        // design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis: galat lalu bantuan, bantuan tetap di DOM.
        expect(field('due_on').getAttribute('aria-describedby')).toBe(
            'due_on-error due_on-help',
        );
        expect(document.getElementById('due_on-help')).not.toBeNull();
        expect(document.activeElement).toBe(field('due_on'));

        act(() => {
            options.onSuccess();
        });
        expect(onOpenChange).toHaveBeenCalledWith(false);
    });
});

function dateButton(): HTMLButtonElement {
    return document.getElementById('due_on') as HTMLButtonElement;
}

function dayButton(label: string): HTMLButtonElement {
    return screen.getAllByRole('button', {
        name: new RegExp(`(^|, )${label}(,|$)`),
    })[0] as HTMLButtonElement;
}

// PK-65b, design/04-components/01-buttons-forms.md §9 dan D-761: "Tanggal kontrol (opsional)" adalah `DateField` terkendali dengan zona cabang
// (`branchTimezone`), opsional ("Hapus tanggal"), tanpa batas di browser (D-190 b: server penentu). Nilai terkirim tetap `Y-m-d` atau `null`.
describe('FollowUpSheet isian tanggal (PK-65b)', () => {
    it('PK-65b: tambah: tombol kalender ber-id due_on, label persis "Tanggal kontrol (opsional)", teks "Pilih tanggal", tanpa "Hapus tanggal" bila kosong', () => {
        renderSheet();

        expect(dateButton().tagName).toBe('BUTTON');
        expect(document.querySelector('label[for="due_on"]')?.textContent).toBe(
            'Tanggal kontrol (opsional)',
        );
        expect(dateButton().textContent).toBe('Pilih tanggal');
        expect(document.querySelector('input[type="date"]')).toBeNull();

        fireEvent.click(dateButton());

        expect(
            document.querySelector('[data-slot="popover-content"]'),
        ).not.toBeNull();
        expect(screen.queryByText('Hapus tanggal')).toBeNull();
    });

    it('PK-65b: ubah: nilai tampil "d MMM yyyy" dan tetap terkirim Y-m-d', () => {
        renderSheet(staffFollowUp());

        expect(dateButton().textContent).toBe('18 Nov 2036');

        fireEvent.click(screen.getByRole('button', { name: 'Simpan' }));
        expect(patch).toHaveBeenCalledWith(
            '/staff/follow-ups/4',
            expect.objectContaining({ due_on: '2036-11-18' }),
            expect.anything(),
        );
    });

    it('PK-65b: memilih hari mengirim Y-m-d yang sama dengan isian lama', () => {
        renderSheet();

        fireEvent.click(dateButton());
        fireEvent.click(dayButton('18 November 2036'));
        fireEvent.click(screen.getByRole('button', { name: 'Simpan' }));

        expect(dateButton().textContent).toBe('18 Nov 2036');
        expect(post).toHaveBeenCalledWith(
            '/staff/visits/12/follow-ups',
            { due_on: '2036-11-18', note: null },
            expect.anything(),
        );
    });

    it('PK-65b: tanpa batas di browser: hari yang sudah lewat aktif, bisa dipilih, dan terkirim (server yang menolak, D-190 b)', () => {
        renderSheet();

        fireEvent.click(dateButton());
        expect(dayButton('3 November 2036').disabled).toBe(false);
        fireEvent.click(dayButton('3 November 2036'));
        fireEvent.click(screen.getByRole('button', { name: 'Simpan' }));

        expect(post).toHaveBeenCalledWith(
            '/staff/visits/12/follow-ups',
            { due_on: '2036-11-03', note: null },
            expect.anything(),
        );
    });

    it('PK-65b: opsional: "Hapus tanggal" mengosongkan, teks kembali "Pilih tanggal", dan terkirim null', () => {
        renderSheet(staffFollowUp());

        fireEvent.click(dateButton());
        fireEvent.click(screen.getByText('Hapus tanggal'));

        expect(dateButton().textContent).toBe('Pilih tanggal');
        fireEvent.click(screen.getByRole('button', { name: 'Simpan' }));
        expect(patch).toHaveBeenCalledWith(
            '/staff/follow-ups/4',
            {
                due_on: null,
                note: 'Kontrol tambalan gigi geraham kiri.',
                base_version: 1,
            },
            expect.anything(),
        );
    });

    it('PK-65b: "hari ini" kalender mengikuti zona cabang (Makassar: Rabu 11, bukan Selasa 10)', () => {
        renderSheet(staffFollowUp());

        fireEvent.click(dateButton());

        expect(
            document
                .querySelector('td[data-today="true"]')
                ?.getAttribute('data-day'),
        ).toBe('2036-11-11');
    });

    it('PK-65b: Esc menutup kalender saja: sheet tetap terbuka dan fokus kembali ke tombol tanggal', async () => {
        renderSheet(staffFollowUp());

        fireEvent.click(dateButton());
        fireEvent.keyDown(document.activeElement ?? document.body, {
            key: 'Escape',
        });

        expect(
            document.querySelector('[data-slot="popover-content"]'),
        ).toBeNull();
        expect(document.querySelector('[role="dialog"]')).not.toBeNull();
        expect(onOpenChange).not.toHaveBeenCalled();
        await waitFor(() => expect(document.activeElement).toBe(dateButton()));
    });
});

const VERSION_CONFLICT =
    'Catatan sudah diubah orang lain. Salin isian Anda bila masih diperlukan, lalu muat ulang.';
const UNCERTAIN =
    'Belum pasti tersimpan. Salin isian Anda bila masih diperlukan, lalu muat ulang untuk memeriksanya.';

function savedPage(followUpId: number) {
    return {
        flash: {
            saved_version: {
                kind: 'follow_up',
                visit_id: 12,
                tooth_number: null,
                follow_up_id: followUpId,
                version: 4,
            },
        },
    };
}

const conflict = () =>
    document.querySelector<HTMLElement>('[data-test="follow-up-status-error"]');

// Harapan: domains/06-clinical-records/spec.md §4.18, backend.md §3.5, ui.md §2.3 (D-985): ubah mengirim versi baris yang
// disalin saat sheet dibuka; tambah tidak; ditolak atau belum pasti → sheet tetap terbuka dengan "Muat ulang".
describe('FollowUpSheet: versi yang dipegang (PK-40, D-985)', () => {
    function save() {
        fireEvent.click(screen.getByRole('button', { name: 'Simpan' }));
    }

    it('ubah mengirim versi baris; tolakan tampil, isian tetap, sheet tetap terbuka', () => {
        renderSheet(staffFollowUp({ version: 3 }));
        fireEvent.change(field('note'), {
            target: { value: 'Ketikan dokter.' },
        });
        save();

        expect(patch.mock.calls[0][1]).toMatchObject({ base_version: 3 });
        act(() => {
            patch.mock.calls[0][2].onStart();
            patch.mock.calls[0][2].onError({ base_version: VERSION_CONFLICT });
            patch.mock.calls[0][2].onFinish();
        });
        expect(conflict()?.textContent).toBe(`${VERSION_CONFLICT}Muat ulang`);
        expect(document.activeElement).toBe(conflict());
        expect(field('note').value).toBe('Ketikan dokter.');
        expect(onOpenChange).not.toHaveBeenCalled();
    });

    it('sukses tanpa saved_version yang cocok tidak menutup sheet; yang cocok menutupnya', () => {
        renderSheet(staffFollowUp());
        save();
        act(() => {
            patch.mock.calls[0][2].onSuccess(savedPage(99));
        });

        expect(onOpenChange).not.toHaveBeenCalled();
        expect(conflict()?.textContent).toBe(`${UNCERTAIN}Muat ulang`);

        save();
        act(() => {
            patch.mock.calls[1][2].onStart();
            patch.mock.calls[1][2].onSuccess(savedPage(4));
        });
        expect(patch.mock.calls[1][1]).toMatchObject({ base_version: 1 });
        expect(onOpenChange).toHaveBeenCalledWith(false);
    });
});
