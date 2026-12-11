import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { RequestChangeDialog } from '@/components/visits/request-change-dialog';

const post = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({ router: { post } }));

// Harapan: kontrak D-175 (body `{proposed_values, reason}`, reason wajib; 422 `reason` di bawah field, `change_request`/
// `proposed_values` sebagai alert, toast dari flash server), design/04-components/01-buttons-forms.md §5, design/04-components/05-overlays-feedback.md §1, §7, teks D-177 a (judul "Ajukan
// perubahan catatan medis {pasien}?", deskripsi, "Field yang diubah", "Alasan perubahan", "Kembali" + "Ajukan
// perubahan"; fokus awal di isian Alasan).
const onOpenChange = vi.fn();
const onSubmitted = vi.fn();

afterEach(() => {
    cleanup();
    post.mockReset();
    onOpenChange.mockReset();
    onSubmitted.mockReset();
});

function renderDialog() {
    return render(
        <RequestChangeDialog
            visitId={12}
            patientName="Siti Aminah"
            changes={{
                fields: [{ key: 'complaint', label: 'Keluhan' }],
                proposedValues: { complaint: 'Gigi nyeri' },
            }}
            open
            onOpenChange={onOpenChange}
            onSubmitted={onSubmitted}
            onCloseAutoFocus={() => {}}
        />,
    );
}

function lastOptions() {
    return post.mock.calls[0][2];
}

describe('RequestChangeDialog (D-175, D-177)', () => {
    it('judul, deskripsi, chip field, isian Alasan perubahan fokus awal, Kembali + Ajukan perubahan', () => {
        renderDialog();

        expect(
            screen.getByRole('dialog', {
                name: 'Ajukan perubahan catatan medis Siti Aminah?',
            }),
        ).not.toBeNull();
        expect(
            screen.getByText(
                'Dokter kunjungan akan meninjau perubahan ini. Catatan medis tidak berubah sebelum disetujui.',
            ),
        ).not.toBeNull();
        expect(screen.getByText('Field yang diubah')).not.toBeNull();
        expect(
            document.querySelector('[data-test="request-change-fields"]')
                ?.textContent,
        ).toBe('Keluhan');
        const reason = screen.getByLabelText('Alasan perubahan');
        expect(reason.tagName).toBe('TEXTAREA');
        expect(document.activeElement).toBe(reason);
        expect(screen.getByRole('button', { name: 'Kembali' })).not.toBeNull();
        expect(
            screen
                .getByRole('button', { name: 'Ajukan perubahan' })
                .getAttribute('data-variant'),
        ).toBe('default');
    });

    it('POST store dengan proposed_values + reason; sukses menutup dialog dan memanggil onSubmitted', () => {
        renderDialog();

        fireEvent.change(screen.getByLabelText('Alasan perubahan'), {
            target: { value: 'Keluhan tambahan.' },
        });
        fireEvent.click(
            screen.getByRole('button', { name: 'Ajukan perubahan' }),
        );

        expect(post.mock.calls[0][0]).toBe(
            '/staff/visits/12/medical-record/change-requests',
        );
        expect(post.mock.calls[0][1]).toEqual({
            proposed_values: { complaint: 'Gigi nyeri' },
            reason: 'Keluhan tambahan.',
        });
        act(() => {
            lastOptions().onSuccess();
        });
        expect(onOpenChange).toHaveBeenCalledWith(false);
        expect(onSubmitted).toHaveBeenCalledTimes(1);
    });

    it('422 reason di bawah field + fokus; change_request sebagai alert danger', () => {
        renderDialog();
        fireEvent.click(
            screen.getByRole('button', { name: 'Ajukan perubahan' }),
        );

        act(() => {
            lastOptions().onStart();
            lastOptions().onError({
                reason: 'Alasan wajib diisi.',
                change_request:
                    'Semua perubahan ini sudah tercakup delegasi. Silakan simpan catatan medis langsung.',
            });
            lastOptions().onFinish();
        });

        const field = screen.getByLabelText('Alasan perubahan');
        expect(field.getAttribute('aria-invalid')).toBe('true');
        expect(document.getElementById('reason-error')?.textContent).toBe(
            'Alasan wajib diisi.',
        );
        expect(document.activeElement).toBe(field);
        const alert = document.querySelector(
            '[data-test="request-change-error"]',
        );
        expect(alert?.textContent).toBe(
            'Semua perubahan ini sudah tercakup delegasi. Silakan simpan catatan medis langsung.',
        );
        expect(alert?.getAttribute('role')).toBe('alert');
        expect(onOpenChange).not.toHaveBeenCalled();
    });
});
