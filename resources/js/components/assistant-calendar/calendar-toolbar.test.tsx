import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import {
    makeCalendar,
    makeColumn,
} from '@/test-support/assistant-calendar/calendar-fixtures';
import { CalendarToolbar } from '@/components/assistant-calendar/calendar-toolbar';
import type {
    CalendarDoctor,
    CalendarFilters,
} from '@/types/assistant-calendar';

const get = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({
    router: { get },
    usePage: () => ({ url: '/staff/dashboard' }),
    Link: ({
        href,
        children,
        ...props
    }: {
        href: string;
        children: React.ReactNode;
    }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
}));

let phone = false;
let xl = false;

beforeEach(() => {
    phone = false;
    xl = false;
    vi.stubGlobal('matchMedia', (query: string) => ({
        matches: query.includes('max-width') ? phone : xl,
        addEventListener: () => {},
        removeEventListener: () => {},
    }));
});

// Harapan: domains/08-assistant-calendar/ui.md §2.2 (toolbar: "N janji temu" live region W2, "Hari ini" nonaktif bila date == calendar.today (S4),
// panah, tanggal sebagai judul + pemicu pemilih tanggal, Hari/Minggu, Dokter, "N menunggu" (D-315), kesegaran sebaris di
// bawah toolbar varian inline (D-319 (4))), domains/08-assistant-calendar/ui.md §6.2 (ponsel), domains/08-assistant-calendar/ui.md §4 (teks dan aria-label), D-286 (1)/D-301 (nilai
// bawaan tidak ditulis ke URL), design/02-design-tokens.md §9 (kotak ikon `--primary-soft` D-312 U4 (d)).
afterEach(() => {
    cleanup();
    get.mockReset();
    vi.unstubAllGlobals();
});

const DOCTORS: CalendarDoctor[] = [
    { id: 3, display_name: 'drg. Rina', branches: [] },
    { id: 5, display_name: 'drg. Budi', branches: [] },
];
const DAY: CalendarFilters = {
    date: '2026-12-02',
    view: 'day',
    doctor_id: null,
};

function renderToolbar(
    filters: CalendarFilters = DAY,
    props: Partial<Parameters<typeof CalendarToolbar>[0]> = {},
) {
    const onRetry = vi.fn();

    render(
        <CalendarToolbar
            calendar={makeCalendar({ appointment_count: 5 })}
            filters={filters}
            doctors={DOCTORS}
            lastUpdatedAt="2026-11-30T07:32:05.000000Z"
            isStale={false}
            onRetry={onRetry}
            pendingCount={0}
            attentionCount={0}
            onOpenAttention={() => {}}
            {...props}
        />,
    );

    return { onRetry };
}

const visited = (): { url: string; options: Record<string, unknown> } => ({
    url: get.mock.calls[0][0] as string,
    options: get.mock.calls[0][2] as Record<string, unknown>,
});

describe('CalendarToolbar — jumlah janji temu (W2)', () => {
    it('"N janji temu" dalam live region polite+atomic, angka tabular-nums, ikon dalam kotak primary-soft', () => {
        renderToolbar();

        const region = screen.getByText('5').closest('[aria-live]');

        expect(region?.getAttribute('aria-live')).toBe('polite');
        expect(region?.getAttribute('aria-atomic')).toBe('true');
        expect(region?.textContent).toBe('5 janji temu');
        expect(screen.getByText('5').className).toContain('tabular-nums');

        const box = document.querySelector('[data-test="calendar-count-icon"]');

        expect(box?.className).toContain('bg-primary-soft');
        expect(box?.className).toContain('size-10');
        expect(box?.className).toContain('rounded-lg');
        expect(box?.querySelector('svg')?.getAttribute('aria-hidden')).toBe(
            'true',
        );
    });
});

describe('CalendarToolbar — navigasi tanggal lewat Inertia (D-286, D-301)', () => {
    it('"Hari ini" nonaktif bila date sama dengan calendar.today (hari ini di zona sumbu)', () => {
        renderToolbar({ ...DAY, date: '2026-11-30' });

        expect(
            (
                screen.getByRole('button', {
                    name: 'Hari ini',
                }) as HTMLButtonElement
            ).disabled,
        ).toBe(true);
    });

    it('"Hari ini" aktif di tanggal lain dan mengirim date = calendar.today, tanpa query bawaan', () => {
        renderToolbar();

        fireEvent.click(screen.getByRole('button', { name: 'Hari ini' }));

        expect(visited().url).toBe('/staff/dashboard');
        expect(visited().options).toMatchObject({
            preserveScroll: true,
            preserveState: true,
            replace: true,
        });
    });

    it('panah Hari: aria-label "Hari sebelumnya/berikutnya" dan geser satu hari', () => {
        renderToolbar();

        fireEvent.click(
            screen.getByRole('button', { name: 'Hari berikutnya' }),
        );
        expect(
            new URL(visited().url, 'http://x').searchParams.get('date'),
        ).toBe('2026-12-03');

        get.mockReset();
        fireEvent.click(
            screen.getByRole('button', { name: 'Hari sebelumnya' }),
        );
        expect(
            new URL(visited().url, 'http://x').searchParams.get('date'),
        ).toBe('2026-12-01');
    });

    it('Minggu: panah "Pekan …", geser 7 hari, view=week dan dokter tetap di URL', () => {
        renderToolbar({ date: '2026-12-02', view: 'week', doctor_id: 5 });

        fireEvent.click(
            screen.getByRole('button', { name: 'Pekan berikutnya' }),
        );

        const params = new URL(visited().url, 'http://x').searchParams;

        expect(Object.fromEntries(params)).toEqual({
            date: '2026-12-09',
            view: 'week',
            doctor_id: '5',
        });
        expect(
            screen.getByRole('button', { name: 'Pekan sebelumnya' }),
        ).toBeTruthy();
    });

    it('panah ke hari ini kembali ke URL tanpa query (nilai bawaan tidak ditulis)', () => {
        renderToolbar({ ...DAY, date: '2026-12-01' });

        fireEvent.click(
            screen.getByRole('button', { name: 'Hari sebelumnya' }),
        );

        expect(visited().url).toBe('/staff/dashboard');
    });

    it('ToggleGroup Hari/Minggu (aria-label "Tampilan kalender"): Hari terpilih; Minggu → view=week, dokter bawaan tidak ditulis', () => {
        renderToolbar();

        const group = screen.getByRole('radiogroup', {
            name: 'Tampilan kalender',
        });

        expect(group).toBeTruthy();
        expect(
            screen
                .getByRole('radio', { name: 'Hari' })
                .getAttribute('aria-checked'),
        ).toBe('true');

        fireEvent.click(screen.getByRole('radio', { name: 'Minggu' }));

        expect(
            Object.fromEntries(new URL(visited().url, 'http://x').searchParams),
        ).toEqual({ date: '2026-12-02', view: 'week' });
    });

    it('memilih tampilan yang sudah aktif tidak berkunjung', () => {
        renderToolbar();

        fireEvent.click(screen.getByRole('radio', { name: 'Hari' }));

        expect(get).not.toHaveBeenCalled();
    });
});

describe('CalendarToolbar — tanggal sebagai judul (D-319 (4))', () => {
    it('Hari: teks 20px/600 "Rabu, 2 Desember 2026" sebagai tombol ghost pemicu pemilih tanggal; aria-label lengkap', () => {
        renderToolbar();

        const trigger = screen.getByRole('button', {
            name: 'Tanggal: Rabu, 2 Desember 2026, ubah tanggal',
        });

        expect(trigger.textContent).toContain('Rabu, 2 Desember 2026');
        expect(trigger.className).toContain('text-xl');
        expect(trigger.className).toContain('font-semibold');
        expect(trigger.getAttribute('aria-haspopup')).toBe('dialog');
        expect(trigger.querySelector('svg')?.getAttribute('aria-hidden')).toBe(
            'true',
        );
    });

    it('Minggu: rentang tanggal kolom "30 Nov – 6 Des 2026"', () => {
        render(
            <CalendarToolbar
                calendar={makeCalendar({
                    columns: [
                        makeColumn({
                            key: 'day-2026-11-30',
                            date: '2026-11-30',
                        }),
                        makeColumn({
                            key: 'day-2026-12-06',
                            date: '2026-12-06',
                        }),
                    ],
                })}
                filters={{ date: '2026-12-02', view: 'week', doctor_id: 5 }}
                doctors={DOCTORS}
                lastUpdatedAt={null}
                isStale={false}
                onRetry={vi.fn()}
                pendingCount={0}
                attentionCount={0}
                onOpenAttention={() => {}}
            />,
        );

        expect(
            screen.getByRole('button', {
                name: 'Tanggal: 30 Nov – 6 Des 2026, ubah tanggal',
            }),
        ).toBeTruthy();
    });

    it('memilih tanggal di popover = kunjungan Inertia date', () => {
        renderToolbar();

        fireEvent.click(screen.getByRole('button', { name: /^Tanggal: Rabu/ }));
        fireEvent.click(
            screen.getAllByRole('button', {
                name: /(^|, )10 Desember 2026(,|$)/,
            })[0],
        );

        expect(
            new URL(visited().url, 'http://x').searchParams.get('date'),
        ).toBe('2026-12-10');
    });
});

describe('CalendarToolbar — "N menunggu" (D-315)', () => {
    it('disembunyikan bila 0', () => {
        renderToolbar();

        expect(screen.queryByText(/menunggu$/)).toBeNull();
    });

    it('tautan ke Persetujuan: titik warning, teks "6 menunggu", aria-label lengkap', () => {
        renderToolbar(DAY, { pendingCount: 6 });

        const link = screen.getByRole('link', {
            name: '6 pendaftaran menunggu persetujuan, buka Persetujuan',
        });

        expect(link.getAttribute('href')).toBe('/staff/approvals');
        expect(link.textContent).toBe('6 menunggu');
        expect(link.querySelector('[aria-hidden="true"]')?.className).toContain(
            'bg-warning-solid',
        );
        expect(link.className).toContain('h-11');
        expect(link.className).toContain('md:h-8');
    });
});

describe('CalendarToolbar — tata letak (domains/08-assistant-calendar/ui.md §2.2, §6.2)', () => {
    it('satu baris di ≥1280px (xl:flex-row), dua baris di bawahnya; kesegaran di bawah toolbar rata kanan', () => {
        renderToolbar();

        const bar = document.querySelector('[data-test="calendar-toolbar"]');
        const freshness = document.querySelector(
            '[data-test="calendar-freshness"]',
        );

        expect(bar?.className).toContain('xl:flex-row');
        expect(bar?.className).toContain('flex-col');
        expect(freshness?.className).toContain('justify-end');
        expect(bar?.contains(freshness as Node)).toBe(false);
    });

    it('urutan DOM desktop: hitungan, Hari ini, panah, tanggal, tampilan, dokter', () => {
        renderToolbar(DAY, { pendingCount: 2 });

        const order = [
            ...document.querySelectorAll(
                '[data-test="calendar-toolbar"] [data-toolbar-item]',
            ),
        ].map((element) => element.getAttribute('data-toolbar-item'));

        expect(order).toEqual([
            'count',
            'today',
            'arrows',
            'date',
            'view',
            'doctor',
            'pending',
        ]);
    });

    // V5b N3 / OQ-74 (keputusan orchestrator: atur ulang toolbar ponsel, tetap 2 baris): "N menunggu" pindah ke baris kecil
    // hitungan + kesegaran agar tanggal dan pemilih dokter terbaca.
    it('ponsel: baris 1 tanggal + panah + Hari ini; baris 2 tampilan + dokter; hitungan, "N menunggu", dan kesegaran di baris kecil', () => {
        phone = true;
        renderToolbar(DAY, { pendingCount: 2 });

        const order = [
            ...document.querySelectorAll(
                '[data-test="calendar-toolbar"] [data-toolbar-item]',
            ),
        ].map((element) => element.getAttribute('data-toolbar-item'));

        expect(order).toEqual(['date', 'arrows', 'today', 'view', 'doctor']);

        const small = document.querySelector(
            '[data-test="calendar-freshness"]',
        );

        expect(small?.textContent).toContain('5 janji temu');
        expect(small?.querySelector('[aria-live]')).not.toBeNull();
        expect(
            small?.querySelector('[data-toolbar-item="pending"]')?.textContent,
        ).toBe('2 menunggu');
    });

    it('ponsel: judul tanggal pendek 16px "Rab, 2 Des 2026" dengan aria-label tanggal lengkap (V5b N3)', () => {
        phone = true;
        renderToolbar();

        // R2c S2 (WCAG 2.5.3): nama memuat teks tampak pendek, lalu tanggal lengkap.
        const title = screen.getByRole('button', {
            name: 'Tanggal: Rab, 2 Des 2026 (Rabu, 2 Desember 2026), ubah tanggal',
        });

        expect(title.textContent).toContain('Rab, 2 Des 2026');
        expect(title.className).toContain('text-base');
        expect(title.className).not.toContain('text-xl');
        // Cek ulang 390: padding rapat agar tanggal pendek muat utuh di samping panah dan "Hari ini".
        expect(title.className).toContain('px-1');
        // D-329 (R3 no. 8): padding bawaan tombol ber-ikon (`px-3`) menimpa `px-1`; `px-1!` memaksa padding rapat.
        expect(title.className.split(' ')).toContain('px-1!');
    });

    it('ponsel Hari: pemilih dokter tanpa "Semua dokter", bawaan dokter pertama (tafsiran orchestrator)', () => {
        phone = true;
        renderToolbar();

        const combobox = screen.getByRole('combobox', { name: 'Dokter' });

        // Ponsel: pemicu hanya nama dokter agar terbaca di 390px (V5 B5 cek ulang); nama aksesibel tetap "Dokter".
        expect(combobox.textContent).toBe('drg. Rina');

        fireEvent.click(combobox);

        expect(screen.queryByText('Semua dokter')).toBeNull();
    });
});

describe('CalendarToolbar — filter dan kesegaran', () => {
    it('filter "Dokter: Semua" (Hari, desktop)', () => {
        renderToolbar();

        expect(
            screen.getByRole('combobox', { name: 'Dokter' }).textContent,
        ).toBe('Dokter: Semua');
    });

    it('Minggu: filter menampilkan dokter terpilih (wajib satu dokter)', () => {
        renderToolbar({ date: '2026-12-02', view: 'week', doctor_id: 5 });

        expect(
            screen.getByRole('combobox', { name: 'Dokter' }).textContent,
        ).toBe('Dokter: drg. Budi');
    });

    it('kesegaran sebaris (varian inline): segar menampilkan jam zona sumbu; basi tanpa Alert + "Muat ulang" memanggil onRetry', () => {
        const { onRetry } = renderToolbar();

        expect(screen.getByText('Diperbarui 14.32.05')).toBeTruthy();

        cleanup();
        const retry = renderToolbar(DAY, { isStale: true });

        expect(screen.getByText('Belum diperbarui sejak 14.32')).toBeTruthy();
        expect(document.querySelector('[data-slot="alert"]')).toBeNull();

        fireEvent.click(screen.getByRole('button', { name: 'Muat ulang' }));

        expect(retry.onRetry).toHaveBeenCalledTimes(1);
        expect(onRetry).not.toHaveBeenCalled();
    });
});

// R2/V5 putaran perbaikan: B2 (390: judul tanggal tertimpa navigasi), B5 (toolbar ponsel 2 baris, D-319 (7)), B4 (Minggu
// 1 baris ≥1280). jsdom tidak mengukur, jadi yang diuji adalah aturan flex yang menjamin susunan itu.
describe('CalendarToolbar — perbaikan tata letak (B2, B4, B5)', () => {
    it('B2 ponsel: judul tanggal mengisi sisa lebar dan terpotong elipsis; panah dan "Hari ini" tidak menyusut', () => {
        phone = true;
        renderToolbar();

        const date = document.querySelector('[data-toolbar-item="date"]');
        const title = screen.getByRole('button', { name: /^Tanggal:/ });

        expect(date?.className).toContain('min-w-0');
        expect(date?.className).toContain('flex-1');
        expect(title.className).toContain('w-full');
        expect(title.className).toContain('min-w-0');
        expect(title.className).toContain('justify-start');
        expect(title.querySelector('span')?.className).toContain('truncate');
        expect(
            document.querySelector('[data-toolbar-item="arrows"]')?.className,
        ).toContain('shrink-0');
        expect(
            document.querySelector('[data-toolbar-item="today"]')?.className,
        ).toContain('shrink-0');
        // D-329 (R3 no. 8): judul pendek terpanjang ("Kam, 20 Agu 2026", ±141px di 16px/600) muat utuh di 390: "Hari ini"
        // `px-2` dan jarak baris 1 `gap-1` (sebelumnya `px-3` + `gap-2`, cek ulang 390 putaran 2).
        expect(
            document.querySelector('[data-toolbar-item="today"]')?.className,
        ).toMatch(/(^|\s)px-2(\s|$)/);
        expect(date?.parentElement?.className).toMatch(/(^|\s)gap-1(\s|$)/);
    });

    it('B5 ponsel: baris 2 = tampilan + dokter + menunggu dalam satu baris (tanpa bungkus); dokter mengisi sisa lebar', () => {
        phone = true;
        renderToolbar(DAY, { pendingCount: 6 });

        const doctor = document.querySelector('[data-toolbar-item="doctor"]');
        const row = doctor?.parentElement;

        expect(row?.className).toContain('flex-nowrap');
        expect(row?.className).not.toMatch(/(^|\s)flex-wrap/);
        expect(doctor?.className).toContain('min-w-0');
        expect(doctor?.className).toContain('flex-1');
        expect(
            document.querySelector('[data-toolbar-item="view"]')?.className,
        ).toContain('shrink-0');
        expect(row?.querySelector('[data-toolbar-item="pending"]')).toBeNull();
        expect(
            screen.getByRole('combobox', { name: 'Dokter' }).className,
        ).toContain('w-full');
        // D-392 (S1): padding segmen Hari/Minggu di ponsel = layar besar (`px-3`); sebelumnya `px-2` (D-329) dan teks "Minggu"
        // hampir menyentuh tepi pil. Pemilih dokter menyempit ±8px, nama panjang tetap berelipsis.
        for (const name of ['Hari', 'Minggu']) {
            const segment = screen.getByRole('radio', { name });

            expect(segment.classList.contains('px-3')).toBe(true);
            expect(segment.classList.contains('px-2')).toBe(false);
        }
    });

    it('D-392 (S1): kelas segmen Hari/Minggu di ponsel sama persis dengan layar besar', () => {
        const classesOf = () =>
            ['Hari', 'Minggu'].map(
                (name) => screen.getByRole('radio', { name }).className,
            );

        phone = false;
        renderToolbar();
        const desktop = classesOf();
        cleanup();

        phone = true;
        renderToolbar();

        expect(classesOf()).toEqual(desktop);
    });

    it('B4 ≥1280: kelompok kiri tidak membungkus; kontrol kanan menyusut bila perlu (V5b N4)', () => {
        renderToolbar({ date: '2026-12-02', view: 'week', doctor_id: 5 });

        const date = document.querySelector('[data-toolbar-item="date"]');
        const left = date?.parentElement;
        const controls = document.querySelector(
            '[data-toolbar-item="doctor"]',
        )?.parentElement;

        // Diperbarui V5b N4: kelompok kiri utuh (tidak menyusut), kontrol kanan yang menyusut.
        expect(left?.className).toContain('xl:flex-nowrap');
        expect(left?.className).toContain('xl:shrink-0');
        expect(left?.className).toContain('xl:min-w-max');
        expect(date?.className).toContain('min-w-0');
        expect(controls?.className).toContain('xl:flex-nowrap');
        expect(controls?.className).toContain('min-w-0');
    });
});

// V5b N4: toolbar Minggu 1440 — hitungan tidak pecah baris, judul rentang tidak menyusut; pemilih dokter yang menyusut.
describe('CalendarToolbar — Minggu ≥1280 (V5b N4)', () => {
    it('hitungan nowrap, judul tidak menyusut, pemilih dokter menyusut lebih dulu', () => {
        renderToolbar({ date: '2026-12-02', view: 'week', doctor_id: 5 });

        const count = document.querySelector('[data-toolbar-item="count"]');
        const date = document.querySelector('[data-toolbar-item="date"]');
        const doctor = document.querySelector('[data-toolbar-item="doctor"]');

        expect(count?.className).toContain('shrink-0');
        expect(
            document.querySelector('[data-test="calendar-count"]')?.className,
        ).toContain('whitespace-nowrap');
        expect(date?.className).toContain('xl:shrink-0');
        expect(doctor?.className).toContain('min-w-0');
        expect(doctor?.className).toContain('shrink');
        expect(doctor?.parentElement?.className).not.toContain('xl:shrink-0');
        expect(doctor?.parentElement?.className).toContain('min-w-0');
    });
});

// V5c N9: nilai pemilih dokter terpotong dengan elipsis (bukan `clip`), desktop dan ponsel.
describe('CalendarToolbar — elipsis pemilih dokter (V5c N9)', () => {
    it('desktop: pembungkus memaksa nilai Select menjadi blok + truncate (komponen data-table tidak diubah)', () => {
        renderToolbar({ date: '2026-12-02', view: 'week', doctor_id: 5 });

        const doctor = document.querySelector('[data-toolbar-item="doctor"]');

        expect(doctor?.className).toContain(
            '**:data-[slot=select-value]:block!',
        );
        expect(doctor?.className).toContain(
            '**:data-[slot=select-value]:truncate',
        );
    });

    it('ponsel: pemicu memaksa nilai Select menjadi blok + truncate', () => {
        phone = true;
        renderToolbar();

        const trigger = screen.getByRole('combobox', { name: 'Dokter' });

        expect(trigger.className).toContain(
            '*:data-[slot=select-value]:block!',
        );
        expect(trigger.className).toContain(
            '*:data-[slot=select-value]:truncate',
        );
    });
});

// PK-26, D-529, D-694: tombol "{N} perlu ditangani" menurut lebar: ≥1280 di baris kesegaran, 768–1279 di sebelah "N menunggu", ponsel di baris kecil (project_doc/domains/08-assistant-calendar/ui.md §2.2, §2.11, §6.2).
describe('CalendarToolbar — "N perlu ditangani" (PK-26, D-529)', () => {
    it('disembunyikan bila 0', () => {
        renderToolbar(DAY, { attentionCount: 0 });

        expect(
            document.querySelector('[data-test="calendar-attention-button"]'),
        ).toBeNull();
    });

    it('desktop: tampil di kelompok kontrol kanan tepat setelah "N menunggu"; klik memanggil onOpenAttention dengan tombolnya', () => {
        const onOpenAttention = vi.fn();

        renderToolbar(DAY, {
            pendingCount: 2,
            attentionCount: 3,
            onOpenAttention,
        });

        const button = screen.getByRole('button', {
            name: '3 hal perlu ditangani, buka daftar',
        });
        const pending = document.querySelector('[data-toolbar-item="pending"]');

        expect(button.textContent).toBe('3 perlu ditangani');
        expect(pending?.nextElementSibling).toBe(button);

        fireEvent.click(button);

        expect(onOpenAttention).toHaveBeenCalledWith(button);
    });

    it('PK-26: toolbar tetap satu baris di ≥1280 (kontrol kanan xl:flex-nowrap) dengan atau tanpa tombol', () => {
        xl = true;
        renderToolbar(DAY, { pendingCount: 2, attentionCount: 2 });
        const controls = document.querySelector(
            '[data-toolbar-item="doctor"]',
        )?.parentElement;

        expect(controls?.className).toContain('xl:flex-nowrap');
        expect(controls?.className).not.toContain('xl:flex-wrap');
    });

    it('PK-26: ≥1280 tombol hanya satu di DOM, di baris kesegaran sebelum indikator, tanpa menambah tinggi baris (margin negatif), bukan di kontrol kanan', () => {
        xl = true;
        renderToolbar(DAY, { pendingCount: 2, attentionCount: 3 });

        const buttons = document.querySelectorAll(
            '[data-test="calendar-attention-button"]',
        );
        const small = document.querySelector(
            '[data-test="calendar-freshness"]',
        );
        const controls = document.querySelector(
            '[data-toolbar-item="doctor"]',
        )?.parentElement;

        expect(buttons).toHaveLength(1);
        expect(small?.contains(buttons[0])).toBe(true);
        expect(controls?.contains(buttons[0])).toBe(false);
        expect(buttons[0].className).toContain('xl:-mt-1 xl:-mb-2');
        expect(buttons[0].nextElementSibling).toBe(
            small?.querySelector(
                '[data-test="calendar-freshness"] > :last-child',
            ),
        );
        expect(
            document
                .querySelector('[data-test="calendar-toolbar"]')
                ?.compareDocumentPosition(buttons[0]),
        ).toBe(Node.DOCUMENT_POSITION_FOLLOWING);
    });

    it('PK-26: 768–1279 tombol satu-satunya di DOM, di kontrol kanan tepat setelah "N menunggu"', () => {
        renderToolbar(DAY, { pendingCount: 2, attentionCount: 3 });

        expect(
            document.querySelectorAll(
                '[data-test="calendar-attention-button"]',
            ),
        ).toHaveLength(1);
        expect(
            document.querySelector('[data-toolbar-item="pending"]')
                ?.nextElementSibling,
        ).toBe(
            document.querySelector('[data-test="calendar-attention-button"]'),
        );
    });

    it('ponsel: tampil di baris kecil bersama hitungan dan "N menunggu", bukan di baris kontrol', () => {
        phone = true;
        renderToolbar(DAY, { pendingCount: 2, attentionCount: 3 });

        const small = document.querySelector(
            '[data-test="calendar-freshness"]',
        );
        const row = document.querySelector(
            '[data-test="calendar-toolbar"] > div:last-child',
        );

        expect(
            small?.querySelector('[data-test="calendar-attention-button"]'),
        ).not.toBeNull();
        expect(
            row?.querySelector('[data-test="calendar-attention-button"]'),
        ).toBeNull();
    });

    it('ponsel dengan kedua tombol: sebaris di baris kecil; hitungan pindah ke baris kesegaran (grid tidak turun dibanding hanya "N menunggu")', () => {
        phone = true;
        renderToolbar(DAY, { pendingCount: 2, attentionCount: 3 });

        const small = document.querySelector(
            '[data-test="calendar-freshness"]',
        );
        const pending = document.querySelector('[data-toolbar-item="pending"]');
        const attention = document.querySelector(
            '[data-toolbar-item="attention"]',
        );
        const count = document.querySelector('[data-test="calendar-count"]');

        expect(pending?.parentElement).toBe(attention?.parentElement);
        expect(pending?.parentElement?.className).toContain('basis-full');
        expect(small?.contains(count)).toBe(true);
        expect(count?.parentElement).toBe(small);
        expect(
            pending?.parentElement?.compareDocumentPosition(count as Node),
        ).toBe(Node.DOCUMENT_POSITION_FOLLOWING);
    });

    it('ponsel dengan satu tombol (menunggu atau perlu ditangani): susunan hitungan, tombol, kesegaran tanpa pembungkus sendiri', () => {
        phone = true;
        renderToolbar(DAY, { pendingCount: 0, attentionCount: 3 });
        const small = document.querySelector(
            '[data-test="calendar-freshness"]',
        );
        const attention = document.querySelector(
            '[data-toolbar-item="attention"]',
        );

        expect(attention?.parentElement).toBe(small);
        expect(attention?.previousElementSibling).toBe(
            document.querySelector('[data-test="calendar-count"]'),
        );
    });
});
