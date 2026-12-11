import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import type { QueueAppointment } from '@/components/queue/queue-options';
import { QueueReorderPanel } from '@/components/queue/queue-reorder-panel';

const post = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({ router: { post } }));

// Harapan dari domains/05-queue/ui.md §3 (mode "Atur urutan": tombol naik/turun per baris, bisa keyboard, alasan wajib sebelum
// simpan, tanpa drag-and-drop), domains/05-queue/backend.md §2 D-153 (body `{ordered_appointment_ids, reason}` seluruh daftar,
// frontend tidak menghitung sort_order; galat `reason` di field, `ordered_appointment_ids`/`.N` di mode reorder; toast
// sukses dari server), design/04-components/01-buttons-forms.md §5 (label, galat di bawah field + fokus), design/05-ux-writing.md §4 ("Kembali", bukan "Batal") dan
// teks D-154 butir 5–6.
const onClose = vi.fn();

afterEach(() => {
    cleanup();
    post.mockReset();
    onClose.mockReset();
});

const NO_ACTIONS = {
    check_in: false,
    call: false,
    complete: false,
    mark_no_show: false,
    restore: false,
};

function row(id: number, status: string, name: string): QueueAppointment {
    return {
        id,
        queue_number: id,
        sort_order: id,
        patient_name: name,
        medical_record_number: `RM-2026-0000${id}`,
        status,
        status_label: status === 'waiting' ? 'Menunggu' : 'Terdaftar',
        approved_at: null,
        checked_in_at: null,
        visit_url: null,
        actions: NO_ACTIONS,
    };
}

const ROWS = [
    row(1, 'in_service', 'Cici Rahma'),
    row(2, 'waiting', 'Budi Santoso'),
    row(3, 'registered', 'Ani Lestari'),
    row(4, 'registered', 'Dodi Pratama'),
];

function renderPanel() {
    return render(
        <QueueReorderPanel
            sessionId={9}
            appointments={ROWS}
            appointmentIds={[2, 3, 4]}
            onClose={onClose}
        />,
    );
}

function order(): string[] {
    return [...document.querySelectorAll('[data-test^="reorder-row-"]')].map(
        (element) => element.getAttribute('data-test') ?? '',
    );
}

function button(name: string): HTMLButtonElement {
    return screen.getByRole('button', { name }) as HTMLButtonElement;
}

describe('QueueReorderPanel isi (domains/05-queue/ui.md §3, D-153, D-154 butir 5–6)', () => {
    it('judul "Atur urutan", teks bantuan, hanya baris appointment_ids berurutan dengan nomor, nama, No. RM, dan badge', () => {
        renderPanel();

        expect(
            screen.getByRole('heading', { level: 2, name: 'Atur urutan' }),
        ).not.toBeNull();
        expect(
            screen.getByText(
                'Pindahkan pasien dengan tombol naik atau turun. Nomor antrean tidak berubah. Pasien yang sedang diperiksa, selesai, atau tidak hadir tidak ikut diatur.',
            ),
        ).not.toBeNull();
        expect(order()).toEqual([
            'reorder-row-2',
            'reorder-row-3',
            'reorder-row-4',
        ]);
        expect(screen.queryByText('Cici Rahma')).toBeNull();

        const first = document.querySelector('[data-test="reorder-row-2"]');
        expect(first?.textContent).toContain('Budi Santoso');
        expect(first?.textContent).toContain('No. RM RM-2026-00002');
        expect(first?.textContent).toContain('Menunggu');
        expect(
            first?.querySelector('[data-test="reorder-number-2"]')?.className,
        ).toContain('tabular-nums');
    });

    it('tombol ikon "Naikkan {nama}"/"Turunkan {nama}" per baris; ujung atas/bawah nonaktif; ukuran 44px ponsel / 40px tablet', () => {
        renderPanel();

        expect(button('Naikkan Budi Santoso').disabled).toBe(true);
        expect(button('Turunkan Budi Santoso').disabled).toBe(false);
        expect(button('Naikkan Dodi Pratama').disabled).toBe(false);
        expect(button('Turunkan Dodi Pratama').disabled).toBe(true);
        expect(button('Naikkan Ani Lestari').className).toContain('size-11');
        expect(button('Naikkan Ani Lestari').className).toContain('md:size-10');
        expect(
            button('Naikkan Ani Lestari')
                .querySelector('svg')
                ?.getAttribute('class'),
        ).toContain('lucide-chevron-up');
    });

    it('field "Alasan perubahan urutan" tanpa placeholder, maks 255; tombol "Kembali" outline dan "Simpan urutan" utama', () => {
        renderPanel();

        const field = screen.getByLabelText('Alasan perubahan urutan');
        expect(field.getAttribute('maxlength')).toBe('255');
        expect(field.getAttribute('placeholder')).toBeNull();
        expect(button('Kembali').getAttribute('data-variant')).toBe('outline');
        expect(button('Simpan urutan').getAttribute('data-variant')).toBe(
            'default',
        );
        expect(screen.queryByRole('button', { name: 'Batal' })).toBeNull();
    });
});

describe('QueueReorderPanel memindah (domains/05-queue/ui.md §3, design/06-accessibility.md §Fokus keyboard, D-154 butir 5)', () => {
    it('naik/turun mengubah urutan, fokus tetap di tombol baris yang dipindah, pengumuman posisi untuk pembaca layar', () => {
        renderPanel();

        const up = button('Naikkan Dodi Pratama');
        up.focus();
        fireEvent.click(up);

        expect(order()).toEqual([
            'reorder-row-2',
            'reorder-row-4',
            'reorder-row-3',
        ]);
        expect(document.activeElement).toBe(button('Naikkan Dodi Pratama'));
        const status = document.querySelector(
            '[data-test="reorder-announcement"]',
        );
        expect(status?.getAttribute('aria-live')).toBe('polite');
        expect(status?.textContent).toBe(
            'Dodi Pratama dipindah ke posisi 2 dari 3.',
        );
    });

    it('sampai ujung atas, tombol naik nonaktif → fokus pindah ke tombol turun baris yang sama', () => {
        renderPanel();

        fireEvent.click(button('Naikkan Ani Lestari'));

        expect(order()[0]).toBe('reorder-row-3');
        expect(document.activeElement).toBe(button('Turunkan Ani Lestari'));
    });

    it('"Kembali" menutup mode tanpa mengirim (urutan semula dibuang)', () => {
        renderPanel();
        fireEvent.click(button('Turunkan Budi Santoso'));
        fireEvent.click(button('Kembali'));

        expect(onClose).toHaveBeenCalledWith(false);
        expect(post).not.toHaveBeenCalled();
    });
});

describe('QueueReorderPanel simpan (D-153, D-154 butir 6)', () => {
    function save(reason = 'Pasien lansia didahulukan') {
        fireEvent.change(screen.getByLabelText('Alasan perubahan urutan'), {
            target: { value: reason },
        });
        fireEvent.click(button('Simpan urutan'));

        return post.mock.calls[post.mock.calls.length - 1][2];
    }

    it('POST /staff/queue/{sesi}/reorder dengan seluruh daftar ID urutan baru + alasan, preserveScroll', () => {
        renderPanel();
        fireEvent.click(button('Naikkan Dodi Pratama'));
        save();

        expect(post).toHaveBeenCalledTimes(1);
        expect(post.mock.calls[0][0]).toBe('/staff/queue/9/reorder');
        expect(post.mock.calls[0][1]).toEqual({
            ordered_appointment_ids: [2, 4, 3],
            reason: 'Pasien lansia didahulukan',
        });
        expect(post.mock.calls[0][2]).toMatchObject({ preserveScroll: true });
    });

    it('alasan kosong tetap dikirim (validasi di server, tanpa validasi klien ganda)', () => {
        renderPanel();
        save('');

        expect(post.mock.calls[0][1]).toEqual({
            ordered_appointment_ids: [2, 3, 4],
            reason: '',
        });
    });

    it('memproses: tombol simpan, Kembali, dan naik/turun nonaktif; sukses → onClose(true)', () => {
        renderPanel();
        const options = save();

        act(() => {
            options.onStart();
        });
        // Spinner ikut menamai tombol saat memproses (pola dialog lain: nama regex).
        expect(
            (
                screen.getByRole('button', {
                    name: /Simpan urutan/,
                }) as HTMLButtonElement
            ).disabled,
        ).toBe(true);
        expect(button('Kembali').disabled).toBe(true);
        expect(button('Turunkan Budi Santoso').disabled).toBe(true);

        act(() => {
            options.onSuccess();
            options.onFinish();
        });

        expect(onClose).toHaveBeenCalledWith(true);
    });

    it('galat 422 reason → pesan di bawah field, terhubung, fokus ke field; mode tetap terbuka', () => {
        renderPanel();
        const options = save('');

        act(() => {
            options.onStart();
            options.onError({ reason: 'Alasan wajib diisi.' });
            options.onFinish();
        });

        const field = screen.getByLabelText('Alasan perubahan urutan');
        expect(document.getElementById('reason-error')?.textContent).toBe(
            'Alasan wajib diisi.',
        );
        expect(field.getAttribute('aria-invalid')).toBe('true');
        expect(field.getAttribute('aria-describedby')).toBe('reason-error');
        expect(document.activeElement).toBe(field);
        expect(
            document.querySelector('[data-test="reorder-error"]'),
        ).toBeNull();
        expect(onClose).not.toHaveBeenCalled();
    });

    it('galat 422 ordered_appointment_ids (atau item .N) → alert danger "Urutan tidak dapat disimpan" + pesan server', () => {
        renderPanel();
        const options = save();
        const message =
            'Urutan antrean tidak valid atau sudah berubah. Muat ulang antrean lalu coba lagi.';

        act(() => {
            options.onStart();
            options.onError({ 'ordered_appointment_ids.1': message });
            options.onFinish();
        });

        const alert = screen.getByRole('alert');
        expect(alert.getAttribute('data-test')).toBe('reorder-error');
        expect(alert.textContent).toContain('Urutan tidak dapat disimpan');
        expect(alert.textContent).toContain(message);
        expect(onClose).not.toHaveBeenCalled();
    });
});
