import type { ComponentProps } from 'react';
import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
    within,
} from '@testing-library/react';
import { afterEach, expect, it, vi } from 'vite-plus/test';
import { WhatsappQueueTable } from '@/components/admin/whatsapp-queue-table';
import { expectEmptyTable } from '@/test-support/ui/empty-table-expectation';

const post = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', async (original) => ({
    ...(await original<typeof import('@inertiajs/react')>()),
    usePage: () => ({ url: '/admin/whatsapp/queue' }),
    router: { post },
}));

afterEach(() => {
    cleanup();
    vi.restoreAllMocks();
    vi.useRealTimers();
    post.mockReset();
});

type Row = ComponentProps<typeof WhatsappQueueTable>['waiting'][number];
const CHECKED_AT = '2036-11-10T10:00:00Z';
const OTP: Row = {
    request_id: null,
    kind: 'otp',
    kind_label: 'Kode OTP',
    patient_name: null,
    phone_masked: null,
    branch_name: null,
    state: 'queued',
    state_label: 'Dalam antrean',
    sender_state: 'connected',
    attempt: 0,
    scheduled_at: '2036-11-10T10:00:12Z',
    can_send_now: false,
};
const APPROVED: Row = {
    ...OTP,
    request_id: 'f1000000-0000-4000-8000-000000000002',
    kind: 'notification',
    kind_label: 'Disetujui',
    patient_name: 'Budi Santoso',
    phone_masked: '0812••••7890',
    branch_name: 'Cabang Solok',
    attempt: 1,
    can_send_now: true,
};
const REJECTED: Row = {
    ...APPROVED,
    request_id: 'f1000000-0000-4000-8000-000000000003',
    kind_label: 'Ditolak',
    patient_name: 'Siti',
    branch_name: 'Cabang Padang',
    sender_state: 'disconnected',
};

function show(waiting: Row[] = [OTP, APPROVED, REJECTED]) {
    render(<WhatsappQueueTable waiting={waiting} checkedAt={CHECKED_AT} />);
    return screen.getByRole('table');
}

function rowAt(table: HTMLElement, index: number) {
    return within(within(table).getAllByRole('row')[index + 1]);
}

it('D-907: judul kolom persis dan urutan menunggu mengikuti server', () => {
    const table = show();
    expect(
        within(table)
            .getAllByRole('columnheader')
            .map((head) => head.textContent),
    ).toEqual([
        'Jenis',
        'Penerima',
        'Cabang',
        'Status',
        'Jadwal kirim',
        'Aksi',
    ]);
    expect(rowAt(table, 0).getByText('Kode OTP')).toBeTruthy();
    expect(rowAt(table, 1).getByText('Budi Santoso')).toBeTruthy();
    expect(
        rowAt(table, 2).getByText('menunggu WhatsApp tersambung'),
    ).toBeTruthy();
    expect(
        rowAt(table, 2).getByRole('button', {
            name: 'Kirim sekarang pesan Siti',
        }),
    ).toBeTruthy();
    expect(screen.queryByRole('search')).toBeNull();
    expect(screen.queryByRole('navigation')).toBeNull();
});

it('D-907, D-908: OTP anonim tanpa tombol, queued menampilkan percobaan berikutnya dan attempted percobaan berjalan', () => {
    const table = show([
        OTP,
        APPROVED,
        {
            ...REJECTED,
            state: 'attempted',
            state_label: 'Sedang dikirim',
            attempt: 3,
            can_send_now: false,
        },
    ]);
    const otp = rowAt(table, 0);
    const cells = otp.getAllByRole('cell');
    for (const index of [1, 2]) {
        expect(within(cells[index]).getByText('—')).toBeTruthy();
    }
    expect(otp.getByText('ke-1')).toBeTruthy();
    expect(otp.queryByRole('button')).toBeNull();
    expect(rowAt(table, 1).getByText('ke-2')).toBeTruthy();
    const attempted = rowAt(table, 2);
    expect(attempted.getByText('ke-3')).toBeTruthy();
    expect(attempted.getByText('Sedang dikirim').dataset.tone).toBe('info');
    expect(
        within(attempted.getAllByRole('cell')[4]).getByText('—'),
    ).toBeTruthy();
    expect(attempted.queryByRole('button')).toBeNull();
});

it('D-913: baris queued dengan can_send_now false tidak menawarkan aksi', () => {
    show([{ ...APPROVED, can_send_now: false }]);
    expect(screen.queryByRole('button')).toBeNull();
});

it('D-913: Kirim sekarang POST langsung, mempertahankan gulir dan menampilkan Spinner sampai selesai', () => {
    show([APPROVED]);
    const action = screen.getByRole('button', {
        name: 'Kirim sekarang pesan Budi Santoso',
    }) as HTMLButtonElement;
    fireEvent.click(action);
    expect(post).toHaveBeenCalledTimes(1);
    expect(post).toHaveBeenCalledWith(
        '/admin/whatsapp/queue/f1000000-0000-4000-8000-000000000002/send-now',
        {},
        expect.objectContaining({ preserveScroll: true }),
    );
    expect(screen.queryByRole('dialog')).toBeNull();
    expect(action.disabled).toBe(true);
    expect(within(action).getByRole('status')).toBeTruthy();
    act(() => {
        post.mock.calls[0][2].onFinish();
    });
    expect(action.disabled).toBe(false);
});

it('D-911: tabel menunggu kosong mempertahankan enam judul', () => {
    expectEmptyTable(
        show([]),
        6,
        'whatsapp-queue-empty',
        'Belum ada pesan yang menunggu dikirim.',
    );
});

it('D-909: satu interval untuk banyak baris dan hitung mundur turun satu detik', () => {
    vi.useFakeTimers();
    const interval = vi.spyOn(globalThis, 'setInterval');
    const table = show();
    expect(rowAt(table, 0).getByText('dikirim dalam 0:12')).toBeTruthy();
    expect(interval).toHaveBeenCalledTimes(1);
    act(() => {
        vi.advanceTimersByTime(1000);
    });
    expect(rowAt(table, 0).getByText('dikirim dalam 0:11')).toBeTruthy();
    expect(interval).toHaveBeenCalledTimes(1);
});

it('D-914: di ponsel label nomor dipendekkan menjadi "Nomor:" seperti halaman WhatsApp dan nilainya satu kali di DOM', () => {
    const table = show([APPROVED]);
    const label = within(table).getByText('Nomor:');
    expect(label.classList.contains('md:hidden')).toBe(true);
    expect(within(table).queryByText('Nomor tujuan:')).toBeNull();
    expect(within(table).getAllByText('0812••••7890')).toHaveLength(1);
    expect(label.closest('p')?.textContent).toBe('Nomor: 0812••••7890');
});
