import type { ComponentProps } from 'react';
import { router } from '@inertiajs/react';
import {
    cleanup,
    fireEvent,
    render,
    screen,
    within,
} from '@testing-library/react';
import { afterEach, expect, it, vi } from 'vite-plus/test';
import { WhatsappNumberTable } from '@/components/admin/whatsapp-number-table';
import { expectEmptyTable } from '@/components/ui/empty-table-expectation';

vi.mock('@inertiajs/react', async (original) => ({
    ...(await original<typeof import('@inertiajs/react')>()),
    router: { post: vi.fn(), get: vi.fn() },
    usePage: () => ({
        url: '/admin/whatsapp',
        props: { clinicTimezone: 'Asia/Jakarta', errors: {} },
    }),
}));
afterEach(() => {
    cleanup();
    vi.clearAllMocks();
});

type Row = ComponentProps<typeof WhatsappNumberTable>['numbers'][number];
const main: Row = {
    session: 'main',
    name: 'Nomor utama (OTP)',
    branch: null,
    phone_masked: '0812••••7890',
    account_name: 'Klinik Edrizal',
    state: 'connected',
    state_label: 'Tersambung',
    last_connected_at: '2026-12-19T02:15:00Z',
    failures_24h: 0,
};
function branch(id: number, name: string, overrides: Partial<Row> = {}): Row {
    return {
        ...main,
        session: `branch:${id}`,
        name,
        branch: { id, name },
        failures_24h: 3,
        ...overrides,
    };
}
const padang = branch(3, 'Cabang Padang');
const solok = branch(7, 'Cabang Solok', {
    state: 'not_configured',
    state_label: 'Belum diatur',
    phone_masked: null,
    account_name: null,
    last_connected_at: null,
    failures_24h: null,
});
function show(numbers: Row[]) {
    render(<WhatsappNumberTable numbers={numbers} />);
    return screen.getByRole('table');
}
function cells(row: number) {
    return within(screen.getAllByRole('row')[row]).getAllByRole('cell');
}
it('D-886, D-895: tujuh kolom berurutan dan nomor utama pertama, tanpa pencarian, paginasi atau antrean', () => {
    const table = show([main, padang]);
    expect(
        within(table)
            .getAllByRole('columnheader')
            .map((h) => h.textContent),
    ).toEqual([
        'Cabang',
        'Nomor WhatsApp',
        'Nama akun',
        'Status',
        'Terakhir tersambung',
        'Gagal kirim 24 jam',
        'Aksi',
    ]);
    expect(cells(1)[0].textContent).toBe(main.name);
    expect(screen.queryByRole('search')).toBeNull();
    expect(screen.queryByRole('navigation')).toBeNull();
    expect(document.body.textContent).not.toContain('Lihat antrean');
});
it('D-883, D-884: nomor tersamar, akun, zona klinik dan nol nyata', () => {
    show([main, padang]);
    const row = cells(1);
    for (const [i, label, value] of [
        [1, 'Nomor:', '0812••••7890'],
        [2, 'Nama akun:', 'Klinik Edrizal'],
        [4, 'Terakhir tersambung:', '19 Des 2026, 09.15 WIB'],
        [5, 'Gagal kirim 24 jam:', '0'],
    ] as const) {
        expect(within(row[i]).getByText(label)).toBeTruthy();
        expect(within(row[i]).getByText(value)).toBeTruthy();
    }
    expect(within(cells(2)[5]).getByText('3')).toBeTruthy();
});
it('D-897: akun LID tersambung tanpa nama atau waktu memakai tanda pisah', () => {
    show([
        {
            ...main,
            phone_masked: null,
            account_name: null,
            last_connected_at: null,
        },
    ]);
    for (const i of [1, 2, 4])
        expect(within(cells(1)[i]).getByText('—')).toBeTruthy();
});
it('D-897, D-888: belum diatur memakai nomor utama, empat sel kosong dan Hubungkan langsung', () => {
    show([solok]);
    const row = cells(1);
    for (const i of [1, 2, 4, 5])
        expect(within(row[i]).getByText('—')).toBeTruthy();
    expect(within(row[3]).getByText('Belum diatur').dataset.tone).toBe(
        'neutral',
    );
    expect(within(row[3]).getByText('(memakai nomor utama)')).toBeTruthy();
    expect(within(row[6]).getAllByRole('button')).toHaveLength(1);
    expect(within(row[6]).queryByRole('link')).toBeNull();
    fireEvent.click(
        screen.getByRole('button', { name: 'Hubungkan Cabang Solok' }),
    );
    expect(screen.queryByRole('dialog')).toBeNull();
    expect(router.post).toHaveBeenCalledWith(
        '/admin/whatsapp/branches/7/connect',
        {},
        expect.any(Object),
    );
});
it.each([
    ['connected', 'success'],
    ['disconnected', 'danger'],
    ['needs_pairing', 'warning'],
    ['not_configured', 'neutral'],
] as const)(
    'D-897: %s memakai label dari server dan nada %s',
    (state, tone) => {
        show([{ ...padang, state, state_label: 'Label Server' }]);
        expect(screen.getByText('Label Server').dataset.tone).toBe(tone);
    },
);
it.each([
    [main, 'connected', null],
    [padang, 'disconnected', null],
    [main, 'needs_pairing', '/admin/whatsapp/main/qr'],
    [
        branch(5, 'Cabang Bukittinggi'),
        'needs_pairing',
        '/admin/whatsapp/branches/5/qr',
    ],
] as const)(
    'D-893: aksi dan menu sesi %o saat %s',
    async (row, state, href) => {
        show([{ ...row, state }]);
        const action = href
            ? screen.getByRole('link', { name: `Scan QR ${row.name}` })
            : screen.getByRole('button', { name: `Sambung ulang ${row.name}` });
        expect(action.dataset.variant).toBe('outline');
        expect(action.getAttribute('href')).toBe(href);
        const trigger = screen.getByRole('button', {
            name: `Menu ${row.name}`,
        });
        fireEvent.keyDown(trigger, { key: 'Enter' });
        const items = await screen.findAllByRole('menuitem');
        expect(items.map((item) => item.textContent)).toEqual(
            href ? ['Sambung ulang', 'Hapus sesi'] : ['Hapus sesi'],
        );
        expect(items.at(-1)?.dataset.variant).toBe('destructive');
    },
);
it.each([[[padang]], [[solok, padang]]])(
    'D-880, D-886: Admin cabang hanya melihat baris yang diberikan sesuai urutan server (%o)',
    (numbers) => {
        show(numbers);
        expect(screen.queryByText(main.name)).toBeNull();
        expect(
            screen
                .getAllByRole('row')
                .slice(1)
                .map((row) => within(row).getAllByRole('cell')[0].textContent),
        ).toEqual(numbers.map((n) => n.name));
    },
);
it('D-895: keadaan kosong menjangkau tujuh kolom', () => {
    expectEmptyTable(
        show([]),
        7,
        'whatsapp-numbers-empty',
        'Belum ada nomor WhatsApp.',
    );
});
