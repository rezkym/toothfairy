import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import type { ReactNode } from 'react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import type { QueueAppointment } from '@/components/queue/queue-options';
import { QueueTable } from '@/components/queue/queue-table';
import {
    resetRecipientsHook,
    ResizeObserverStub,
} from '@/test-support/whatsapp/whatsapp-test-fixtures';

const { get, post } = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn() }));

vi.mock('@inertiajs/react', () => ({
    router: { get, post },
    usePage: () => ({ url: '/staff/queue' }),
    Link: ({ href, children }: { href: string; children: ReactNode }) => (
        <a href={typeof href === 'string' ? href : ''}>{children}</a>
    ),
}));

// Sumber harapan: D-271 butir 1-3 ("Tandai tidak hadir" untuk baris terpilih, konfirmasi, ringkasan lewat toast server),
// jawaban orchestrator jalur H (kirim semua id terpilih, backend yang melewati; pilihan bertahan saat polling; setelah
// sukses pilihan di-reset dan fokus ke kotak "Pilih semua baris di halaman ini").
vi.mock(
    '@/hooks/use-whatsapp-recipients',
    async () =>
        (await import('@/test-support/whatsapp/whatsapp-test-fixtures'))
            .recipientsHookMock,
);

beforeEach(() => {
    // Kotak centang Radix di daftar penerima dialog (D-847) memakai ResizeObserver.
    vi.stubGlobal('ResizeObserver', ResizeObserverStub);
});

afterEach(() => {
    resetRecipientsHook();
    vi.unstubAllGlobals();
    cleanup();
    get.mockReset();
    post.mockReset();
});

const ACTIONS = {
    check_in: true,
    call: false,
    complete: false,
    mark_no_show: true,
    restore: false,
};

function row(
    id: number,
    name: string,
    overrides: Partial<QueueAppointment> = {},
): QueueAppointment {
    return {
        id,
        queue_number: id,
        sort_order: id,
        patient_name: name,
        medical_record_number: `RM-2026-${String(id).padStart(5, '0')}`,
        status: 'registered',
        status_label: 'Terdaftar',
        approved_at: null,
        checked_in_at: null,
        visit_url: null,
        actions: ACTIONS,
        ...overrides,
    };
}

const ROWS = [
    row(1, 'Ani'),
    row(2, 'Budi'),
    row(3, 'Citra', {
        status: 'completed',
        status_label: 'Selesai',
        actions: { ...ACTIONS, check_in: false, mark_no_show: false },
    }),
];

function renderTable(rows: QueueAppointment[] = ROWS) {
    return render(
        <QueueTable
            appointments={rows}
            timeZone="Asia/Jakarta"
            processing={false}
            onAction={vi.fn()}
        />,
    );
}

function check(name: string): void {
    fireEvent.click(screen.getByRole('checkbox', { name: `Pilih ${name}` }));
}

function bar(): HTMLElement | null {
    return document.querySelector('[data-test="selected-appointments-bar"]');
}

describe('QueueTable aksi massal Tandai tidak hadir (D-271)', () => {
    it('tanpa pilihan tidak ada bilah aksi', () => {
        renderTable();

        expect(bar()).toBeNull();
    });

    it('dengan pilihan: bilah menampilkan jumlah dan tombol "Tandai tidak hadir"', () => {
        renderTable();

        check('Ani');
        check('Budi');

        expect(bar()?.textContent).toContain('2 dipilih');
        expect(
            screen.getByRole('button', { name: 'Tandai tidak hadir' }),
        ).not.toBeNull();
    });

    it('pilihan bertahan saat data diperbarui (polling) dan baris yang hilang tidak dihitung', () => {
        const { rerender } = renderTable();
        check('Ani');
        check('Budi');

        rerender(
            <QueueTable
                appointments={ROWS.slice(1)}
                timeZone="Asia/Jakarta"
                processing={false}
                onAction={vi.fn()}
            />,
        );

        expect(bar()?.textContent).toContain('1 dipilih');
    });

    it('konfirmasi → POST no-show-selected berisi semua id terpilih, termasuk baris yang tak bisa ditandai (backend yang melewati)', () => {
        renderTable();
        check('Ani');
        check('Citra');
        fireEvent.click(
            screen.getByRole('button', { name: 'Tandai tidak hadir' }),
        );

        expect(screen.getByText('Tandai 2 pasien tidak hadir?')).not.toBeNull();
        expect(
            screen.getByText(
                'Tempat pasien di kuota sesi langsung dibuka kembali. Pasien yang tidak dapat ditandai akan dilewati dan dilaporkan.',
            ),
        ).not.toBeNull();
        fireEvent.click(
            screen.getByRole('button', { name: 'Tandai Tidak Hadir' }),
        );

        expect(post).toHaveBeenCalledTimes(1);
        expect(post.mock.calls[0][0]).toBe(
            '/staff/appointments/no-show-selected',
        );
        // D-856: pilihan Kirim WhatsApp mode banyak ikut terkirim (D-847).
        expect(post.mock.calls[0][1]).toEqual({
            ids: [1, 3],
            whatsapp_send: true,
            whatsapp_excluded_ids: [],
            whatsapp_recipients: {},
        });
    });

    it('isi dialog memakai salinan pilihan saat dibuka (polling tidak menggesernya)', () => {
        const { rerender } = renderTable();
        check('Ani');
        check('Budi');
        fireEvent.click(
            screen.getByRole('button', { name: 'Tandai tidak hadir' }),
        );

        rerender(
            <QueueTable
                appointments={ROWS.slice(1)}
                timeZone="Asia/Jakarta"
                processing={false}
                onAction={vi.fn()}
            />,
        );
        fireEvent.click(
            screen.getByRole('button', { name: 'Tandai Tidak Hadir' }),
        );

        expect(post.mock.calls[0][1]).toEqual({
            ids: [1, 2],
            whatsapp_send: true,
            whatsapp_excluded_ids: [],
            whatsapp_recipients: {},
        });
    });

    it('sukses: pilihan di-reset, bilah hilang, fokus ke kotak "Pilih semua baris di halaman ini"', async () => {
        renderTable();
        check('Ani');
        fireEvent.click(
            screen.getByRole('button', { name: 'Tandai tidak hadir' }),
        );
        fireEvent.click(
            screen.getByRole('button', { name: 'Tandai Tidak Hadir' }),
        );

        act(() => {
            post.mock.calls[0][2].onSuccess();
            post.mock.calls[0][2].onFinish();
        });

        expect(bar()).toBeNull();
        await vi.waitFor(() =>
            expect(document.activeElement?.getAttribute('aria-label')).toBe(
                'Pilih semua baris di halaman ini',
            ),
        );
    });
});
