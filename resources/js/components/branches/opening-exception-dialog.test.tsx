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

import { OpeningExceptionDialog } from '@/components/branches/opening-exception-dialog';
import type { OpeningException } from '@/components/branches/opening-hours-types';

const router = vi.hoisted(() => ({ post: vi.fn(), patch: vi.fn() }));

vi.mock('@inertiajs/react', () => ({ router }));

// PK-15, D-621, D-622 (design/04-components/05-overlays-feedback.md §1, design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis): dialog
// tambah/ubah pengecualian — Tanggal (type=date), Jenis (Tutup / Buka lebih lama), Jam buka dan Jam tutup hanya untuk "Buka lebih lama",
// Keterangan opsional (maks 255), satu tombol utama "Simpan pengecualian"; galat dan bantuan ditautkan aria-describedby dengan urutan galat lalu bantuan.
const EXCEPTION: OpeningException = {
    id: 12,
    date: '2026-12-30',
    is_closed: false,
    opens_at: '07:00',
    closes_at: '20:00',
    reason: 'Perpanjang',
    is_past: false,
};
const onSaved = vi.fn();
const onOpenChange = vi.fn();

beforeEach(() => {
    // 2026-12-17 20:00 UTC = Jumat 18 Desember 2026 04.00 WITA, tetapi masih Kamis 17 Desember di zona klinik Asia/Jakarta (PK-65b).
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(new Date('2026-12-17T20:00:00Z'));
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
    cleanup();
    router.post.mockReset();
    router.patch.mockReset();
    onSaved.mockReset();
    onOpenChange.mockReset();
    vi.unstubAllGlobals();
    vi.useRealTimers();
});

/** Hari di kalender terbuka menurut namanya, mis. "25 Desember 2026"; hari di tepi bulan tampil dua kali, kemunculan pertama dipakai. */
function dayButton(label: string): HTMLButtonElement {
    return screen.getAllByRole('button', {
        name: new RegExp(`(^|, )${label}(,|$)`),
    })[0] as HTMLButtonElement;
}

function renderDialog(exception: OpeningException | null = null) {
    return render(
        <OpeningExceptionDialog
            branch={{ id: 4, name: 'Cabang Alpha' }}
            timezone="Asia/Makassar"
            exception={exception}
            open
            onOpenChange={onOpenChange}
            onSaved={onSaved}
            onCloseAutoFocus={() => {}}
        />,
    );
}

describe('OpeningExceptionDialog (D-621)', () => {
    // design/04-components/01-buttons-forms.md §2 (segmented control): pilihan "Jenis" memakai segmen pil seperti dialog pindah akun dan filter laporan;
    // pilihan aktif mengganti latar dan warna teks, tidak hanya latar pucat.
    it('"Jenis" memakai segmen pil: trek muted membulat dan pilihan aktif berlatar warna tab aktif dengan teks terang', () => {
        renderDialog();

        const closed = screen.getByRole('radio', { name: 'Tutup' });
        const group = closed.parentElement!;

        expect(group.className).toContain('rounded-full');
        expect(group.className).toContain('bg-muted');
        [
            closed,
            screen.getByRole('radio', { name: 'Buka lebih lama' }),
        ].forEach((item) => {
            expect(item.className).toContain('rounded-full');
            expect(item.className).toContain('data-[state=on]:bg-tab-active');
            expect(item.className).toContain(
                'data-[state=on]:text-primary-foreground',
            );
        });
    });

    it('tambah: judul, isian Tanggal berupa tombol kalender kosong, Jenis Tutup terpilih, tanpa isian jam, Keterangan opsional, satu tombol utama', () => {
        renderDialog();

        expect(
            screen.getByRole('dialog', { name: 'Tambah pengecualian' }),
        ).not.toBeNull();
        const date = screen.getByLabelText('Tanggal');

        expect(date.tagName).toBe('BUTTON');
        expect(date.id).toBe('date');
        expect(date.textContent).toBe('Pilih tanggal');
        expect(document.querySelector('input[type="date"]')).toBeNull();
        expect(
            screen
                .getByRole('radio', { name: 'Tutup' })
                .getAttribute('aria-checked'),
        ).toBe('true');
        expect(
            screen
                .getByRole('radio', { name: 'Buka lebih lama' })
                .getAttribute('aria-checked'),
        ).toBe('false');
        expect(screen.queryByLabelText('Jam buka')).toBeNull();
        expect(screen.queryByLabelText('Jam tutup')).toBeNull();
        expect(
            screen.getByLabelText(/Keterangan/).getAttribute('maxlength'),
        ).toBe('255');
        expect(screen.getByText(/opsional/)).not.toBeNull();
        expect(
            screen.getByRole('button', { name: 'Simpan pengecualian' }),
        ).not.toBeNull();
    });

    it('memilih "Buka lebih lama" menampilkan Jam buka dan Jam tutup sebagai isian teks numerik 24 jam', () => {
        renderDialog();

        fireEvent.click(screen.getByRole('radio', { name: 'Buka lebih lama' }));

        expect(screen.getByLabelText('Jam buka').getAttribute('type')).toBe(
            'text',
        );
        expect(screen.getByLabelText('Jam tutup').getAttribute('type')).toBe(
            'text',
        );
        expect(
            screen.getByLabelText('Jam buka').getAttribute('inputmode'),
        ).toBe('numeric');
    });

    it('tambah tutup: POST admin/branches/{id}/opening-exceptions dengan jam null', () => {
        renderDialog();

        fireEvent.click(screen.getByLabelText('Tanggal'));
        fireEvent.click(dayButton('25 Desember 2026'));
        fireEvent.change(screen.getByLabelText(/Keterangan/), {
            target: { value: 'Natal' },
        });
        fireEvent.click(
            screen.getByRole('button', { name: 'Simpan pengecualian' }),
        );

        expect(router.post).toHaveBeenCalledTimes(1);
        const [url, data] = router.post.mock.calls[0];
        expect(url).toBe('/admin/branches/4/opening-exceptions');
        expect(data).toEqual({
            date: '2026-12-25',
            is_closed: true,
            opens_at: null,
            closes_at: null,
            reason: 'Natal',
        });
    });

    it('ubah: judul "Ubah pengecualian", terisi dari baris, PATCH ke admin/branches/{id}/opening-exceptions/{id}', () => {
        renderDialog(EXCEPTION);

        expect(
            screen.getByRole('dialog', { name: 'Ubah pengecualian' }),
        ).not.toBeNull();
        expect(screen.getByLabelText('Tanggal').textContent).toBe(
            '30 Des 2026',
        );
        expect(
            screen
                .getByRole('radio', { name: 'Buka lebih lama' })
                .getAttribute('aria-checked'),
        ).toBe('true');
        expect(
            (screen.getByLabelText('Jam buka') as HTMLInputElement).value,
        ).toBe('07.00');
        fireEvent.click(
            screen.getByRole('button', { name: 'Simpan pengecualian' }),
        );

        const [url, data] = router.patch.mock.calls[0];
        expect(url).toBe('/admin/branches/4/opening-exceptions/12');
        expect(data).toEqual({
            date: '2026-12-30',
            is_closed: false,
            opens_at: '07:00',
            closes_at: '20:00',
            reason: 'Perpanjang',
        });
    });

    it('sukses menutup dialog dan memanggil onSaved', () => {
        renderDialog();
        fireEvent.click(
            screen.getByRole('button', { name: 'Simpan pengecualian' }),
        );

        router.post.mock.calls[0][2].onSuccess();

        expect(onSaved).toHaveBeenCalledTimes(1);
        expect(onOpenChange).toHaveBeenCalledWith(false);
    });

    it('galat per kolom tampil di bawah isian, aria-invalid, dan aria-describedby berurutan galat lalu bantuan', async () => {
        renderDialog(EXCEPTION);
        fireEvent.click(
            screen.getByRole('button', { name: 'Simpan pengecualian' }),
        );

        router.patch.mock.calls[0][2].onError({
            date: 'Tanggal sudah dipakai.',
            opens_at:
                'Jam buka lebih lama harus mencakup jam buka mingguan hari itu dan lebih panjang darinya.',
        });

        const date = screen.getByLabelText('Tanggal');
        expect(
            await screen.findByText('Tanggal sudah dipakai.'),
        ).not.toBeNull();
        expect(date.getAttribute('aria-invalid')).toBe('true');
        expect(date.getAttribute('aria-describedby')).toBe('date-error');
        const opens = screen.getByLabelText('Jam buka');
        expect(opens.getAttribute('aria-invalid')).toBe('true');
        expect(opens.getAttribute('aria-describedby')).toBe(
            'opens_at-error opens_at-help',
        );
        expect(document.getElementById('opens_at-help')?.textContent).toMatch(
            /jam buka mingguan/,
        );
    });

    it('tanpa galat aria-describedby hanya menunjuk bantuan', () => {
        renderDialog(EXCEPTION);

        expect(
            screen.getByLabelText('Jam buka').getAttribute('aria-describedby'),
        ).toBe('opens_at-help');
    });
    it('Keterangan memuat petunjuk privasi baku (design/05-ux-writing.md §14.3) yang ditautkan aria-describedby berurutan galat lalu bantuan', async () => {
        renderDialog();

        const reason = screen.getByLabelText(/Keterangan/);
        expect(document.getElementById('reason-hint')?.textContent).toBe(
            'Jangan menulis NIK, alamat, atau data medis.',
        );
        expect(reason.getAttribute('aria-describedby')).toBe('reason-hint');

        fireEvent.click(
            screen.getByRole('button', { name: 'Simpan pengecualian' }),
        );
        router.post.mock.calls[0][2].onError({
            reason: 'Keterangan tidak boleh lebih dari 255 karakter.',
        });

        expect(
            await screen.findByText(
                'Keterangan tidak boleh lebih dari 255 karakter.',
            ),
        ).not.toBeNull();
        expect(reason.getAttribute('aria-describedby')).toBe(
            'reason-error reason-hint',
        );
    });
});

// PK-65b, design/04-components/01-buttons-forms.md §9 (isian tanggal dan jam di formulir) dan D-761: "Tanggal" adalah `DateField` (zona = zona cabang
// dari sheet jam buka), "Jam buka" dan "Jam tutup" adalah `TimeInput`. Nilai terkirim, label, dan galat tidak berubah.
describe('OpeningExceptionDialog isian tanggal dan jam (PK-65b)', () => {
    function dateButton(): HTMLButtonElement {
        return document.getElementById('date') as HTMLButtonElement;
    }

    it('PK-65b: Tanggal adalah tombol kalender ber-id date dengan label "Tanggal" dan teks "Pilih tanggal" saat kosong', () => {
        renderDialog();

        expect(dateButton().tagName).toBe('BUTTON');
        expect(dateButton().textContent).toBe('Pilih tanggal');
        expect(document.getElementById('date-label')?.textContent).toBe(
            'Tanggal',
        );
        expect(document.querySelector('input[type="date"]')).toBeNull();
    });

    it('PK-65b: ubah: tanggal baris tampil "d MMM yyyy" dan tetap terkirim sebagai Y-m-d', () => {
        renderDialog(EXCEPTION);

        expect(dateButton().textContent).toBe('30 Des 2026');
        fireEvent.click(
            screen.getByRole('button', { name: 'Simpan pengecualian' }),
        );

        expect(router.patch.mock.calls[0][1].date).toBe('2026-12-30');
    });

    it('PK-65b: memilih hari di kalender mengirim Y-m-d yang sama dengan isian lama', () => {
        renderDialog();

        fireEvent.click(dateButton());
        fireEvent.click(dayButton('25 Desember 2026'));
        fireEvent.click(
            screen.getByRole('button', { name: 'Simpan pengecualian' }),
        );

        expect(router.post.mock.calls[0][1].date).toBe('2026-12-25');
        expect(dateButton().textContent).toBe('25 Des 2026');
    });

    it('PK-65b: tanpa batas baru: hari kemarin pun bisa dipilih, server penentu', () => {
        renderDialog();

        fireEvent.click(dateButton());

        expect(dayButton('1 Desember 2026').disabled).toBe(false);
    });

    it('PK-65b: "hari ini" kalender mengikuti zona cabang (Makassar sudah Jumat 18, bukan Kamis 17)', () => {
        renderDialog();

        fireEvent.click(dateButton());

        expect(
            document
                .querySelector('td[data-today="true"]')
                ?.getAttribute('data-day'),
        ).toBe('2026-12-18');
    });

    it('PK-65b: tanggal bukan opsional: tanpa "Hapus tanggal" walau sudah terisi', () => {
        renderDialog(EXCEPTION);

        fireEvent.click(dateButton());

        expect(
            document.querySelector('[data-slot="popover-content"]'),
        ).not.toBeNull();
        expect(screen.queryByText('Hapus tanggal')).toBeNull();
    });

    it('PK-65b: galat tanggal memberi aria-invalid pada tombol dan fokus pertama jatuh ke tombol', async () => {
        renderDialog();
        fireEvent.click(
            screen.getByRole('button', { name: 'Simpan pengecualian' }),
        );

        router.post.mock.calls[0][2].onStart();
        router.post.mock.calls[0][2].onError({ date: 'Tanggal wajib diisi.' });
        router.post.mock.calls[0][2].onFinish();

        expect(await screen.findByText('Tanggal wajib diisi.')).not.toBeNull();
        expect(dateButton().getAttribute('aria-invalid')).toBe('true');
        expect(dateButton().getAttribute('aria-describedby')).toBe(
            'date-error',
        );
        await waitFor(() => expect(document.activeElement).toBe(dateButton()));
    });

    it('PK-65b: Esc menutup kalender saja: dialog tetap terbuka dan fokus kembali ke tombol tanggal', async () => {
        renderDialog(EXCEPTION);

        fireEvent.click(dateButton());
        expect(
            document.querySelector('[data-slot="popover-content"]'),
        ).not.toBeNull();

        fireEvent.keyDown(document.activeElement ?? document.body, {
            key: 'Escape',
        });

        expect(
            document.querySelector('[data-slot="popover-content"]'),
        ).toBeNull();
        expect(
            screen.getByRole('dialog', { name: 'Ubah pengecualian' }),
        ).not.toBeNull();
        expect(onOpenChange).not.toHaveBeenCalled();
        await waitFor(() => expect(document.activeElement).toBe(dateButton()));
    });

    it('PK-65b, D-766: Jam buka dan Jam tutup berikon Clock, teks numerik 24 jam, tanpa tampilan bawaan peramban, nilai terkirim sama', () => {
        renderDialog(EXCEPTION);

        for (const label of ['Jam buka', 'Jam tutup']) {
            const input = screen.getByLabelText(label) as HTMLInputElement;

            expect(input.type).toBe('text');
            expect(input.getAttribute('inputmode')).toBe('numeric');
            expect(input.hasAttribute('step')).toBe(false);
            expect(input.className).toContain('tabular-nums');
            expect(
                input
                    .parentElement!.querySelector('svg')
                    ?.getAttribute('class'),
            ).toContain('lucide-clock');
        }

        fireEvent.change(screen.getByLabelText('Jam tutup'), {
            target: { value: '21:15' },
        });
        fireEvent.click(
            screen.getByRole('button', { name: 'Simpan pengecualian' }),
        );

        expect(router.patch.mock.calls[0][1]).toMatchObject({
            opens_at: '07:00',
            closes_at: '21:15',
        });
    });
});
