import { useState } from 'react';
import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
    within,
} from '@testing-library/react';
import { afterEach, expect, it, vi } from 'vite-plus/test';
import { WhatsappResendDialog } from '@/components/admin/whatsapp-resend-dialog';
import { Button } from '@/components/ui/button';

const post = vi.hoisted(() => vi.fn());
vi.mock('@inertiajs/react', () => ({ router: { post } }));

afterEach(() => {
    cleanup();
    post.mockReset();
});

function Harness() {
    const [trigger, setTrigger] = useState<HTMLButtonElement | null>(null);
    return (
        <>
            <Button onClick={(event) => setTrigger(event.currentTarget)}>
                Kirim ulang pesan Budi Santoso
            </Button>
            {trigger && (
                <WhatsappResendDialog
                    requestId="f1000000-0000-4000-8000-000000000004"
                    patientName="Budi Santoso"
                    trigger={trigger}
                    onClose={() => setTrigger(null)}
                />
            )}
        </>
    );
}

function openDialog() {
    render(<Harness />);
    const trigger = screen.getByRole('button', {
        name: 'Kirim ulang pesan Budi Santoso',
    });
    trigger.focus();
    fireEvent.click(trigger);
    return {
        trigger,
        dialog: screen.getByRole('dialog', {
            name: 'Kirim ulang pesan ke Budi Santoso?',
        }),
    };
}

it.each(['Escape', 'Kembali'])(
    'D-913: fokus awal Kembali dan fokus pulang ke pemicu setelah %s',
    async (close) => {
        const { dialog, trigger } = openDialog();
        expect(dialog.getAttribute('aria-describedby')).toBeTruthy();
        expect(
            within(dialog).getByText(
                'Pesan disusun ulang dari data pendaftaran sekarang dan dikirim ke nomor penerima yang tersimpan saat ini.',
            ),
        ).toBeTruthy();
        const back = within(dialog).getByRole('button', { name: 'Kembali' });
        expect(back.dataset.variant).toBe('outline');
        expect(document.activeElement).toBe(back);

        if (close === 'Escape') {
            fireEvent.keyDown(back, { key: 'Escape' });
        } else {
            fireEvent.click(back);
        }
        expect(screen.queryByRole('dialog')).toBeNull();
        await vi.waitFor(() => expect(document.activeElement).toBe(trigger));
        expect(post).not.toHaveBeenCalled();
    },
);

it('D-913: Kirim ulang POST, Spinner selama proses dan tutup ketika server berhasil', () => {
    const { dialog } = openDialog();
    const confirm = within(dialog).getByRole('button', {
        name: 'Kirim ulang',
    }) as HTMLButtonElement;
    expect(confirm.dataset.variant).toBe('default');
    fireEvent.click(confirm);
    expect(post).toHaveBeenCalledTimes(1);
    expect(post).toHaveBeenCalledWith(
        '/admin/whatsapp/queue/f1000000-0000-4000-8000-000000000004/resend',
        {},
        expect.objectContaining({ preserveScroll: true }),
    );
    expect(confirm.disabled).toBe(true);
    expect(within(confirm).getByRole('status')).toBeTruthy();

    const options = post.mock.calls[0][2];
    act(() => {
        options.onSuccess();
        options.onFinish();
    });
    expect(screen.queryByRole('dialog')).toBeNull();
});
