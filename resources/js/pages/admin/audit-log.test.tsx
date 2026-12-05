import { cleanup, render, screen } from '@testing-library/react';
import {
    afterEach,
    beforeAll,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import type { AuditLogEntry } from '@/components/admin/audit-log-options';
import { stubMatchMedia } from '@/hooks/stub-match-media';
import AuditLog from '@/pages/admin/audit-log';

vi.mock('@inertiajs/react', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/react')>()),
    Head: ({ title }: { title?: string }) => <title>{title}</title>,
    usePage: () => ({
        url: '/admin/audit-log',
        props: { errors: {}, clinicTimezone: 'Asia/Jakarta' },
    }),
}));

beforeAll(() => {
    stubMatchMedia();
});

beforeEach(() => {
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

const ENTRY: AuditLogEntry = {
    id: 41,
    created_at: '2026-11-14T01:00:00.000000Z',
    log_name: 'consents',
    log_label: 'Teks persetujuan',
    description: 'publish_consent_text',
    action_label: 'Aktifkan teks persetujuan',
    causer: { id: 3, name: 'Rina Superadmin' },
    subject: { type_label: 'Teks persetujuan', id: 7 },
    detail: {
        restricted: false,
        info: [],
        before: null,
        after: null,
        changed_fields: null,
    },
};

function renderPage(
    rows: AuditLogEntry[],
    filters: {
        log_name: string | null;
        causer: string | null;
        date_from: string | null;
        date_to: string | null;
    } = { log_name: null, causer: null, date_from: null, date_to: null },
) {
    return render(
        <AuditLog
            logs={{
                data: rows,
                meta: {
                    current_page: 1,
                    per_page: 10,
                    last_page: 1,
                    from: rows.length === 0 ? null : 1,
                    to: rows.length === 0 ? null : rows.length,
                    total: rows.length,
                },
                links: { prev: null, next: null },
            }}
            filters={filters}
            options={{ log_names: [{ value: 'auth', label: 'Akun & login' }] }}
            scope="all"
            practice_roles={[]}
            can_view_medical_logs
            property_labels={{}}
        />,
    );
}

// Harapan dipindah dari Browser (D-402): design/06 §5 baris admin/audit-log (h1, tanpa tombol utama, tabel), D-219 (a), D-288
// (jumlah di rentang baris bawah), D-273 (kosong tetap berbentuk tabel; kalimat "belum ada" vs "tidak cocok").
describe('admin/audit-log (OPS-05, D-219)', () => {
    it('judul halaman dan h1 "Audit log"', () => {
        renderPage([ENTRY]);

        expect(document.querySelector('title')?.textContent).toBe('Audit log');
        expect(
            screen.getByRole('heading', { level: 1, hidden: true }).textContent,
        ).toBe('Audit log');
    });

    it('design/06 §5: tanpa tombol utama di halaman', () => {
        renderPage([ENTRY]);

        // Asersi kelas (`bg-primary-gradient` = tombol utama, design/06 §5): kelas itu satu-satunya penanda tombol utama (Button tanpa atribut varian), jadi diusulkan sebagai pengecualian 06 §E di luar D-385 (2), menunggu keputusan orchestrator (OQ-110).
        const primary = Array.from(
            document.querySelectorAll('button[data-slot="button"]'),
        ).filter((button) => button.className.includes('bg-primary-gradient'));

        expect(primary).toHaveLength(0);
    });

    it('D-288, D-291: jumlah catatan terbaca di rentang baris bawah', () => {
        renderPage([ENTRY, { ...ENTRY, id: 42 }]);

        expect(
            document.querySelector(
                '[data-test="audit-log-pagination"] [data-slot="pagination-range"]',
            )?.textContent,
        ).toBe('1–2 dari 2');
    });

    it('D-273: tanpa filter dan tanpa catatan: "Belum ada catatan audit."', () => {
        renderPage([]);

        expect(
            document.querySelector('[data-test="audit-log-empty"]')
                ?.textContent,
        ).toBe('Belum ada catatan audit.');
    });

    it('D-273: dengan filter dan tanpa hasil: "Tidak ada catatan yang cocok. Periksa filter atau pilih Semua jenis log."', () => {
        renderPage([], {
            log_name: 'auth',
            causer: null,
            date_from: null,
            date_to: null,
        });

        expect(
            document.querySelector('[data-test="audit-log-empty"]')
                ?.textContent,
        ).toBe(
            'Tidak ada catatan yang cocok. Periksa filter atau pilih Semua jenis log.',
        );
    });
});
