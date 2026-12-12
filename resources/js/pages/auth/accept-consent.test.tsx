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

import AcceptConsent from '@/pages/auth/accept-consent';

// Harapan dari domains/01-auth-account/ui.md §1 (baris `auth/accept-consent`), D-65 (teks halaman), D-64 (kontrak galat), D-73/DL-57 b5 (zona klinik
// dari shared prop), TC-53 (alert versi baru). Kerangka (h1 dari layout, tanpa nav) diuji lewat Browser.
const state = vi.hoisted(() => ({
    errors: {} as Record<string, string>,
    clinicTimezone: 'Asia/Jakarta',
}));

vi.mock('@inertiajs/react', () => ({
    Head: ({ title }: { title?: string }) => <title>{title}</title>,
    router: { flushAll: vi.fn() },
    usePage: () => ({ props: { clinicTimezone: state.clinicTimezone } }),
    Form: ({
        children,
        action,
        method,
        className,
    }: {
        children: (form: {
            processing: boolean;
            errors: Record<string, string>;
        }) => ReactNode;
        action?: string;
        method?: string;
        className?: string;
    }) => (
        <form action={action} data-method={method} className={className}>
            {children({ processing: false, errors: state.errors })}
        </form>
    ),
    Link: ({
        href,
        children,
        as: _as,
        ...props
    }: {
        href: string | { url: string; method?: string };
        children: ReactNode;
        as?: string;
    }) => {
        const target = typeof href === 'string' ? { url: href } : href;

        return (
            <button
                type="button"
                data-href={target.url}
                data-method={target.method}
                {...props}
            >
                {children}
            </button>
        );
    },
}));

const text = {
    id: 7,
    version: 2,
    title: 'Pemberitahuan Privasi Fiktif',
    body: 'Isi **fiktif** pertama.\n\n1. Persetujuan data.\n2. Hak pasien.',
    published_at: null as string | null,
};

function renderPage(
    overrides: Partial<typeof text> = {},
    hasPreviousConsent = false,
) {
    return render(
        <AcceptConsent
            consentText={{ ...text, ...overrides }}
            hasPreviousConsent={hasPreviousConsent}
        />,
    );
}

beforeEach(() => {
    // Radix Checkbox memakai ResizeObserver, yang tidak ada di jsdom (06-testing-konvensi.md §Vitest).
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe() {}
            unobserve() {}
            disconnect() {}
        },
    );
    state.errors = {};
    state.clinicTimezone = 'Asia/Jakarta';
});
afterEach(() => cleanup());

describe('auth/accept-consent (AUTH-15, OPS-09, D-65)', () => {
    it('AUTH-15, domains/01-auth-account/ui.md §3, D-65: judul tab dan judul kerangka "Persetujuan data" tanpa deskripsi', () => {
        renderPage();

        expect(
            document.title || document.querySelector('title')?.textContent,
        ).toBe('Persetujuan data');
        expect(AcceptConsent.layout).toEqual({ title: 'Persetujuan data' });
    });

    it('AUTH-15, domains/01-auth-account/ui.md §3, D-65: halaman berisi judul teks, versi, teks bergulir, centang, tombol utama, dan Keluar', () => {
        renderPage();

        expect(
            screen.getByRole('heading', {
                level: 2,
                name: 'Pemberitahuan Privasi Fiktif',
            }),
        ).not.toBeNull();
        expect(
            document.querySelector('[data-test="consent-meta"]')?.textContent,
        ).toBe('Versi 2');

        const body = document.querySelector('[data-test="consent-body"]');
        expect(body?.textContent).toContain('Isi fiktif pertama.');
        expect(body?.textContent).toContain('Hak pasien.');
        expect(body?.getAttribute('tabindex')).toBe('0');
        expect(
            screen.getByLabelText('Saya telah membaca dan menyetujui'),
        ).not.toBeNull();
        expect(
            screen.getByRole('button', { name: 'Setuju dan lanjutkan' }),
        ).not.toBeNull();
        expect(screen.getByRole('button', { name: 'Keluar' })).not.toBeNull();
        expect(
            document
                .querySelector('input[name="consent_text_id"]')
                ?.getAttribute('value'),
        ).toBe('7');
    });

    it('AUTH-15, D-65: "Keluar" adalah tombol POST ke logout', () => {
        renderPage();

        const logout = screen.getByRole('button', { name: 'Keluar' });
        expect(logout.getAttribute('data-href')).toBe('/logout');
        expect(logout.getAttribute('data-method')).toBe('post');
    });

    it('AUTH-15, D-65: tanggal berlaku tampil lengkap bila published_at ada', () => {
        renderPage({ published_at: '2026-11-07T09:00:00.000000Z' });

        expect(
            document.querySelector('[data-test="consent-meta"]')?.textContent,
        ).toBe('Versi 2 · Berlaku sejak Sabtu, 7 November 2026');
    });

    it('DL-57 (b5), D-73: tanggal berlaku memakai zona klinik dari shared prop, bukan literal di frontend', () => {
        // 16:30 UTC = 23:30 WIB (Sabtu) tetapi 00:30 WITA (Minggu).
        state.clinicTimezone = 'Asia/Makassar';
        renderPage({ published_at: '2026-11-07T16:30:00.000000Z' });

        expect(
            document.querySelector('[data-test="consent-meta"]')?.textContent,
        ).toBe('Versi 2 · Berlaku sejak Minggu, 8 November 2026');
    });

    it('AUTH-15, domains/01-auth-account/ui.md §3, D-65: published_at null tidak menampilkan baris tanggal berlaku', () => {
        renderPage();

        expect(
            document.querySelector('[data-test="consent-meta"]')?.textContent,
        ).toBe('Versi 2');
        expect(screen.queryByText(/Berlaku sejak/)).toBeNull();
    });

    it('AUTH-15, D-65: persetujuan pertama tidak menampilkan alert versi baru', () => {
        renderPage({ published_at: '2026-11-07T09:00:00.000000Z' }, false);

        expect(document.querySelector('[data-slot="alert"]')).toBeNull();
    });

    it('TC-53, domains/01-auth-account/ui.md §3, D-65: versi baru dengan tanggal menampilkan alert info bertanggal', () => {
        renderPage({ published_at: '2026-11-07T09:00:00.000000Z' }, true);

        const alert = document.querySelector('[data-slot="alert"]');
        expect(alert?.getAttribute('role')).toBe('status');
        expect(alert?.textContent).toBe(
            'Teks persetujuan diperbarui pada Sabtu, 7 November 2026.',
        );
    });

    it('TC-53, D-65: versi baru tanpa tanggal menampilkan alert info tanpa mengarang tanggal', () => {
        renderPage({}, true);

        const alert = document.querySelector('[data-slot="alert"]');
        expect(alert?.getAttribute('role')).toBe('status');
        expect(alert?.textContent).toBe('Teks persetujuan telah diperbarui.');
        expect(screen.queryByText(/diperbarui pada/)).toBeNull();
    });

    it('AUTH-15, D-65: tombol nonaktif sampai dicentang, dengan teks bantuan', () => {
        renderPage();

        const button = screen.getByRole('button', {
            name: 'Setuju dan lanjutkan',
        }) as HTMLButtonElement;
        expect(
            screen.getByText('Centang persetujuan di atas untuk melanjutkan.'),
        ).not.toBeNull();
        expect(button.disabled).toBe(true);

        const checkbox = screen.getByRole('checkbox');
        fireEvent.click(checkbox);

        expect(button.disabled).toBe(false);
        expect(checkbox.getAttribute('aria-checked')).toBe('true');
        expect(
            screen.queryByText(
                'Centang persetujuan di atas untuk melanjutkan.',
            ),
        ).toBeNull();
    });

    it('AUTH-15, D-64: versi basi menampilkan alert danger dari errors.consent_text_id', () => {
        state.errors = {
            consent_text_id:
                'Teks persetujuan telah diperbarui. Muat ulang halaman dan baca versi terbaru.',
        };
        renderPage();

        const alert = document.querySelector('[data-slot="alert"]');
        expect(alert?.getAttribute('role')).toBe('alert');
        expect(alert?.textContent).toBe(
            'Teks persetujuan telah diperbarui. Muat ulang halaman dan baca versi terbaru.',
        );
    });
});
