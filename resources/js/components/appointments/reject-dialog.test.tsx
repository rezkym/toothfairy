import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { RejectDialog } from '@/components/appointments/reject-dialog';
import {
    BUDI,
    JOKO,
    recipientsHookControl,
    recipientsState,
    resetRecipientsHook,
} from '@/test-support/whatsapp/whatsapp-test-fixtures';

const post = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({ router: { post } }));

vi.mock(
    '@/hooks/use-whatsapp-recipients',
    async () =>
        (await import('@/test-support/whatsapp/whatsapp-test-fixtures'))
            .recipientsHookMock,
);

// Sumber harapan: domains/09-notifications/spec.md §4.4 butir 3 dan §4.6 butir 3, domains/09-notifications/ui.md §3.3 dan §4
// (D-845, D-847, D-848), spec tukang 3b §2 contoh 1 (dialog tolak Budi Santoso), domains/04-booking/ui.md §3.2 (dialog tolak,
// galat lain = alert danger), keputusan mandor P5.
const WHATSAPP_HINT =
    'Alasan ini ikut dikirim ke WhatsApp pasien. Jangan tulis keluhan atau hal medis.';

const onOpenChange = vi.fn();
const onRejected = vi.fn();

afterEach(() => {
    cleanup();
    resetRecipientsHook();
    post.mockReset();
    onOpenChange.mockReset();
    onRejected.mockReset();
});

function renderDialog() {
    return render(
        <RejectDialog
            target={{ id: 12, patientName: 'Budi Santoso' }}
            open
            onOpenChange={onOpenChange}
            onRejected={onRejected}
            onCloseAutoFocus={() => {}}
        />,
    );
}

function typeReason(value = 'Kuota dokter penuh') {
    fireEvent.change(screen.getByLabelText('Alasan penolakan'), {
        target: { value },
    });
}

function submit() {
    fireEvent.click(screen.getByRole('button', { name: 'Tolak' }));
}

describe('RejectDialog — pop-up Kirim WhatsApp (D-845, D-847)', () => {
    it('contoh 1: anggota ber-HP tampil dengan dua nomor, Kirim aktif, penerima bawaan anggota dan akun induk', () => {
        renderDialog();

        expect(recipientsHookControl.calls[0]).toEqual([[12], 'reject']);
        expect(
            screen.getByText(
                'Budi Santoso · 0812 3456 7890 (anggota) · 0812 9999 0000 (akun Siti Aminah)',
            ),
        ).not.toBeNull();
        expect(
            screen
                .getByRole('radio', { name: 'Kirim' })
                .getAttribute('aria-checked'),
        ).toBe('true');
        expect(
            screen
                .getByRole('radio', { name: 'Anggota dan akun induk' })
                .getAttribute('aria-checked'),
        ).toBe('true');
    });

    it('petunjuk WhatsApp di bawah Alasan terhubung aria-describedby selama Kirim; galat lalu petunjuk saat galat', () => {
        renderDialog();

        const field = screen.getByLabelText('Alasan penolakan');

        expect(screen.getByText(WHATSAPP_HINT).id).toBe(
            'rejection_reason-whatsapp-hint',
        );
        expect(field.getAttribute('aria-describedby')).toBe(
            'rejection_reason-whatsapp-hint',
        );

        submit();
        act(() => {
            post.mock.calls[0][2].onError({
                rejection_reason: 'Alasan penolakan wajib diisi.',
            });
        });

        expect(field.getAttribute('aria-describedby')).toBe(
            'rejection_reason-error rejection_reason-whatsapp-hint',
        );
    });

    it('Kirim: body berisi alasan dan pilihan penerima', () => {
        renderDialog();
        typeReason();
        submit();

        expect(post.mock.calls[0][0]).toBe('/staff/appointments/12/reject');
        expect(post.mock.calls[0][1]).toEqual({
            rejection_reason: 'Kuota dokter penuh',
            whatsapp_send: true,
            whatsapp_recipient: 'member_and_account',
        });
    });

    it('"Jangan kirim": petunjuk kedua hilang dan body `whatsapp_send=false`', () => {
        renderDialog();
        fireEvent.click(screen.getByRole('radio', { name: 'Jangan kirim' }));

        expect(screen.queryByText(WHATSAPP_HINT)).toBeNull();
        expect(
            screen
                .getByLabelText('Alasan penolakan')
                .getAttribute('aria-describedby'),
        ).toBeNull();

        typeReason();
        submit();

        expect(post.mock.calls[0][1]).toEqual({
            rejection_reason: 'Kuota dokter penuh',
            whatsapp_send: false,
        });
    });

    it('pasien tanpa nomor: petunjuk WhatsApp tidak tampil', () => {
        recipientsHookControl.state = recipientsState('ready', [JOKO]);
        renderDialog();

        expect(screen.queryByText(WHATSAPP_HINT)).toBeNull();
    });

    it('pratinjau memuat dengan Kirim: "Tolak" nonaktif; Jangan kirim mengaktifkannya', () => {
        recipientsHookControl.state = recipientsState('loading');
        renderDialog();

        const confirm = screen.getByRole('button', { name: 'Tolak' });

        expect(confirm.hasAttribute('disabled')).toBe(true);

        fireEvent.click(screen.getByRole('radio', { name: 'Jangan kirim' }));

        expect(confirm.hasAttribute('disabled')).toBe(false);
    });

    it('galat 422 `whatsapp_recipient` tampil sebagai alert danger di dalam dialog, bukan toast', () => {
        recipientsHookControl.state = recipientsState('ready', [BUDI]);
        renderDialog();
        typeReason();
        submit();
        act(() => {
            post.mock.calls[0][2].onError({
                whatsapp_recipient:
                    'Pilih penerima pesan WhatsApp untuk Budi Santoso.',
            });
        });

        expect(
            document.querySelector('[data-test="reject-error"]')?.textContent,
        ).toBe('Pilih penerima pesan WhatsApp untuk Budi Santoso.');
        expect(onOpenChange).not.toHaveBeenCalled();
    });
});
