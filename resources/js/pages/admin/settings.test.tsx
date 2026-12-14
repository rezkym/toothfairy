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

function renderPage(
    capacity = 5,
    helpContact: HelpContact = {
        help_contact_phone: null,
        help_contact_hours: null,
    },
) {
    return render(
        <Settings
            systemSettings={{ default_session_capacity: capacity }}
            auditRetention={AUDIT_RETENTION}
            helpContact={helpContact}
        />,
    );
}

function text(selector: string): string | null | undefined {
    return document.querySelector(selector)?.textContent;
}

const SECTION = '[data-test="settings-section-default-session-capacity"]';
const HELP_SECTION = '[data-test="settings-section-help-contact"]';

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
        expect(
            document.querySelectorAll(`${SECTION} button[type="submit"]`)
                .length,
        ).toBe(1);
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

    // D-605, D-614, domains/11-admin-settings/ui.md §2.A: Masa simpan catatan aktivitas tepat di bawah seksi kuota, lalu Kontak bantuan.
    it('D-605, D-614, ui.md §2.A: seksi masa simpan catatan aktivitas tepat di bawah seksi kuota (dari prop auditRetention), lalu seksi Kontak bantuan', () => {
        renderPage();

        const sections = [
            ...document.querySelectorAll<HTMLElement>(
                '[data-test^="settings-section-"]:not([data-test="settings-section-label"]):not([data-test="settings-section-panel"])',
            ),
        ].map((element) => element.dataset.test);
        expect(sections).toEqual([
            'settings-section-default-session-capacity',
            'settings-section-audit-retention',
            'settings-section-help-contact',
        ]);
        expect(
            document.querySelectorAll('[data-test^="audit-retention-row-"]'),
        ).toHaveLength(2);
    });

    // Seksi masa simpan tanpa tombol Simpan (ui.md §2.A: tiap pilihan terkirim saat dipilih); seksi kuota dan Kontak bantuan masing-masing
    // punya satu tombol Simpan sendiri (D-610), jadi hitungan tombol submit dilakukan per seksi.
    it('D-605, D-610: tombol submit per seksi: kuota satu, Kontak bantuan satu, masa simpan tidak ada', () => {
        renderPage();

        for (const [section, count] of [
            [SECTION, 1],
            [HELP_SECTION, 1],
            ['[data-test="settings-section-audit-retention"]', 0],
        ] as const) {
            expect(
                document.querySelectorAll(`${section} button[type="submit"]`),
            ).toHaveLength(count);
        }

        expect(document.querySelectorAll('button[type="submit"]')).toHaveLength(
            2,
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

    it('D-610: bagian kuota default tetap ada dan bagian Kontak bantuan tidak membawa input key', () => {
        renderPage();

        expect(text(`${SECTION} h2`)).toBe('Kuota default sesi');
        expect(
            document.querySelector(`${HELP_SECTION} input[name="key"]`),
        ).toBeNull();
    });

    it('D-610: nilai awal kosong bila belum diisi dan mengikuti props bila sudah diisi', () => {
        renderPage();

        expect(input(PHONE).value).toBe('');
        expect(input(HOURS).value).toBe('');

        cleanup();
        renderPage(5, {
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
