import type { ComponentProps } from 'react';
import { cleanup, render, screen, within } from '@testing-library/react';
import { afterEach, beforeAll, expect, it, vi } from 'vite-plus/test';
import { WhatsappFailedTable } from '@/components/admin/whatsapp-failed-table';
import { singlePage } from '@/components/paginated';
import { expectEmptyTable } from '@/test-support/ui/empty-table-expectation';
import { stubMatchMedia } from '@/test-support/hooks/stub-match-media';

vi.mock('@inertiajs/react', async (original) => ({
    ...(await original<typeof import('@inertiajs/react')>()),
    usePage: () => ({ url: '/admin/whatsapp/queue' }),
    router: { get: vi.fn() },
}));

beforeAll(() => stubMatchMedia());
afterEach(cleanup);

type Row = ComponentProps<typeof WhatsappFailedTable>['failed']['data'][number];
const FAILED: Row = {
    request_id: 'f1000000-0000-4000-8000-000000000004',
    kind_label: 'Ditolak',
    patient_name: 'Budi Santoso',
    phone_masked: '0812••••7890',
    branch_name: 'Cabang Padang',
    state: 'failed',
    state_label: 'Gagal',
    attempt: 3,
    failed_at: '2036-11-10T09:55:00Z',
    can_resend: true,
    not_sent_reason: null,
    resend_blocked_reason: null,
};

function show(rows: Row[] = [FAILED], clinicTimezone = 'Asia/Jakarta') {
    render(
        <WhatsappFailedTable
            failed={singlePage(rows)}
            clinicTimezone={clinicTimezone}
        />,
    );
    return screen.getByRole('table');
}

it('D-907: judul, pengiriman gagal berzona, percobaan terakhir dan paginator', () => {
    const table = show();
    expect(
        within(table)
            .getAllByRole('columnheader')
            .map((head) => head.textContent),
    ).toEqual(['Jenis', 'Penerima', 'Cabang', 'Status', 'Gagal pada', 'Aksi']);
    expect(within(table).getByText('Gagal').dataset.tone).toBe('danger');
    expect(within(table).getByText('ke-3')).toBeTruthy();
    expect(within(table).getByText('10 Nov 2036, 16.55 WIB')).toBeTruthy();
    expect(within(table).getByText('0812••••7890')).toBeTruthy();
    expect(
        within(table).getByRole('button', {
            name: 'Kirim ulang pesan Budi Santoso',
        }),
    ).toBeTruthy();
    expect(
        screen.getByRole('navigation', { name: 'Halaman daftar pesan gagal' }),
    ).toBeTruthy();
    expect(screen.getByLabelText('Baris per halaman')).toBeTruthy();
    expect(screen.queryByRole('search')).toBeNull();
});

it('D-907: waktu gagal mengikuti zona klinik yang diterima', () => {
    expect(
        within(show([FAILED], 'Asia/Makassar')).getByText(
            '10 Nov 2036, 17.55 WITA',
        ),
    ).toBeTruthy();
});

it('D-913: alasan blokir dari server mengisi kolom aksi tanpa tombol Kirim ulang', () => {
    const table = show([
        {
            ...FAILED,
            can_resend: false,
            resend_blocked_reason: 'Pendaftaran sudah berubah',
        },
    ]);
    const action = within(within(table).getAllByRole('row')[1]).getAllByRole(
        'cell',
    )[5];
    expect(action.textContent).toBe('Pendaftaran sudah berubah');
    expect(within(action).queryByRole('button')).toBeNull();
});

it('D-911: tabel gagal kosong mempertahankan enam judul kolom', () => {
    expectEmptyTable(
        show([]),
        6,
        'whatsapp-failed-empty',
        'Belum ada pesan yang gagal terkirim.',
    );
});

it('D-914: "ke-n" tidak terbelah dan nomor tersamar kecil abu-abu hanya mulai md', () => {
    const table = show();
    expect(
        within(table).getByText('ke-3').classList.contains('whitespace-nowrap'),
    ).toBe(true);

    const phone = within(table).getByText('0812••••7890').closest('p');
    expect(phone).not.toBeNull();
    const classes = [...(phone as HTMLElement).classList];
    expect(classes).not.toContain('text-xs');
    expect(classes).not.toContain('text-muted-foreground');
    expect(classes).toContain('md:text-xs');
    expect(classes).toContain('md:text-muted-foreground');
});

it('D-914: di ponsel label nomor dipendekkan menjadi "Nomor:" seperti halaman WhatsApp dan nilainya satu kali di DOM', () => {
    const table = show();
    const label = within(table).getByText('Nomor:');
    expect(label.classList.contains('md:hidden')).toBe(true);
    expect(within(table).queryByText('Nomor tujuan:')).toBeNull();
    expect(within(table).getAllByText('0812••••7890')).toHaveLength(1);
    expect(label.closest('p')?.textContent).toBe('Nomor: 0812••••7890');
});

const NOT_SENT: Row = {
    ...FAILED,
    state_label: 'Tidak dikirim',
    attempt: 0,
    not_sent_reason: 'Jadwal mundur sudah berubah',
    can_resend: false,
    resend_blocked_reason: null,
};

function bodyRow(table: HTMLElement, index: number) {
    return within(within(table).getAllByRole('row')[index + 1]);
}

it('D-969, D-972: "Tidak dikirim" berbadge neutral dengan alasan di bawah badge mulai md sebagai pengganti "percobaan ke-n"', () => {
    const table = show([NOT_SENT]);
    const badge = within(table).getByText('Tidak dikirim');
    expect(badge.dataset.tone).toBe('neutral');
    const status = bodyRow(table, 0).getAllByRole('cell')[3];
    const note = within(status).getByText('Jadwal mundur sudah berubah');
    expect(note.tagName).toBe('P');
    expect(note.classList.contains('text-xs')).toBe(true);
    expect(note.classList.contains('text-muted-foreground')).toBe(true);
    expect(note.classList.contains('max-md:hidden')).toBe(true);
    expect(within(status).queryByText('Alasan:')).toBeNull();
    expect(within(table).queryByText(/percobaan/i)).toBeNull();
    expect(within(table).queryByText(/ke-\d/)).toBeNull();
});

it('D-973: di ponsel alasan menjadi baris rincian berlabel "Alasan:" di sel Gagal pada, bukan di sel Status', () => {
    const table = show([NOT_SENT]);
    const label = within(table).getByText('Alasan:');
    expect(label.classList.contains('md:hidden')).toBe(true);
    const line = label.closest('p');
    expect(line?.textContent).toBe('Alasan: Jadwal mundur sudah berubah');
    expect(line?.classList.contains('md:hidden')).toBe(true);
    const cells = bodyRow(table, 0).getAllByRole('cell');
    expect(cells[4].contains(label)).toBe(true);
    expect(cells[3].contains(label)).toBe(false);
});

it('D-969: alasan sama dengan penolakan Kirim ulang membuat kolom Aksi "—" tanpa tombol', () => {
    const table = show([NOT_SENT]);
    const action = bodyRow(table, 0).getAllByRole('cell')[5];
    expect(action.textContent).toBe('—');
    expect(within(action).queryByRole('button')).toBeNull();
});

it('D-969: alasan beda dengan penolakan Kirim ulang menampilkan teks penolakan di kolom Aksi', () => {
    const table = show([
        {
            ...NOT_SENT,
            not_sent_reason: 'Nomor tujuan sudah berubah',
            resend_blocked_reason: 'Pendaftaran sudah berubah',
        },
    ]);
    const action = bodyRow(table, 0).getAllByRole('cell')[5];
    expect(action.textContent).toBe('Pendaftaran sudah berubah');
    expect(within(action).queryByRole('button')).toBeNull();
    expect(
        within(table).getAllByText('Nomor tujuan sudah berubah'),
    ).toHaveLength(2);
});

it('D-969: nomor berubah dengan can_resend benar tetap menawarkan Kirim ulang dengan nama aksesibel yang sama', () => {
    const table = show([
        {
            ...NOT_SENT,
            not_sent_reason: 'Nomor tujuan sudah berubah',
            can_resend: true,
        },
    ]);
    expect(
        within(table).getByRole('button', {
            name: 'Kirim ulang pesan Budi Santoso',
        }),
    ).toBeTruthy();
    expect(within(table).getByText('Tidak dikirim').dataset.tone).toBe(
        'neutral',
    );
});

it('D-972: baris Gagal dan WhatsApp terputus biasa tetap danger dengan "percobaan ke-n" tanpa "Alasan:"', () => {
    const table = show([
        FAILED,
        {
            ...FAILED,
            request_id: 'f1000000-0000-4000-8000-000000000005',
            state: 'connection_disconnected',
            state_label: 'WhatsApp terputus',
            attempt: 2,
        },
    ]);
    expect(within(table).getByText('Gagal').dataset.tone).toBe('danger');
    expect(within(table).getByText('WhatsApp terputus').dataset.tone).toBe(
        'danger',
    );
    expect(within(table).getByText('ke-3')).toBeTruthy();
    expect(within(table).getByText('ke-2')).toBeTruthy();
    expect(within(table).getAllByText('Percobaan:')).toHaveLength(2);
    expect(within(table).queryByText('Alasan:')).toBeNull();
});
