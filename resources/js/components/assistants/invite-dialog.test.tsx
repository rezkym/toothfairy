import {
    cleanup,
    fireEvent,
    render,
    screen,
    waitFor,
    within,
} from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { InviteDialog } from '@/components/assistants/invite-dialog';

const mocks = vi.hoisted(() => ({
    reload: vi.fn(),
    success: vi.fn(),
    error: vi.fn(),
    fetch: vi.fn(),
    writeText: vi.fn(),
}));

vi.mock('@inertiajs/react', () => ({ router: { reload: mocks.reload } }));
vi.mock('sonner', () => ({
    toast: { success: mocks.success, error: mocks.error },
}));

// Harapan: ACCESS-03, D-23, DL-37, D-83, D-84, design/04-components/05-overlays-feedback.md §1, design/04-components/05-overlays-feedback.md §7 dan kontrak POST JSON domains/02-access-organization/backend.md §1.2
// (D-83: header X-XSRF-TOKEN = cookie XSRF-TOKEN yang di-decode, tanpa X-Inertia, no-store; cookie hilang atau 419 = toast
// "Sesi Anda berakhir…" tanpa kode; galat server/jaringan = toast "Gagal membuat undangan…" tanpa kode). Dipindah dari
// `AssistantInviteFlowTest` (D-402): isi dialog dan perilaku klien dibuktikan di sini; kode asli, DB, dan CSRF server tetap di
// Feature `AssistantInviteTest` dan Browser TC-12.
const SESSION_EXPIRED =
    'Sesi Anda berakhir. Halaman dimuat ulang, silakan coba lagi.';
const CREATE_FAILED = 'Gagal membuat undangan. Periksa koneksi lalu coba lagi.';
const BRANCHES = [{ id: 3, name: 'Cabang Cempaka' }];
const SETTINGS = {
    valid_days_default: 7,
    valid_days_min: 1,
    valid_days_max: 30,
};

beforeEach(() => {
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
    // Radix Select membutuhkan API penunjuk dan gulir yang tidak ada di jsdom.
    Element.prototype.hasPointerCapture = () => false;
    Element.prototype.setPointerCapture = () => {};
    Element.prototype.releasePointerCapture = () => {};
    Element.prototype.scrollIntoView = () => {};
    vi.stubGlobal('fetch', mocks.fetch);
    Object.defineProperty(navigator, 'clipboard', {
        configurable: true,
        value: { writeText: mocks.writeText },
    });
    document.cookie = 'XSRF-TOKEN=tok%3D%3D; path=/';
});

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
    for (const mock of Object.values(mocks)) {
        mock.mockReset();
    }
    document.cookie =
        'XSRF-TOKEN=; path=/; expires=Thu, 01 Jan 1970 00:00:00 GMT';
});

function renderDialog() {
    return render(
        <InviteDialog
            open
            onOpenChange={() => {}}
            onCloseAutoFocus={() => {}}
            branches={BRANCHES}
            settings={SETTINGS}
        />,
    );
}

function field(id: string): HTMLElement {
    return document.getElementById(id) as HTMLElement;
}

function byTest(id: string): HTMLElement {
    const element = document.querySelector<HTMLElement>(`[data-test="${id}"]`);

    if (element === null) {
        throw new Error(`data-test="${id}" tidak ditemukan`);
    }

    return element;
}

/** Pilih cabang lewat papan ketik (Radix Select: Enter membuka, Enter pada opsi memilih). */
async function pickBranch(name: string) {
    fireEvent.keyDown(field('branch_id'), { key: 'Enter' });
    fireEvent.keyDown(await screen.findByRole('option', { name }), {
        key: 'Enter',
    });
}

function respondWith(status: number, payload: unknown = {}) {
    mocks.fetch.mockResolvedValueOnce({
        status,
        json: async () => payload,
    });
}

describe('InviteDialog — form (ACCESS-03, D-23, D-84)', () => {
    it('judul, pilih cabang tanpa nilai awal, masa berlaku bawaan 7 dengan bantuan, Buat undangan, Kembali, dan Tutup', () => {
        renderDialog();

        expect(screen.getByRole('heading').textContent).toBe(
            'Buat undangan asisten',
        );
        expect(
            document.querySelector('label[for="branch_id"]')?.textContent,
        ).toBe('Cabang praktik');
        expect(field('branch_id').textContent).toContain('Pilih cabang');
        expect(
            document.querySelector('label[for="valid_days"]')?.textContent,
        ).toBe('Masa berlaku (hari)');
        expect((field('valid_days') as HTMLInputElement).value).toBe('7');
        expect(field('valid_days-help').textContent).toBe(
            'Antara 1 dan 30 hari.',
        );
        expect(byTest('submit-invite-button').textContent).toBe(
            'Buat undangan',
        );
        expect(byTest('cancel-invite-button').textContent).toBe('Kembali');
        expect(
            within(screen.getByRole('dialog')).getByRole('button', {
                name: 'Tutup',
            }),
        ).not.toBeNull();
        expect(document.querySelector('[data-test="invite-code"]')).toBeNull();
    });
});

describe('InviteDialog — kirim, kode, dan Salin (DL-37, D-83)', () => {
    it('POST asal yang sama ke staff/assistant-invites dengan X-XSRF-TOKEN dari cookie yang di-decode, tanpa X-Inertia, body cabang dan masa berlaku bawaan', async () => {
        respondWith(201, {
            code: 'ABCD2345',
            toast: {
                type: 'success',
                message: 'Undangan asisten berhasil dibuat.',
            },
        });
        renderDialog();

        await pickBranch('Cabang Cempaka');
        fireEvent.click(byTest('submit-invite-button'));
        await screen.findByText('Kode undangan');

        expect(mocks.fetch).toHaveBeenCalledTimes(1);

        const [url, init] = mocks.fetch.mock.calls[0];

        expect(url).toBe('/staff/assistant-invites');
        expect(init.method).toBe('POST');
        expect(init.credentials).toBe('same-origin');
        expect(init.cache).toBe('no-store');
        expect(init.headers.Accept).toBe('application/json');
        expect(init.headers['Content-Type']).toBe('application/json');
        expect(init.headers['X-XSRF-TOKEN']).toBe('tok==');
        expect(init.headers).not.toHaveProperty('X-Inertia');
        expect(JSON.parse(init.body)).toEqual({ branch_id: 3, valid_days: 7 });
    });

    it('201: kode tampil sekali dengan dua peringatan, toast sukses 4 detik, daftar undangan dimuat ulang, form hilang; Salin menyalin kode dan memberi kabar', async () => {
        respondWith(201, {
            code: 'ABCD2345',
            toast: {
                type: 'success',
                message: 'Undangan asisten berhasil dibuat.',
            },
        });
        mocks.writeText.mockResolvedValue(undefined);
        renderDialog();

        await pickBranch('Cabang Cempaka');
        fireEvent.change(field('valid_days'), { target: { value: '3' } });
        fireEvent.click(byTest('submit-invite-button'));
        await screen.findByText('Kode undangan');

        expect(byTest('invite-code').textContent).toBe('ABCD2345');
        expect(
            screen.getByText('Kode hanya ditampilkan sekali.'),
        ).not.toBeNull();
        expect(
            screen.getByText('Kode hanya untuk satu asisten.'),
        ).not.toBeNull();
        expect(byTest('copy-invite-code-button').textContent).toBe('Salin');
        expect(byTest('close-invite-button').textContent).toBe('Tutup');
        expect(document.getElementById('branch_id')).toBeNull();
        expect(
            document.querySelector('[data-test="submit-invite-button"]'),
        ).toBeNull();
        expect(JSON.parse(mocks.fetch.mock.calls[0][1].body)).toEqual({
            branch_id: 3,
            valid_days: 3,
        });
        expect(mocks.success).toHaveBeenCalledWith(
            'Undangan asisten berhasil dibuat.',
            { duration: 4000 },
        );
        expect(mocks.reload).toHaveBeenCalledWith({ only: ['invites'] });

        expect(byTest('copy-status').textContent).toBe('');

        fireEvent.click(byTest('copy-invite-code-button'));

        await waitFor(() =>
            expect(byTest('copy-status').textContent).toBe('Kode disalin.'),
        );
        expect(mocks.writeText).toHaveBeenCalledWith('ABCD2345');
        expect(byTest('copy-invite-code-button').textContent).toBe('Salin');
    });

    it('cookie XSRF-TOKEN tidak ada: tanpa POST, toast error sesi tetap tampil, halaman dimuat ulang, tanpa kode', async () => {
        document.cookie =
            'XSRF-TOKEN=; path=/; expires=Thu, 01 Jan 1970 00:00:00 GMT';
        renderDialog();

        await pickBranch('Cabang Cempaka');
        fireEvent.click(byTest('submit-invite-button'));

        await waitFor(() =>
            expect(mocks.error).toHaveBeenCalledWith(SESSION_EXPIRED, {
                duration: Infinity,
            }),
        );
        expect(mocks.fetch).not.toHaveBeenCalled();
        expect(mocks.reload).toHaveBeenCalledOnce();
        expect(document.querySelector('[data-test="invite-code"]')).toBeNull();
    });

    it.each([
        ['419', 419, SESSION_EXPIRED],
        ['500', 500, CREATE_FAILED],
    ])(
        'respons %s: toast error tetap tampil tanpa kode, form dan tombol Buat undangan tetap ada',
        async (_name, status, message) => {
            respondWith(status);
            renderDialog();

            await pickBranch('Cabang Cempaka');
            fireEvent.click(byTest('submit-invite-button'));

            await waitFor(() =>
                expect(mocks.error).toHaveBeenCalledWith(message, {
                    duration: Infinity,
                }),
            );
            expect(
                document.querySelector('[data-test="invite-code"]'),
            ).toBeNull();
            expect(byTest('submit-invite-button')).not.toBeNull();
        },
    );

    it('galat jaringan (fetch gagal): toast "Gagal membuat undangan" tanpa kode', async () => {
        mocks.fetch.mockRejectedValueOnce(new TypeError('Failed to fetch'));
        renderDialog();

        await pickBranch('Cabang Cempaka');
        fireEvent.click(byTest('submit-invite-button'));

        await waitFor(() =>
            expect(mocks.error).toHaveBeenCalledWith(CREATE_FAILED, {
                duration: Infinity,
            }),
        );
        expect(document.querySelector('[data-test="invite-code"]')).toBeNull();
    });
});

// Harapan: D-628 butir 1 — dialog yang sama dipakai Admin cabang dari sheet undangan dokter: endpoint admin lewat `url`, daftar dimuat ulang
// lewat `onCreated` (bukan reload Inertia), dan satu cabang kandidat dipilih otomatis di server sehingga isian tidak tampil.
describe('InviteDialog — jalur Admin cabang (D-628)', () => {
    function renderAdminDialog(
        branches: { id: number; name: string }[],
        onCreated = vi.fn(),
    ) {
        render(
            <InviteDialog
                open
                onOpenChange={() => {}}
                onCloseAutoFocus={() => {}}
                branches={branches}
                settings={SETTINGS}
                url="/admin/doctors/9/assistant-invites"
                onCreated={onCreated}
                autoSelectSingleBranch
            />,
        );

        return onCreated;
    }

    it('satu cabang kandidat: tanpa isian cabang; POST ke endpoint admin tanpa branch_id; kode tampil; onCreated dipanggil dan reload Inertia tidak', async () => {
        respondWith(201, {
            code: 'ABCD2345',
            toast: {
                type: 'success',
                message: 'Undangan asisten berhasil dibuat.',
            },
        });
        const onCreated = renderAdminDialog(BRANCHES);

        expect(document.getElementById('branch_id')).toBeNull();
        fireEvent.click(byTest('submit-invite-button'));
        await screen.findByText('Kode undangan');

        const [url, init] = mocks.fetch.mock.calls[0];

        expect(url).toBe('/admin/doctors/9/assistant-invites');
        expect(JSON.parse(init.body)).toEqual({ valid_days: 7 });
        expect(byTest('invite-code').textContent).toBe('ABCD2345');
        expect(onCreated).toHaveBeenCalledTimes(1);
        expect(mocks.reload).not.toHaveBeenCalled();
    });

    it('dua cabang kandidat: isian cabang wajib dipilih dan terkirim', async () => {
        respondWith(201, {
            code: 'ABCD2345',
            toast: {
                type: 'success',
                message: 'Undangan asisten berhasil dibuat.',
            },
        });
        renderAdminDialog([...BRANCHES, { id: 4, name: 'Cabang Melati' }]);

        await pickBranch('Cabang Melati');
        fireEvent.click(byTest('submit-invite-button'));
        await screen.findByText('Kode undangan');

        expect(JSON.parse(mocks.fetch.mock.calls[0][1].body)).toEqual({
            branch_id: 4,
            valid_days: 7,
        });
    });

    // design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis: galat lalu bantuan, bantuan tetap di DOM.
    it('422 pada valid_days: aria-describedby galat lalu bantuan, bantuan tetap tampil', async () => {
        renderDialog();
        expect(field('valid_days').getAttribute('aria-describedby')).toBe(
            'valid_days-help',
        );
        respondWith(422, {
            errors: { valid_days: ['Masa berlaku tidak valid.'] },
        });

        fireEvent.click(byTest('submit-invite-button'));

        expect(
            await screen.findByText('Masa berlaku tidak valid.'),
        ).not.toBeNull();
        expect(field('valid_days').getAttribute('aria-describedby')).toBe(
            'valid_days-error valid_days-help',
        );
        expect(field('valid_days').getAttribute('aria-invalid')).toBe('true');
        expect(document.getElementById('valid_days-help')).not.toBeNull();
    });

    it('422 pada branch_id tampil di bawah isian; kode tidak tampil', async () => {
        respondWith(422, {
            errors: { branch_id: ['Cabang wajib diisi.'] },
        });
        renderAdminDialog([...BRANCHES, { id: 4, name: 'Cabang Melati' }]);

        fireEvent.click(byTest('submit-invite-button'));

        expect(await screen.findByText('Cabang wajib diisi.')).not.toBeNull();
        expect(document.querySelector('[data-test="invite-code"]')).toBeNull();
    });
});
