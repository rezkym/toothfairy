import { act, cleanup, render, screen } from '@testing-library/react';
import { useSyncExternalStore } from 'react';
import type { ReactNode } from 'react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import type { AuditRetentionRow } from '@/components/admin/audit-retention-section';
import Settings from '@/pages/admin/settings';

const state = vi.hoisted(() => ({
    errors: {} as Record<string, string>,
    listeners: new Set<() => void>(),
}));

// `Form` tiruan berlangganan ke `state.errors`: halaman dikompilasi dengan memoisasi, jadi `rerender` dengan props sama tidak
// merender ulang anak `Form`. Berlangganan meniru Inertia yang mendorong `errors` baru ke form yang sama setelah server menjawab.
vi.mock('@inertiajs/react', () => ({
    router: { patch: vi.fn() },
    Head: ({ title }: { title?: string }) => <title>{title}</title>,
    Form: ({ children }: { children: (state: object) => ReactNode }) => {
        const errors = useSyncExternalStore(
            (listener) => {
                state.listeners.add(listener);

                return () => state.listeners.delete(listener);
            },
            () => state.errors,
        );

        return <form>{children({ processing: false, errors })}</form>;
    },
}));

/** Server menjawab dengan `errors` baru pada halaman yang sama. */
function respondWithErrors(errors: Record<string, string>) {
    act(() => {
        state.errors = errors;
        state.listeners.forEach((listener) => listener());
    });
}

beforeEach(() => {
    state.errors = {};
});

afterEach(cleanup);

const AUDIT_RETENTION: AuditRetentionRow[] = [
    {
        log_name: 'medical-records',
        label: 'Rekam medis',
        locked: true,
        retention: 'forever',
    },
    {
        log_name: 'auth',
        label: 'Akun & login',
        locked: false,
        retention: 5,
        estimates: { '1': 120, '2': 40, '3': 0 },
    },
];

function renderPage(capacity = 5) {
    return render(
        <Settings
            systemSettings={{ default_session_capacity: capacity }}
            auditRetention={AUDIT_RETENTION}
        />,
    );
}

function text(selector: string): string | null | undefined {
    return document.querySelector(selector)?.textContent;
}

const SECTION = '[data-test="settings-section-default-session-capacity"]';

// Harapan dipindah dari Browser (D-402): OPS-07, D-109 (teks halaman: judul, h1, seksi "Kuota default sesi" dengan label dan
// deskripsi kiri, field kanan, bantuan, satu tombol Simpan, inputmode numerik) dan design/04-components/01-buttons-forms.md §5 (galat di bawah field,
// `aria-invalid`, `aria-describedby`, fokus ke field; galat hilang saat nilai diperbaiki). Pesan galat Indonesia dari server dibuktikan
// Feature `SystemSettingManagementTest`.
describe('admin/settings (OPS-07, D-109)', () => {
    it('OPS-07, D-109: judul, h1, seksi kuota default (label + deskripsi kiri, field kanan) dan tombol Simpan', () => {
        renderPage(5);

        expect(text('title')).toBe('Pengaturan sistem');
        expect(text('h1')).toBe('Pengaturan sistem');
        expect(text(`${SECTION} h2`)).toBe('Kuota default sesi');
        expect(text('[data-test="settings-section-label"]')).toContain(
            'Jumlah pasien yang dapat mendaftar pada satu sesi. Dipakai sebagai isian awal saat membuat jadwal atau sesi baru. Jadwal dan sesi yang sudah ada tidak berubah.',
        );
        expect(text('label[for="default_session_capacity"]')).toBe(
            'Kuota default',
        );
        expect(
            (
                document.querySelector(
                    '#default_session_capacity',
                ) as HTMLInputElement
            ).value,
        ).toBe('5');
        expect(text('#default_session_capacity-help')).toBe(
            'Isi bilangan bulat 1–65535.',
        );
        expect(
            document
                .querySelector('#default_session_capacity')
                ?.getAttribute('inputmode'),
        ).toBe('numeric');
        expect(text('[data-test="save-default-session-capacity-button"]')).toBe(
            'Simpan',
        );
        expect(document.querySelectorAll('button[type="submit"]').length).toBe(
            1,
        );
    });

    it('D-108: nilai awal mengikuti props, kunci pengaturan terkirim sebagai input tersembunyi', () => {
        renderPage(12);

        expect(
            (
                document.querySelector(
                    '#default_session_capacity',
                ) as HTMLInputElement
            ).value,
        ).toBe('12');
        expect(
            document.querySelector('input[name="key"]')?.getAttribute('value'),
        ).toBe('default_session_capacity');
    });

    it('design/04-components/01-buttons-forms.md §5: tanpa galat, field tidak ditandai invalid dan menunjuk bantuan', () => {
        renderPage();
        const field = document.querySelector('#default_session_capacity');

        expect(field?.getAttribute('aria-invalid')).toBeNull();
        expect(field?.getAttribute('aria-describedby')).toBe(
            'default_session_capacity-help',
        );
        expect(text('#default_session_capacity-error')).toBeUndefined();
    });

    it.each([
        'Isi kuota default.',
        'Kuota default minimal 1.',
        'Kuota default maksimal 65535.',
        'Kuota default harus berupa bilangan bulat.',
    ])(
        'design/04-components/01-buttons-forms.md §5, D-108: galat "%s" di bawah field dengan aria-invalid, aria-describedby, dan fokus ke field',
        (message) => {
            state.errors = { value: message };
            renderPage();
            const field = document.querySelector('#default_session_capacity');

            expect(text('#default_session_capacity-error')).toBe(message);
            expect(field?.getAttribute('aria-invalid')).toBe('true');
            expect(field?.getAttribute('aria-describedby')).toBe(
                'default_session_capacity-error',
            );
            expect(document.activeElement).toBe(field);
        },
    );

    // design/04-components/01-buttons-forms.md §5: perpindahan "galat tampil -> nilai diperbaiki -> galat hilang" pada halaman YANG SAMA (bukan instans baru): server mengirim `errors` kosong setelah simpan berhasil.
    it('design/04-components/01-buttons-forms.md §5: galat value hilang dari halaman yang sama setelah nilai diperbaiki; aria kembali ke bantuan', () => {
        state.errors = { value: 'Kuota default minimal 1.' };
        renderPage();
        const field = () => document.querySelector('#default_session_capacity');

        expect(text('#default_session_capacity-error')).toBe(
            'Kuota default minimal 1.',
        );
        expect(field()?.getAttribute('aria-invalid')).toBe('true');

        state.errors = {};
        respondWithErrors({});

        expect(screen.queryByText('Kuota default minimal 1.')).toBeNull();
        expect(
            document.querySelector('#default_session_capacity-error'),
        ).toBeNull();
        expect(field()?.getAttribute('aria-invalid')).toBeNull();
        expect(field()?.getAttribute('aria-describedby')).toBe(
            'default_session_capacity-help',
        );
    });

    it('design/04-components/01-buttons-forms.md §5: galat key tampil di atas tombol dan hilang dari halaman yang sama setelah diperbaiki', () => {
        state.errors = { key: 'Pengaturan ini tidak tersedia.' };
        renderPage();

        expect(text('#key-error')).toBe('Pengaturan ini tidak tersedia.');

        state.errors = {};
        respondWithErrors({});

        expect(screen.queryByText('Pengaturan ini tidak tersedia.')).toBeNull();
        expect(document.querySelector('#key-error')).toBeNull();
    });

    // D-605, domains/11-admin-settings/ui.md §2.B: seksi "Masa simpan catatan aktivitas" ada di bawah seksi kuota; seksi kuota tidak berubah.
    it('D-605, ui.md §2.B: seksi masa simpan catatan aktivitas tampil di bawah seksi kuota dari prop auditRetention', () => {
        renderPage();

        const sections = [
            ...document.querySelectorAll<HTMLElement>(
                '[data-test^="settings-section-"]:not([data-test="settings-section-label"]):not([data-test="settings-section-panel"])',
            ),
        ].map((element) => element.dataset.test);
        expect(sections).toEqual([
            'settings-section-default-session-capacity',
            'settings-section-audit-retention',
        ]);
        expect(
            document.querySelectorAll('[data-test^="audit-retention-row-"]'),
        ).toHaveLength(2);
    });

    it('D-605: tombol Simpan kuota tetap satu-satunya tombol submit di halaman', () => {
        renderPage();

        expect(document.querySelectorAll('button[type="submit"]').length).toBe(
            1,
        );
    });
});
