import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import ConsentTextShow from '@/pages/admin/consent-texts/show';

vi.mock('@inertiajs/react', () => ({
    Head: ({ title }: { title?: string }) => <title>{title}</title>,
    Form: ({ children }: { children: (state: object) => ReactNode }) => (
        <form>{children({ processing: false, errors: {} })}</form>
    ),
    setLayoutProps: vi.fn(),
    router: { post: vi.fn() },
    usePage: () => ({
        url: '/admin/consent-texts/2',
        props: { clinicTimezone: 'Asia/Jakarta', errors: {} },
    }),
}));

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
});

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
});

const ACTIVE = {
    id: 2,
    consent_type: 'privacy_notice',
    version: 2,
    title: 'Judul Versi Dua',
    body: 'Isi **versi dua**.\n\n1. Butir satu\n2. Butir dua',
    is_active: true,
    published_at: '2026-11-07T02:00:00.000000Z',
    created_at: '2026-11-06T02:00:00.000000Z',
};
const DRAFT = {
    id: 3,
    consent_type: 'privacy_notice',
    version: 3,
    title: 'Judul Draf Tiga',
    body: 'Isi draf tiga.\n\nParagraf kedua.',
    is_active: false,
    published_at: null,
    created_at: '2026-11-10T03:00:00.000000Z',
};

function renderShow(
    consentText: Omit<typeof ACTIVE, 'published_at'> & {
        published_at: string | null;
    },
) {
    return render(
        <ConsentTextShow consentText={consentText} consentTypes={[]} />,
    );
}

function byTest(id: string): HTMLElement | null {
    return document.querySelector<HTMLElement>(`[data-test="${id}"]`);
}

// Dipindah dari Browser (D-402): domains/11-admin-settings/ui.md §2 (baris admin/consent-texts/show), teks D-217 (b): judul "Teks persetujuan versi {n}", badge status,
// meta dibuat/diterbitkan zona klinik, editor dan pratinjau terisi dari versi yang dibuka, "Simpan sebagai versi baru" nonaktif
// selama draf sama, "Aktifkan" hanya untuk versi tidak aktif dan nonaktif (dengan alasan) selama editor berubah.
describe('admin/consent-texts/show (OPS-09, D-217)', () => {
    it('versi aktif: judul, h1, badge Aktif, meta dibuat dan diterbitkan zona klinik', () => {
        renderShow(ACTIVE);

        expect(document.querySelector('title')?.textContent).toBe(
            'Teks persetujuan versi 2',
        );
        expect(
            screen.getByRole('heading', { level: 1, hidden: true }).textContent,
        ).toBe('Teks persetujuan versi 2');
        expect(
            byTest('consent-text-header')?.querySelector('[data-slot="badge"]')
                ?.textContent,
        ).toBe('Aktif');
        expect(byTest('consent-text-meta')?.textContent).toBe(
            'Dibuat 6 Nov 2026, 09.00 · Diterbitkan 7 Nov 2026, 09.00',
        );
    });

    it('versi aktif: editor dan pratinjau terisi dari versi ini, Simpan nonaktif dengan alasannya, tanpa tombol Aktifkan', () => {
        renderShow(ACTIVE);

        expect(
            (document.getElementById('title') as HTMLInputElement).value,
        ).toBe('Judul Versi Dua');
        expect(
            (document.getElementById('body') as HTMLTextAreaElement).value,
        ).toBe(ACTIVE.body);
        expect(byTest('consent-preview-title')?.textContent).toBe(
            'Judul Versi Dua',
        );
        expect(byTest('consent-preview-body')?.textContent).toContain(
            'Isi versi dua.',
        );
        const save = byTest('save-consent-text-button') as HTMLButtonElement;

        expect(save.textContent).toBe('Simpan sebagai versi baru');
        expect(save.disabled).toBe(true);
        expect(
            screen.getByText('Ubah judul atau isi untuk menyimpan versi baru.'),
        ).not.toBeNull();
        expect(byTest('activate-consent-text-button')).toBeNull();
    });

    it('draf belum pernah terbit: badge Nonaktif, meta tanpa "Diterbitkan", Aktifkan aktif', () => {
        renderShow(DRAFT);

        expect(
            byTest('consent-text-header')?.querySelector('[data-slot="badge"]')
                ?.textContent,
        ).toBe('Nonaktif');
        expect(byTest('consent-text-meta')?.textContent).toBe(
            'Dibuat 10 Nov 2026, 10.00',
        );
        expect(
            (byTest('activate-consent-text-button') as HTMLButtonElement)
                .disabled,
        ).toBe(false);
    });

    it('mengubah isi: Aktifkan nonaktif dengan alasan dan Simpan aktif; mengembalikan isi membalikkannya', () => {
        renderShow(DRAFT);
        const body = document.getElementById('body') as HTMLTextAreaElement;
        const activate = () =>
            byTest('activate-consent-text-button') as HTMLButtonElement;
        const save = () =>
            byTest('save-consent-text-button') as HTMLButtonElement;

        fireEvent.change(body, { target: { value: `${DRAFT.body} tambahan` } });

        expect(activate().disabled).toBe(true);
        expect(
            screen.getByText(
                'Simpan perubahan sebagai versi baru dahulu. Yang diaktifkan hanya versi yang sudah tersimpan.',
            ),
        ).not.toBeNull();
        expect(save().disabled).toBe(false);
        expect(
            screen.queryByText(
                'Ubah judul atau isi untuk menyimpan versi baru.',
            ),
        ).toBeNull();

        fireEvent.change(body, { target: { value: DRAFT.body } });

        expect(activate().disabled).toBe(false);
        expect(save().disabled).toBe(true);
        expect(
            screen.getByText('Ubah judul atau isi untuk menyimpan versi baru.'),
        ).not.toBeNull();
    });

    it('pratinjau berubah saat mengetik judul', () => {
        renderShow(ACTIVE);

        fireEvent.change(document.getElementById('title') as HTMLInputElement, {
            target: { value: 'Judul Pratinjau Baru' },
        });

        expect(byTest('consent-preview-title')?.textContent).toBe(
            'Judul Pratinjau Baru',
        );
    });
});
