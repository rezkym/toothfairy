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

import { ManualResetDialog } from '@/components/password-reset/manual-reset-dialog';

const mocks = vi.hoisted(() => ({
    reload: vi.fn(),
    success: vi.fn(),
    error: vi.fn(),
}));

vi.mock('@inertiajs/react', () => ({ router: { reload: mocks.reload } }));
vi.mock('sonner', () => ({
    toast: { success: mocks.success, error: mocks.error },
}));

// Harapan dari domains/01-auth-account/ui.md §3 `staff/patients/show` + domains/02-access-organization/ui.md §2.3 `admin/users` (dialog dua isian wajib "Cara verifikasi" + "Alasan",
// kode sekali 24px tabular-nums, "Salin", "Berlaku 15 menit, sekali pakai. Serahkan langsung ke pemilik akun.", "Kode hanya
// ditampilkan sekali"), kontrak JSON 201/422/403/404/419 domains/01-auth-account/backend.md §5 [D-204], pola kode sekali D-83/D-84, dan teks
// baru D-205 (judul, kalimat akibat, tombol, galat akses dan jaringan).
const URL = '/staff/patients/9/password-reset';
const fetchMock = vi.fn();
const onOpenChange = vi.fn();

function jsonResponse(status: number, body: unknown) {
    return { status, json: async () => body };
}

beforeEach(() => {
    vi.stubGlobal('fetch', fetchMock);
    document.cookie = 'XSRF-TOKEN=tok%3D; path=/';
});

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
    fetchMock.mockReset();
    onOpenChange.mockReset();
    mocks.reload.mockReset();
    mocks.success.mockReset();
    mocks.error.mockReset();
    document.cookie =
        'XSRF-TOKEN=; path=/; expires=Thu, 01 Jan 1970 00:00:00 GMT';
});

function renderDialog() {
    return render(
        <ManualResetDialog
            open
            onOpenChange={onOpenChange}
            onCloseAutoFocus={() => {}}
            url={URL}
            accountName="Budi Santoso"
        />,
    );
}

function fillAndSubmit(method = 'Tatap muka, KTP', reason = 'Lupa password') {
    fireEvent.change(screen.getByLabelText('Cara verifikasi'), {
        target: { value: method },
    });
    fireEvent.change(screen.getByLabelText('Alasan'), {
        target: { value: reason },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Buat kode reset' }));
}

describe('ManualResetDialog — tahap isian', () => {
    it('judul menyebut akun, kalimat akibat, dua isian wajib tanpa contoh, Buat kode reset + Kembali', () => {
        renderDialog();

        expect(
            screen.getByRole('heading', {
                name: 'Reset password akun Budi Santoso?',
            }),
        ).toBeTruthy();
        expect(
            screen.getByText(
                'Kode reset sekali pakai akan dibuat dan pemilik akun mendapat pemberitahuan. Kode lama yang belum dipakai tidak berlaku lagi.',
            ),
        ).toBeTruthy();
        expect(screen.getByLabelText('Cara verifikasi')).toBeTruthy();
        expect(screen.getByLabelText('Alasan')).toBeTruthy();
        expect(screen.queryByText(/Contoh/)).toBeNull();
        expect(
            screen.getByRole('button', { name: 'Buat kode reset' }),
        ).toBeTruthy();
        expect(screen.getByRole('button', { name: 'Kembali' })).toBeTruthy();
        expect(document.activeElement?.id).toBe('verification_method');
    });

    it('mengirim dua isian ke URL dengan pola POST JSON + X-XSRF-TOKEN', async () => {
        fetchMock.mockResolvedValueOnce(
            jsonResponse(201, {
                code: 'K7M2QX9P',
                valid_minutes: 15,
                toast: {
                    type: 'success',
                    message: 'Kode reset password berhasil dibuat.',
                },
            }),
        );
        renderDialog();

        fillAndSubmit();

        await screen.findByText('K7M2QX9P');
        const [url, init] = fetchMock.mock.calls[0];
        expect(url).toBe(URL);
        expect(init.method).toBe('POST');
        expect(init.headers['X-XSRF-TOKEN']).toBe('tok=');
        expect(JSON.parse(init.body)).toEqual({
            verification_method: 'Tatap muka, KTP',
            reason: 'Lupa password',
        });
    });

    it('D-220 (3): satu petunjuk "Jangan menulis NIK, alamat, atau data medis." untuk "Cara verifikasi" dan "Alasan", dirujuk aria-describedby keduanya', () => {
        renderDialog();

        expect(
            screen.getAllByText('Jangan menulis NIK, alamat, atau data medis.'),
        ).toHaveLength(1);
        const hint = screen.getByText(
            'Jangan menulis NIK, alamat, atau data medis.',
        );
        expect(hint.id).toBe('reason-hint');
        expect(hint.className).toContain('text-muted-foreground');
        // Letak: setelah blok "Alasan", sebelum tombol aksi.
        const reason = screen.getByLabelText('Alasan');
        expect(
            reason.compareDocumentPosition(hint) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        expect(
            screen
                .getByLabelText('Cara verifikasi')
                .getAttribute('aria-describedby'),
        ).toBe('reason-hint');
        expect(reason.getAttribute('aria-describedby')).toBe('reason-hint');
    });

    it('422 field: pesan di bawah field, aria-invalid, fokus ke field galat pertama', async () => {
        fetchMock.mockResolvedValueOnce(
            jsonResponse(422, {
                errors: {
                    verification_method: ['Cara verifikasi wajib diisi.'],
                    reason: ['Alasan wajib diisi.'],
                },
            }),
        );
        renderDialog();

        fillAndSubmit('', '');

        expect(
            await screen.findByText('Cara verifikasi wajib diisi.'),
        ).toBeTruthy();
        expect(screen.getByText('Alasan wajib diisi.')).toBeTruthy();
        const method = screen.getByLabelText('Cara verifikasi');
        expect(method.getAttribute('aria-invalid')).toBe('true');
        // design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis: galat dulu, petunjuk D-220 (3) kemudian.
        expect(method.getAttribute('aria-describedby')).toBe(
            'verification_method-error reason-hint',
        );
        expect(
            screen.getByLabelText('Alasan').getAttribute('aria-describedby'),
        ).toBe('reason-error reason-hint');
        expect(document.getElementById('reason-hint')).not.toBeNull();
        await waitFor(() =>
            expect(document.activeElement?.id).toBe('verification_method'),
        );
        expect(mocks.error).not.toHaveBeenCalled();
    });

    it('422 account: alert danger berisi pesan server, tanpa toast', async () => {
        fetchMock.mockResolvedValueOnce(
            jsonResponse(422, {
                errors: {
                    account: [
                        'Akun ini nonaktif, password tidak dapat direset.',
                    ],
                },
            }),
        );
        renderDialog();

        fillAndSubmit();

        const alert = await screen.findByRole('alert');
        expect(alert.textContent).toContain(
            'Akun ini nonaktif, password tidak dapat direset.',
        );
        expect(mocks.error).not.toHaveBeenCalled();
    });

    it.each([403, 404])(
        '%i: alert danger akses netral di dalam dialog',
        async (status) => {
            fetchMock.mockResolvedValueOnce(jsonResponse(status, {}));
            renderDialog();

            fillAndSubmit();

            const alert = await screen.findByRole('alert');
            expect(alert.textContent).toContain(
                'Anda tidak memiliki akses untuk mereset password akun ini.',
            );
        },
    );

    it('419: toast sesi berakhir lalu halaman dimuat ulang', async () => {
        fetchMock.mockResolvedValueOnce(jsonResponse(419, {}));
        renderDialog();

        fillAndSubmit();

        await waitFor(() => expect(mocks.reload).toHaveBeenCalledOnce());
        expect(mocks.error).toHaveBeenCalledWith(
            'Sesi Anda berakhir. Halaman dimuat ulang, silakan coba lagi.',
            { duration: Infinity },
        );
    });

    it('cookie XSRF-TOKEN tidak ada: tanpa POST, toast sesi, muat ulang', () => {
        document.cookie =
            'XSRF-TOKEN=; path=/; expires=Thu, 01 Jan 1970 00:00:00 GMT';
        renderDialog();

        fillAndSubmit();

        expect(fetchMock).not.toHaveBeenCalled();
        expect(mocks.reload).toHaveBeenCalledOnce();
    });

    it.each([
        ['500', () => Promise.resolve(jsonResponse(500, {}))],
        ['jaringan', () => Promise.reject(new TypeError('offline'))],
    ])('%s: toast error tetap tampil', async (_label, result) => {
        fetchMock.mockImplementationOnce(result);
        renderDialog();

        fillAndSubmit();

        await waitFor(() =>
            expect(mocks.error).toHaveBeenCalledWith(
                'Gagal membuat kode reset. Periksa koneksi lalu coba lagi.',
                { duration: Infinity },
            ),
        );
        expect(screen.getByLabelText('Cara verifikasi')).toBeTruthy();
    });
});

describe('ManualResetDialog — tahap kode sekali tampil', () => {
    beforeEach(() => {
        fetchMock.mockResolvedValueOnce(
            jsonResponse(201, {
                code: 'K7M2QX9P',
                valid_minutes: 15,
                toast: {
                    type: 'success',
                    message: 'Kode reset password berhasil dibuat.',
                },
            }),
        );
    });

    it('kode 24px tabular-nums, dua kalimat, toast server 4 dtk, fokus ke Salin, tanpa muat ulang', async () => {
        renderDialog();

        fillAndSubmit();

        const code = await screen.findByText('K7M2QX9P');
        expect(code.className).toContain('text-2xl');
        expect(code.className).toContain('tabular-nums');
        expect(
            screen.getByRole('heading', { name: 'Kode reset password' }),
        ).toBeTruthy();
        expect(
            screen.getByText(
                'Berlaku 15 menit, sekali pakai. Serahkan langsung ke pemilik akun.',
            ),
        ).toBeTruthy();
        expect(screen.getByText('Kode hanya ditampilkan sekali.')).toBeTruthy();
        expect(mocks.success).toHaveBeenCalledWith(
            'Kode reset password berhasil dibuat.',
            { duration: 4000 },
        );
        expect(mocks.reload).not.toHaveBeenCalled();
        expect(screen.queryByLabelText('Cara verifikasi')).toBeNull();
        await waitFor(() =>
            expect(document.activeElement?.textContent).toBe('Salin'),
        );
        // Tombol teks "Tutup" + tombol × bawaan dialog (aria "Tutup", design/05-ux-writing.md §4).
        expect(screen.getAllByRole('button', { name: 'Tutup' })).toHaveLength(
            2,
        );
    });

    it('Salin menyalin kode dan memberi kabar "Kode disalin."', async () => {
        const writeText = vi.fn().mockResolvedValue(undefined);
        vi.stubGlobal('navigator', { clipboard: { writeText } });
        renderDialog();

        fillAndSubmit();
        await screen.findByText('K7M2QX9P');
        fireEvent.click(screen.getByRole('button', { name: 'Salin' }));

        expect(await screen.findByText('Kode disalin.')).toBeTruthy();
        expect(writeText).toHaveBeenCalledWith('K7M2QX9P');
    });

    it('menutup dialog membuang kode: dibuka lagi menampilkan isian kosong', async () => {
        const { rerender } = renderDialog();

        fillAndSubmit();
        await screen.findByText('K7M2QX9P');

        const props = {
            onOpenChange,
            onCloseAutoFocus: () => {},
            url: URL,
            accountName: 'Budi Santoso',
        };
        rerender(<ManualResetDialog open={false} {...props} />);
        rerender(<ManualResetDialog open {...props} />);

        expect(screen.queryByText('K7M2QX9P')).toBeNull();
        expect(
            (screen.getByLabelText('Cara verifikasi') as HTMLInputElement)
                .value,
        ).toBe('');
    });
});
