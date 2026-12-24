import { act, fireEvent, screen, within } from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import {
    detailFixture,
    historyFixture,
    jsonResponse,
} from '@/components/assistant-calendar/panels/panel-fixtures';
import {
    panelElement,
    cleanupPanels,
    renderPanels,
} from '@/components/assistant-calendar/panels/panel-harness';
import type { CalendarVisitHistory } from '@/types/assistant-calendar';

vi.mock('@inertiajs/react', () => ({
    router: { post: vi.fn(), patch: vi.fn(), put: vi.fn() },
    Link: ({ href, children, ...rest }: { href: string; children: never }) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
}));

// Harapan dari domains/08-assistant-calendar/ui-panels.md §3.12 (D-308, D-311 butir 3), domains/08-assistant-calendar/backend.md §5 (GET …/visit-history, maks 10 + `total`, tanpa
// `internal_note`), domains/08-assistant-calendar/ui.md §4 (teks), design/04-components/05-overlays-feedback.md §8 (skeleton).
const spies = {
    onClose: vi.fn(),
    onStateChange: vi.fn(),
    onChanged: vi.fn(),
    onSavingChange: vi.fn(),
};
let history: CalendarVisitHistory;
let historyResponse: () => Promise<Response>;

beforeEach(() => {
    history = historyFixture();
    historyResponse = async () => jsonResponse(history);
    vi.stubGlobal(
        'fetch',
        vi.fn((url: string) =>
            url.includes('visit-history')
                ? historyResponse()
                : Promise.resolve(jsonResponse(detailFixture())),
        ),
    );
});

afterEach(() => {
    cleanupPanels();
    vi.unstubAllGlobals();
    vi.clearAllMocks();
});

function openHistory() {
    return renderPanels(
        [
            { type: 'detail', appointment_id: 12 },
            { type: 'history', appointment_id: 12 },
        ],
        spies,
    );
}

describe('VisitHistoryPanel (domains/08-assistant-calendar/ui-panels.md §3.12)', () => {
    it('memuat GET …/visit-history saat dibuka dengan skeleton bg-muted', async () => {
        let resolve: (response: Response) => void = () => {};
        historyResponse = () =>
            new Promise<Response>((done) => (resolve = done));
        openHistory();

        await screen.findByRole('dialog', { name: /Riwayat Kunjungan/ });
        const fetchMock = vi.mocked(fetch);
        expect(
            fetchMock.mock.calls.some(
                ([url]) =>
                    url === '/staff/calendar/appointments/12/visit-history',
            ),
        ).toBe(true);
        const loading = document.querySelector(
            '[data-test="visit-history-loading"]',
        );
        expect(loading?.querySelectorAll('.bg-muted').length).toBe(3);

        await act(async () => resolve(jsonResponse(history)));
        expect(await screen.findByText('Gusi bengkak')).not.toBeNull();
    });

    it('terbaru dulu: tanggal panjang, dokter · cabang, bagian catatan berisi saja, tautan Buka kunjungan, "{n} dari {total}"', async () => {
        openHistory();
        await screen.findByText('Gusi bengkak');
        const panel = panelElement('history') as HTMLElement;

        const items = within(panel).getAllByRole('listitem');
        expect(items).toHaveLength(2);
        expect(items[0].textContent).toContain('Selasa, 10 November 2026');
        expect(items[0].textContent).toContain('drg. Rina · Cabang Utama');
        expect(within(items[0]).getByText('Keluhan')).not.toBeNull();
        expect(within(items[0]).getByText('Diagnosis')).not.toBeNull();
        expect(within(items[0]).queryByText('Tindakan')).toBeNull();
        expect(
            within(items[0])
                .getByRole('link', { name: 'Buka kunjungan' })
                .getAttribute('href'),
        ).toBe('/staff/visits/31');
        expect(
            within(items[1]).getByText('Catatan kunjungan ini belum diisi.'),
        ).not.toBeNull();
        expect(
            within(items[1]).queryByRole('link', { name: 'Buka kunjungan' }),
        ).toBeNull();
        expect(within(panel).getByText('2 dari 14')).not.toBeNull();
    });

    it('kartu per kunjungan (D-321 (9)): isi panel --muted, Card putih border/16px/p-4 tanpa bayangan, jarak 12px, tanggal dua baris di kiri', async () => {
        openHistory();
        await screen.findByText('Gusi bengkak');
        const panel = panelElement('history') as HTMLElement;
        const list = within(panel).getByRole('list');
        const items = within(list).getAllByRole('listitem');

        // Latar isi panel --muted; tanpa garis timeline v1 (border-l-2 --table-border) dan tanpa titik.
        expect(list.closest('.bg-muted')).not.toBeNull();
        expect(list.className).not.toContain('border-l-2');
        expect(list.className).toContain('space-y-3');
        expect(panel.querySelector('.border-table-border')).toBeNull();

        for (const item of items) {
            for (const className of [
                'bg-card',
                'border',
                'border-border',
                'rounded-2xl',
                'p-4',
            ]) {
                expect(item.className.split(' ')).toContain(className);
            }
            expect(item.className).not.toMatch(/shadow-(?!none)/);
        }

        // Tanggal dua baris di kiri: bulan singkat 12px --muted-foreground, tanggal 20px/600 tabular-nums; tanggal
        // lengkap (dengan tahun) tetap ada sebagai teks.
        const date = items[0].querySelector('[data-test="visit-date"]');
        expect(date?.getAttribute('aria-hidden')).toBe('true');
        const [month, day] = Array.from(date?.children ?? []);
        expect(month.textContent).toBe('Nov');
        expect(month.className).toContain('text-xs');
        expect(month.className).toContain('text-muted-foreground');
        expect(day.textContent).toBe('10');
        expect(day.className).toContain('text-xl');
        expect(day.className).toContain('font-semibold');
        expect(day.className).toContain('tabular-nums');
        expect(items[0].textContent).toContain('Selasa, 10 November 2026');
        expect(
            items[1].querySelector('[data-test="visit-date"]')?.textContent,
        ).toBe('Okt1');
    });

    it('judul memuat nama pasien dan tombol ">" Tutup panel', async () => {
        openHistory();

        expect(
            await screen.findByRole('dialog', {
                name: 'Riwayat Kunjungan Budi Santoso',
            }),
        ).not.toBeNull();
        expect(
            within(panelElement('history') as HTMLElement).getByRole('button', {
                name: 'Tutup panel',
            }),
        ).not.toBeNull();
    });

    it('kosong: "Belum ada kunjungan sebelumnya."', async () => {
        history = { visits: [], total: 0 };
        openHistory();

        expect(
            await screen.findByText('Belum ada kunjungan sebelumnya.'),
        ).not.toBeNull();
    });

    it('galat: alert danger + "Coba lagi"', async () => {
        historyResponse = async () => jsonResponse({}, 500);
        openHistory();

        expect(
            await screen.findByText('Gagal memuat riwayat kunjungan.'),
        ).not.toBeNull();
        historyResponse = async () => jsonResponse(history);
        fireEvent.click(screen.getByRole('button', { name: 'Coba lagi' }));
        expect(await screen.findByText('Gusi bengkak')).not.toBeNull();
    });
});

// Harapan: domains/08-assistant-calendar/ui-panels.md §3.12 (bagian Tindakan, D-1032).
describe('VisitHistoryPanel: bagian Tindakan (§3.12)', () => {
    const NAMES = [
        { id: 7, name: 'Tambal gigi' },
        { id: 4, name: 'Scaling' },
    ];

    async function firstCard(
        treatment: string | null,
        choices: { id: number; name: string }[],
    ): Promise<HTMLElement> {
        history.visits[0].record = {
            ...history.visits[0].record!,
            complaint: null,
            diagnosis: null,
            treatment,
            treatment_choices: choices,
        };
        openHistory();
        await screen.findByText('2 dari 14');

        return (panelElement('history') as HTMLElement).querySelector(
            'ol > li',
        ) as HTMLElement;
    }

    it('nama lalu catatan di bawah satu judul "Tindakan"', async () => {
        const card = await firstCard('gigi 16, komposit', NAMES);
        const value = within(card).getByText('Tindakan').nextElementSibling!;

        expect(value.textContent).toBe('Tambal gigiScalinggigi 16, komposit');
        expect(
            within(card).queryByText('Catatan kunjungan ini belum diisi.'),
        ).toBeNull();
    });

    it('hanya nama pilihan', async () => {
        const card = await firstCard(null, NAMES);

        expect(
            within(card).getByText('Tindakan').nextElementSibling!.textContent,
        ).toBe('Tambal gigiScaling');
        expect(
            within(card).queryByText('Catatan kunjungan ini belum diisi.'),
        ).toBeNull();
    });

    it('hanya catatan: tanpa daftar nama', async () => {
        const card = await firstCard('gigi 16, komposit', []);
        const value = within(card).getByText('Tindakan').nextElementSibling!;

        expect(value.textContent).toBe('gigi 16, komposit');
        expect(value.querySelector('ul')).toBeNull();
    });

    it('semuanya kosong: "Catatan kunjungan ini belum diisi."', async () => {
        const card = await firstCard(null, []);

        expect(within(card).queryByText('Tindakan')).toBeNull();
        expect(
            within(card).getByText('Catatan kunjungan ini belum diisi.'),
        ).not.toBeNull();
    });
});
