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
import type { SessionQuotaRow } from '@/components/admin/session-quota-types';
import Settings from '@/pages/admin/settings';

type HelpContact = {
    help_contact_phone: string | null;
    help_contact_hours: string | null;
};

const state = vi.hoisted(() => ({
    errors: {} as Record<string, string>,
    listeners: new Set<() => void>(),
}));

// `Form` tiruan berlangganan ke `state.errors`: halaman dikompilasi dengan memoisasi, jadi `rerender` dengan props sama tidak
// merender ulang anak `Form`. Berlangganan meniru Inertia yang mendorong `errors` baru ke form yang sama setelah server menjawab.
vi.mock('@inertiajs/react', () => ({
    router: { patch: vi.fn(), get: vi.fn() },
    usePage: () => ({
        url: '/admin/settings',
        props: { errors: {}, clinicTimezone: 'Asia/Jakarta' },
    }),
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

const QUOTAS: SessionQuotaRow[] = [
    {
        branch_id: 4,
        branch_name: 'Cabang Alpha',
        timezone: 'Asia/Jakarta',
        initial_capacity: 5,
        max_capacity: 10,
        updated_by_name: null,
        updated_at: null,
    },
];

function renderPage(
    helpContact: HelpContact | undefined = {
        help_contact_phone: null,
        help_contact_hours: null,
    },
    superadmin = true,
) {
    return render(
        <Settings
            sessionQuotas={QUOTAS}
            quotaDefaults={
                superadmin
                    ? { initial_capacity: 5, max_capacity: 10 }
                    : undefined
            }
            canApplyToAll={superadmin}
            auditRetention={superadmin ? AUDIT_RETENTION : undefined}
            helpContact={superadmin ? helpContact : undefined}
        />,
    );
}

function text(selector: string): string | null | undefined {
    return document.querySelector(selector)?.textContent;
}

const SECTION = '[data-test="settings-section-session-quota"]';
const HELP_SECTION = '[data-test="settings-section-help-contact"]';

function sectionIds(): (string | undefined)[] {
    return [
        ...document.querySelectorAll<HTMLElement>(
            '[data-test^="settings-section-"]:not([data-test="settings-section-label"]):not([data-test="settings-section-panel"])',
        ),
    ].map((element) => element.dataset.test);
}

// Harapan dipindah dari Browser (D-402): OPS-07, D-109 (judul halaman, h1) dan D-624, D-625 (seksi "Kuota per cabang" menggantikan "Kuota
// default sesi"; Admin cabang hanya melihat seksi kuota). Isi seksi kuota dibuktikan `session-quota-section.test.tsx`; pesan galat server
// dibuktikan Feature `SystemSettingManagementTest`.
describe('admin/settings (OPS-07, D-109, D-624, D-625)', () => {
    it('OPS-07, D-109: judul dan h1 Pengaturan sistem; seksi pertama "Kuota per cabang" menggantikan kuota default global', () => {
        renderPage();

        expect(text('title')).toBe('Pengaturan sistem');
        expect(text('h1')).toBe('Pengaturan sistem');
        expect(text(`${SECTION} h2`)).toBe('Kuota per cabang');
        expect(document.querySelector('#default_session_capacity')).toBeNull();
        expect(document.querySelector('input[name="key"]')).toBeNull();
    });

    // D-605, D-614, domains/11-admin-settings/ui.md §2.A: Masa simpan catatan aktivitas tepat di bawah seksi kuota, lalu Kontak bantuan.
    it('D-605, D-614, ui.md §2.A: Superadmin melihat seksi kuota, masa simpan catatan aktivitas (dari prop auditRetention), lalu Kontak bantuan', () => {
        renderPage();

        expect(sectionIds()).toEqual([
            'settings-section-session-quota',
            'settings-section-audit-retention',
            'settings-section-help-contact',
        ]);
        expect(
            document.querySelectorAll('[data-test^="audit-retention-row-"]'),
        ).toHaveLength(2);
        expect(
            document.querySelector(
                '[data-test="apply-session-quota-all-button"]',
            ),
        ).not.toBeNull();
    });

    it('D-625: Admin cabang hanya melihat seksi kuota, tanpa tombol terapkan, masa simpan, dan Kontak bantuan', () => {
        renderPage(undefined, false);

        expect(sectionIds()).toEqual(['settings-section-session-quota']);
        expect(
            screen.queryByRole('button', { name: 'Terapkan ke semua cabang' }),
        ).toBeNull();
        expect(
            screen.getByRole('button', { name: 'Ubah kuota Cabang Alpha' }),
        ).not.toBeNull();
    });

    // Seksi kuota memakai dialog (tanpa tombol submit di halaman); masa simpan tanpa tombol Simpan (ui.md §2.A); Kontak bantuan satu (D-610).
    it('D-605, D-610: tombol submit di halaman: hanya Kontak bantuan satu; kuota (dialog) dan masa simpan tidak ada', () => {
        renderPage();

        for (const [section, count] of [
            [SECTION, 0],
            [HELP_SECTION, 1],
            ['[data-test="settings-section-audit-retention"]', 0],
        ] as const) {
            expect(
                document.querySelectorAll(`${section} button[type="submit"]`),
            ).toHaveLength(count);
        }

        expect(document.querySelectorAll('button[type="submit"]')).toHaveLength(
            1,
        );
    });
});

const PHONE = '#help_contact_phone';
const HOURS = '#help_contact_hours';

function input(selector: string): HTMLInputElement {
    return document.querySelector(selector) as HTMLInputElement;
}

// D-610, D-611, D-613 (domains/11-admin-settings/ui.md §4): seksi "Kontak bantuan" memakai SettingsSection, dua isian, tombol
// Simpan sendiri, dan galat server terikat ke isiannya. Pesan galat Indonesia dibuktikan Feature `HelpContactSettingTest`.
describe('admin/settings: seksi Kontak bantuan (D-610, D-613)', () => {
    it('D-610: seksi Kontak bantuan berjudul, berdeskripsi, dengan label, bantuan, penanda opsional, dan satu tombol Simpan sendiri', () => {
        renderPage();

        expect(text(`${HELP_SECTION} h2`)).toBe('Kontak bantuan');
        expect(
            text(`${HELP_SECTION} [data-test="settings-section-label"]`),
        ).toContain(
            'Nomor yang dapat dihubungi pasien bila kode OTP gagal dikirim. Sebelum diisi, pasien diminta menghubungi petugas klinik.',
        );
        expect(text('label[for="help_contact_phone"]')).toBe(
            'Nomor bantuan klinik',
        );
        expect(text('#help_contact_phone-help')).toBe(
            'Sebaiknya bukan nomor WhatsApp yang dipakai sistem. Contoh: 0751 123456.',
        );
        expect(text('label[for="help_contact_hours"]')).toBe(
            'Jam layanan (opsional)',
        );
        expect(text('#help_contact_hours-help')).toBe(
            'Contoh: Senin–Sabtu, 08.00–16.00 WIB.',
        );
        expect(input(PHONE).getAttribute('inputmode')).toBe('tel');
        expect(text('[data-test="save-help-contact-button"]')).toBe('Simpan');
        expect(
            document.querySelectorAll(`${HELP_SECTION} button[type="submit"]`)
                .length,
        ).toBe(1);
    });

    it('D-610: bagian kuota tetap ada dan bagian Kontak bantuan tidak membawa input key', () => {
        renderPage();

        expect(text(`${SECTION} h2`)).toBe('Kuota per cabang');
        expect(
            document.querySelector(`${HELP_SECTION} input[name="key"]`),
        ).toBeNull();
    });

    it('D-610: nilai awal kosong bila belum diisi dan mengikuti props bila sudah diisi', () => {
        renderPage();

        expect(input(PHONE).value).toBe('');
        expect(input(HOURS).value).toBe('');

        cleanup();
        renderPage({
            help_contact_phone: '0751 123456',
            help_contact_hours: 'Senin–Sabtu, 08.00–16.00 WIB.',
        });

        expect(input(PHONE).value).toBe('0751 123456');
        expect(input(HOURS).value).toBe('Senin–Sabtu, 08.00–16.00 WIB.');
    });

    it('design/04-components/01-buttons-forms.md §5: tanpa galat, isian tidak invalid dan menunjuk bantuan', () => {
        renderPage();

        for (const field of ['help_contact_phone', 'help_contact_hours']) {
            const element = document.querySelector(`#${field}`);

            expect(element?.getAttribute('aria-invalid')).toBeNull();
            expect(element?.getAttribute('aria-describedby')).toBe(
                `${field}-help`,
            );
        }
    });

    it.each([
        ['help_contact_phone', 'Isi nomor bantuan klinik.'],
        [
            'help_contact_phone',
            'Nomor bantuan klinik hanya boleh berisi angka, spasi, tanda hubung, dan tanda + di depan, dengan 8–15 angka.',
        ],
        ['help_contact_phone', 'Nomor bantuan klinik maksimal 30 karakter.'],
        ['help_contact_hours', 'Jam layanan maksimal 100 karakter.'],
    ])(
        'design/04-components/01-buttons-forms.md §5, design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis, D-613: galat %s "%s" di bawah isiannya dengan aria-invalid dan aria-describedby',
        (field, message) => {
            state.errors = { [field]: message };
            renderPage();
            const element = document.querySelector(`#${field}`);

            expect(text(`#${field}-error`)).toBe(message);
            expect(element?.getAttribute('aria-invalid')).toBe('true');
            expect(element?.getAttribute('aria-describedby')).toBe(
                `${field}-error ${field}-help`,
            );
        },
    );

    it('design/04-components/01-buttons-forms.md §5: fokus pindah ke isian bergalat pertama dan galat hilang dari halaman yang sama setelah diperbaiki', () => {
        state.errors = { help_contact_phone: 'Isi nomor bantuan klinik.' };
        renderPage();

        expect(document.activeElement).toBe(input(PHONE));

        state.errors = {};
        respondWithErrors({});

        expect(screen.queryByText('Isi nomor bantuan klinik.')).toBeNull();
        expect(input(PHONE).getAttribute('aria-invalid')).toBeNull();
        expect(input(PHONE).getAttribute('aria-describedby')).toBe(
            'help_contact_phone-help',
        );
    });
});
