import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { RejectDelegationRequestDialog } from '@/components/delegations/reject-delegation-request-dialog';

const post = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({ router: { post } }));

// Harapan: domains/06-clinical-records/ui.md §2.6 ("Tolak" → dialog catatan), design/04-components/05-overlays-feedback.md §1 (judul menyebut objek, satu kalimat akibat, field
// alasan wajib, "Kembali" outline fokus awal + aksi destructive), kontrak D-172 (POST staff.delegation-requests.reject body
// `review_note` wajib; 422 review_note di bawah field, `delegation_request` = alert), teks D-174.
const onOpenChange = vi.fn();
const onRejected = vi.fn();

afterEach(() => {
    cleanup();
    post.mockReset();
    onOpenChange.mockReset();
    onRejected.mockReset();
});

function renderDialog() {
    return render(
        <RejectDelegationRequestDialog
            target={{ id: 7, assistant_name: 'Sari Asisten' }}
            open
            onOpenChange={onOpenChange}
            onRejected={onRejected}
            onCloseAutoFocus={() => {}}
        />,
    );
}

function lastOptions() {
    return post.mock.calls[0][2];
}

describe('RejectDelegationRequestDialog (D-172, D-174)', () => {
    it('judul, akibat, label Catatan penolakan (textarea), Kembali fokus awal + Tolak destructive', () => {
        renderDialog();

        expect(
            screen.getByRole('dialog', {
                name: 'Tolak permintaan delegasi Sari Asisten?',
            }),
        ).not.toBeNull();
        expect(
            screen.getByText(
                'Sari Asisten dapat membaca catatan ini di halaman Delegasi.',
            ),
        ).not.toBeNull();
        expect(screen.getByLabelText('Catatan penolakan').tagName).toBe(
            'TEXTAREA',
        );
        expect(document.activeElement).toBe(
            screen.getByRole('button', { name: 'Kembali' }),
        );
        expect(
            screen
                .getByRole('button', { name: 'Tolak' })
                .getAttribute('data-variant'),
        ).toBe('destructive');
    });

    it('kirim POST reject dengan review_note; sukses menutup dialog dan memanggil onRejected', () => {
        renderDialog();

        fireEvent.change(screen.getByLabelText('Catatan penolakan'), {
            target: { value: 'Belum perlu.' },
        });
        fireEvent.click(screen.getByRole('button', { name: 'Tolak' }));

        expect(post.mock.calls[0][0]).toBe(
            '/staff/delegation-requests/7/reject',
        );
        expect(post.mock.calls[0][1]).toEqual({ review_note: 'Belum perlu.' });
        act(() => {
            lastOptions().onSuccess();
        });
        expect(onOpenChange).toHaveBeenCalledWith(false);
        expect(onRejected).toHaveBeenCalledTimes(1);
    });

    it('422 review_note di bawah field + fokus; delegation_request sebagai alert', () => {
        renderDialog();
        fireEvent.click(screen.getByRole('button', { name: 'Tolak' }));

        act(() => {
            lastOptions().onStart();
            lastOptions().onError({
                review_note: 'Catatan penolakan wajib diisi.',
                delegation_request: 'Permintaan delegasi ini sudah diputuskan.',
            });
            lastOptions().onFinish();
        });

        const field = screen.getByLabelText('Catatan penolakan');
        expect(field.getAttribute('aria-invalid')).toBe('true');
        expect(document.getElementById('review_note-error')?.textContent).toBe(
            'Catatan penolakan wajib diisi.',
        );
        expect(document.activeElement).toBe(field);
        expect(
            document.querySelector(
                '[data-test="reject-delegation-request-error"]',
            )?.textContent,
        ).toBe('Permintaan delegasi ini sudah diputuskan.');
        expect(onOpenChange).not.toHaveBeenCalled();
    });
});
