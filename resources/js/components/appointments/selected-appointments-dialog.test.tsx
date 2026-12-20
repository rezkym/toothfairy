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
    resetRecipientsHook,
    recipientsHookControl,
    recipientsState,
    JOKO,
    ResizeObserverStub,
} from '@/components/whatsapp/whatsapp-test-fixtures';

import { SelectedAppointmentsDialog } from '@/components/appointments/selected-appointments-dialog';
import type { SelectedAction } from '@/components/appointments/selected-appointments-text';

const post = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({ router: { post } }));

vi.mock(
    '@/hooks/use-whatsapp-recipients',
    async () =>
        (await import('@/components/whatsapp/whatsapp-test-fixtures'))
            .recipientsHookMock,
);

// Sumber harapan: D-271 butir 2-3 (konfirmasi Batal/Lanjutkan sebelum aksi, sebagian gagal dilaporkan lewat toast flash
// server), design/04-components/05-overlays-feedback.md §1 (judul menyebut objek, satu kalimat akibat, "Kembali" + aksi, fokus awal "Kembali"), §7
// (galat bisnis/validasi = alert inline), jawaban orchestrator jalur H.
const ACTION: SelectedAction = {
    buttonLabel: 'Setujui yang dipilih',
    title: (count) => `Setujui ${count} pendaftaran?`,
    description:
        'Pendaftaran yang tidak dapat disetujui akan dilewati dan dilaporkan.',
    confirmLabel: 'Setujui',
    confirmVariant: 'default',
    url: '/staff/appointments/approve-selected',
    whatsappAction: 'approve',
};

const onOpenChange = vi.fn();
const onDone = vi.fn();

beforeEach(() => {
    vi.stubGlobal('ResizeObserver', ResizeObserverStub);
});

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
    resetRecipientsHook();
    post.mockReset();
    onOpenChange.mockReset();
    onDone.mockReset();
});

function renderDialog(action: SelectedAction = ACTION) {
    return render(
        <SelectedAppointmentsDialog
            action={action}
            ids={[4, 9, 12]}
            open
            onOpenChange={onOpenChange}
            onDone={onDone}
            onCloseAutoFocus={() => {}}
        />,
    );
}

function confirm() {
    fireEvent.click(screen.getByRole('button', { name: 'Setujui' }));
}

describe('SelectedAppointmentsDialog (D-271)', () => {
    it('judul menyebut jumlah, satu kalimat akibat, "Kembali" outline dan aksi default', () => {
        renderDialog();

        expect(screen.getByRole('dialog')).not.toBeNull();
        expect(screen.getByText('Setujui 3 pendaftaran?')).not.toBeNull();
        expect(
            screen.getByText(
                'Pendaftaran yang tidak dapat disetujui akan dilewati dan dilaporkan.',
            ),
        ).not.toBeNull();
        expect(
            screen
                .getByRole('button', { name: 'Kembali' })
                .getAttribute('data-variant'),
        ).toBe('outline');
        expect(
            screen
                .getByRole('button', { name: 'Setujui' })
                .getAttribute('data-variant'),
        ).not.toBe('destructive');
    });

    it('aksi merusak memakai tombol destructive', () => {
        renderDialog({
            ...ACTION,
            confirmLabel: 'Tandai Tidak Hadir',
            confirmVariant: 'destructive',
        });

        expect(
            screen
                .getByRole('button', { name: 'Tandai Tidak Hadir' })
                .getAttribute('data-variant'),
        ).toBe('destructive');
    });

    it('fokus awal di "Kembali"', async () => {
        renderDialog();

        await vi.waitFor(() =>
            expect(document.activeElement?.getAttribute('data-test')).toBe(
                'selected-appointments-back',
            ),
        );
    });

    it('"Kembali" menutup dialog tanpa mengirim apa pun', () => {
        renderDialog();
        fireEvent.click(screen.getByRole('button', { name: 'Kembali' }));

        expect(onOpenChange).toHaveBeenCalledWith(false);
        expect(post).not.toHaveBeenCalled();
    });

    it('aksi → POST ke url aksi dengan ids, preserveScroll', () => {
        renderDialog();
        confirm();

        expect(post).toHaveBeenCalledTimes(1);
        expect(post.mock.calls[0][0]).toBe(
            '/staff/appointments/approve-selected',
        );
        // D-856: pilihan Kirim ikut terkirim; id 12 = anggota ber-HP dengan bawaan penerima (D-848).
        expect(post.mock.calls[0][1]).toEqual({
            ids: [4, 9, 12],
            whatsapp_send: true,
            whatsapp_excluded_ids: [],
            whatsapp_recipients: { 12: 'member_and_account' },
        });
        expect(post.mock.calls[0][2].preserveScroll).toBe(true);
    });

    it('memproses: tombol aksi nonaktif dengan spinner, sukses menutup dialog dan memanggil onDone', () => {
        renderDialog();
        confirm();
        const options = post.mock.calls[0][2];

        act(() => {
            options.onStart();
        });

        const button = screen.getByRole('button', {
            name: /Setujui/,
        }) as HTMLButtonElement;
        expect(button.disabled).toBe(true);
        expect(button.querySelector('svg')).not.toBeNull();

        act(() => {
            options.onSuccess();
            options.onFinish();
        });

        expect(onOpenChange).toHaveBeenCalledWith(false);
        expect(onDone).toHaveBeenCalledTimes(1);
        expect(button.disabled).toBe(false);
    });

    it('galat validasi tampil sebagai alert danger di dalam dialog, dialog tetap terbuka', () => {
        renderDialog();
        confirm();
        const options = post.mock.calls[0][2];

        act(() => {
            options.onError({
                ids: 'Pendaftaran yang dipilih tidak boleh berisi lebih dari 20 item.',
            });
            options.onFinish();
        });

        const alert = document.querySelector(
            '[data-test="selected-appointments-error"]',
        );
        expect(alert?.textContent).toContain(
            'Pendaftaran yang dipilih tidak boleh berisi lebih dari 20 item.',
        );
        expect(alert?.getAttribute('role')).toBe('alert');
        expect(onOpenChange).not.toHaveBeenCalledWith(false);
        expect(onDone).not.toHaveBeenCalled();
    });
});

// Sumber: domains/09-notifications/spec.md §4.4 butir 3 (aksi banyak pasien: pop-up sekali, daftar nama dan nomor, pengecualian),
// domains/09-notifications/ui.md §3.3 (D-847), spec tukang 3b §2 contoh 2 dan §6 (50 baris bergulir di dalam dialog).
describe('SelectedAppointmentsDialog — pop-up Kirim WhatsApp (D-847)', () => {
    it('memuat pratinjau untuk id terpilih dan aksi, satu kotak "Kirim ke {nama}" per pasien, tercentang bawaan', () => {
        renderDialog();

        expect(recipientsHookControl.calls[0]).toEqual([[4, 9, 12], 'approve']);
        expect(
            screen
                .getByRole('checkbox', { name: 'Kirim ke Pasien 4' })
                .getAttribute('aria-checked'),
        ).toBe('true');
        expect(screen.getAllByRole('checkbox')).toHaveLength(3);
    });

    it('menghapus centang mengecualikan pasien dari pengiriman', () => {
        renderDialog();
        fireEvent.click(
            screen.getByRole('checkbox', { name: 'Kirim ke Pasien 9' }),
        );
        confirm();

        expect(post.mock.calls[0][1]).toEqual({
            ids: [4, 9, 12],
            whatsapp_send: true,
            whatsapp_excluded_ids: [9],
            whatsapp_recipients: { 12: 'member_and_account' },
        });
    });

    it('pasien tanpa nomor: kotak nonaktif dengan "Nomor HP belum ada."', () => {
        recipientsHookControl.state = recipientsState('ready', [JOKO]);
        renderDialog();

        expect(
            screen
                .getByRole('checkbox', { name: 'Kirim ke Joko Susilo' })
                .hasAttribute('disabled'),
        ).toBe(true);
        expect(screen.getByText('Nomor HP belum ada.')).not.toBeNull();
    });

    it('"Jangan kirim" mengirim `whatsapp_send=false` saja', () => {
        renderDialog();
        fireEvent.click(screen.getByRole('radio', { name: 'Jangan kirim' }));
        confirm();

        expect(post.mock.calls[0][1]).toEqual({
            ids: [4, 9, 12],
            whatsapp_send: false,
        });
    });

    it('pratinjau memuat dengan Kirim: tombol aksi nonaktif', () => {
        recipientsHookControl.state = recipientsState('loading');
        renderDialog();

        expect(
            screen
                .getByRole('button', { name: 'Setujui' })
                .hasAttribute('disabled'),
        ).toBe(true);
    });

    it('daftar bergulir di dalam dialog: isi dialog berbatas tinggi dengan area gulir', () => {
        renderDialog();

        expect(
            screen.getByRole('dialog').className,
        ).toContain('max-h-11/12');
        expect(
            document.querySelector(
                '[data-test="selected-appointments-body"]',
            )?.className,
        ).toContain('overflow-y-auto');
    });
});
