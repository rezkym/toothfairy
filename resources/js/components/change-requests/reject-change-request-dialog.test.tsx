import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { RejectChangeRequestDialog } from '@/components/change-requests/reject-change-request-dialog';

const post = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({ router: { post } }));

// Harapan: domains/06-clinical-records/ui.md §2.5 ("Tolak" outline merah → dialog), design/04-components/05-overlays-feedback.md §1 (judul menyebut objek, satu kalimat akibat,
// alasan wajib, "Kembali" fokus awal + aksi destructive), kontrak D-175 (POST staff.change-requests.reject, `review_note`
// wajib; 422 `review_note` di bawah field, `change_request` = alert), teks D-177 b.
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
        <RejectChangeRequestDialog
            target={{
                id: 9,
                patient_name: 'Siti Aminah',
                requested_by_name: 'Sari Asisten',
            }}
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

describe('RejectChangeRequestDialog (D-175, D-177)', () => {
    it('judul, akibat, label Catatan penolakan, Kembali fokus awal + Tolak destructive', () => {
        renderDialog();

        expect(
            screen.getByRole('dialog', {
                name: 'Tolak permintaan perubahan untuk Siti Aminah?',
            }),
        ).not.toBeNull();
        expect(
            screen.getByText(
                'Sari Asisten dapat membaca catatan ini di halaman Permintaan perubahan.',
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
            target: { value: 'Data sudah benar.' },
        });
        fireEvent.click(screen.getByRole('button', { name: 'Tolak' }));

        expect(post.mock.calls[0][0]).toBe('/staff/change-requests/9/reject');
        expect(post.mock.calls[0][1]).toEqual({
            review_note: 'Data sudah benar.',
        });
        act(() => {
            lastOptions().onSuccess();
        });
        expect(onOpenChange).toHaveBeenCalledWith(false);
        expect(onRejected).toHaveBeenCalledTimes(1);
    });

    it('422 review_note di bawah field + fokus; change_request sebagai alert', () => {
        renderDialog();
        fireEvent.click(screen.getByRole('button', { name: 'Tolak' }));

        act(() => {
            lastOptions().onStart();
            lastOptions().onError({
                review_note: 'Catatan penolakan wajib diisi.',
                change_request: 'Permintaan perubahan ini sudah diputuskan.',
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
            document.querySelector('[data-test="reject-change-request-error"]')
                ?.textContent,
        ).toBe('Permintaan perubahan ini sudah diputuskan.');
        expect(onOpenChange).not.toHaveBeenCalled();
    });
});
