import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import {
    resetRecipientsHook,
    recipientsHookControl,
    recipientsState,
    BUDI,
} from '@/test-support/whatsapp/whatsapp-test-fixtures';

import { MarkNoShowDialog } from '@/components/queue/mark-no-show-dialog';

const post = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({ router: { post } }));

vi.mock(
    '@/hooks/use-whatsapp-recipients',
    async () =>
        (await import('@/test-support/whatsapp/whatsapp-test-fixtures'))
            .recipientsHookMock,
);

// Harapan dari domains/05-queue/backend.md §1 dan §7 D-152 (POST staff.appointments.no-show body kosong; galat 422 key `status`; toast
// sukses dari flash server), design/04-components/05-overlays-feedback.md §1 (judul menyebut objek, satu kalimat akibat, "Kembali" outline + aksi
// destructive, fokus awal "Kembali"), design/04-components/05-overlays-feedback.md §7 (galat bisnis = alert inline tanpa toast), design/05-ux-writing.md §4 (kata baku
// "Tandai Tidak Hadir") dan teks D-154 butir 2.
const onOpenChange = vi.fn();

afterEach(() => {
    cleanup();
    resetRecipientsHook();
    post.mockReset();
    onOpenChange.mockReset();
});

function renderDialog() {
    return render(
        <MarkNoShowDialog
            target={{ id: 7, patientName: 'Siti Aminah' }}
            open
            onOpenChange={onOpenChange}
            onCloseAutoFocus={() => {}}
        />,
    );
}

function confirm() {
    fireEvent.click(screen.getByRole('button', { name: 'Tandai Tidak Hadir' }));
}

describe('MarkNoShowDialog (D-152, D-154 butir 2)', () => {
    it('judul menyebut pasien, satu kalimat akibat, tombol "Kembali" outline dan "Tandai Tidak Hadir" destructive, tanpa field', () => {
        renderDialog();

        expect(screen.getByRole('dialog')).not.toBeNull();
        expect(
            screen.getByText('Tandai Siti Aminah tidak hadir?'),
        ).not.toBeNull();
        expect(
            screen.getByText(
                'Tempat pasien di kuota sesi langsung dibuka kembali. Pasien bisa dipulihkan ke antrean nanti.',
            ),
        ).not.toBeNull();
        expect(
            screen
                .getByRole('button', { name: 'Kembali' })
                .getAttribute('data-variant'),
        ).toBe('outline');
        expect(
            screen
                .getByRole('button', { name: 'Tandai Tidak Hadir' })
                .getAttribute('data-variant'),
        ).toBe('destructive');
        expect(screen.queryByRole('textbox')).toBeNull();
    });

    it('fokus awal di "Kembali" (aksi merusak, design/04-components/05-overlays-feedback.md §1)', async () => {
        renderDialog();

        await vi.waitFor(() =>
            expect(document.activeElement?.getAttribute('data-test')).toBe(
                'mark-no-show-back',
            ),
        );
    });

    it('"Kembali" menutup dialog tanpa mengirim apa pun', () => {
        renderDialog();
        fireEvent.click(screen.getByRole('button', { name: 'Kembali' }));

        expect(onOpenChange).toHaveBeenCalledWith(false);
        expect(post).not.toHaveBeenCalled();
    });

    it('aksi → POST /staff/appointments/{id}/no-show dengan body kosong, preserveScroll', () => {
        renderDialog();
        confirm();

        expect(post).toHaveBeenCalledTimes(1);
        expect(post.mock.calls[0][0]).toBe('/staff/appointments/7/no-show');
        // D-856: pilihan Kirim ikut terkirim (bawaan Kirim, domains/09-notifications/spec.md §4.4).
        expect(post.mock.calls[0][1]).toEqual({ whatsapp_send: true });
        expect(post.mock.calls[0][2]).toMatchObject({ preserveScroll: true });
    });

    it('memproses: tombol aksi nonaktif; sukses menutup dialog (toast dari server)', () => {
        renderDialog();
        confirm();
        const options = post.mock.calls[0][2];

        act(() => {
            options.onStart();
        });
        expect(
            (
                screen.getByRole('button', {
                    name: /Tandai Tidak Hadir/,
                }) as HTMLButtonElement
            ).disabled,
        ).toBe(true);

        act(() => {
            options.onSuccess();
            options.onFinish();
        });

        expect(onOpenChange).toHaveBeenCalledWith(false);
    });

    it('galat 422 status → alert danger di dalam dialog, dialog tetap terbuka; dibersihkan saat mencoba lagi', () => {
        renderDialog();
        confirm();
        const options = post.mock.calls[0][2];
        const message =
            'Status pendaftaran tidak dapat diubah dari "Selesai" ke "Tidak Hadir".';

        act(() => {
            options.onStart();
            options.onError({ status: message });
            options.onFinish();
        });

        const alert = screen.getByRole('alert');
        expect(alert.textContent).toContain(message);
        expect(alert.getAttribute('data-test')).toBe('mark-no-show-error');
        expect(onOpenChange).not.toHaveBeenCalled();

        confirm();
        act(() => {
            post.mock.calls[1][2].onStart();
        });
        expect(screen.queryByRole('alert')).toBeNull();
    });
});

// Harapan: project_doc/domains/05-queue/ui.md baris 55 dan 08/ui-panels.md baris 26 (D-699): pada pasien tersisa setelah sesi lewat kalimat
// kedua dialog diganti kalimat dari server; pada hari sesi (tanpa notice) kalimat lama tetap (D-154 butir 2).
describe('MarkNoShowDialog: kalimat akibat dari server bagi pasien tersisa (PK-38, D-699)', () => {
    it('PK-38, D-699: dengan notice dari server kalimat pertama tetap, kalimat kedua = notice, kalimat lama tidak tampil', () => {
        const notice =
            'Sesi ini sudah lewat, jadi pasien tidak dapat dipulihkan ke antrean setelah ditandai tidak hadir.';

        render(
            <MarkNoShowDialog
                target={{ id: 7, patientName: 'Siti Aminah', notice }}
                open
                onOpenChange={onOpenChange}
                onCloseAutoFocus={() => {}}
            />,
        );

        expect(
            screen.getByText(
                `Tempat pasien di kuota sesi langsung dibuka kembali. ${notice}`,
            ),
        ).not.toBeNull();
        expect(
            document.body.textContent?.includes(
                'bisa dipulihkan ke antrean nanti',
            ),
        ).toBe(false);
    });

    it('PK-38, D-699: tanpa notice (pada hari sesi) kalimat lama tetap persis', () => {
        renderDialog();

        expect(
            screen.getByText(
                'Tempat pasien di kuota sesi langsung dibuka kembali. Pasien bisa dipulihkan ke antrean nanti.',
            ),
        ).not.toBeNull();
    });
});

// Sumber: domains/09-notifications/spec.md §4.4 butir 3, domains/09-notifications/ui.md §3.3 (D-847, D-848).
describe('MarkNoShowDialog — pop-up Kirim WhatsApp (D-847)', () => {
    it('memuat pratinjau untuk aksi Tidak Hadir dan menampilkan nama serta nomor tujuan', () => {
        renderDialog();

        expect(recipientsHookControl.calls[0]).toEqual([[7], 'no_show']);
        expect(screen.getByText('Pasien 7 · 0812 3456 7890')).not.toBeNull();
    });

    it('"Jangan kirim" mengirim `whatsapp_send=false`', () => {
        renderDialog();
        fireEvent.click(screen.getByRole('radio', { name: 'Jangan kirim' }));
        confirm();

        expect(post.mock.calls[0][1]).toEqual({ whatsapp_send: false });
    });

    it('anggota keluarga ber-HP: bawaan penerima anggota dan akun induk (D-848)', () => {
        recipientsHookControl.state = recipientsState('ready', [BUDI]);
        renderDialog();
        confirm();

        expect(post.mock.calls[0][1]).toEqual({
            whatsapp_send: true,
            whatsapp_recipient: 'member_and_account',
        });
    });

    it('pratinjau galat dengan Kirim: tombol aksi nonaktif', () => {
        recipientsHookControl.state = recipientsState('error');
        renderDialog();

        expect(
            screen
                .getByRole('button', { name: 'Tandai Tidak Hadir' })
                .hasAttribute('disabled'),
        ).toBe(true);
    });
});
