import {
    act,
    fireEvent,
    screen,
    waitFor,
    within,
} from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import {
    boxFixture,
    detailFixture,
    jsonResponse,
    moveSessionFixture,
    pendingBoxFixture,
} from '@/components/assistant-calendar/panels/panel-fixtures';
import {
    cleanupPanels,
    panelElement,
    renderPanels,
} from '@/components/assistant-calendar/panels/panel-harness';
import { resetRecipientsHook } from '@/components/whatsapp/whatsapp-test-fixtures';
import type { PanelSpies } from '@/components/assistant-calendar/panels/panel-harness';
import type {
    AssistantCalendar,
    CalendarPanelEntry,
    CalendarSession,
} from '@/types/assistant-calendar';

type VisitOptions = {
    onSuccess?: () => void;
    onError?: (errors: Record<string, string>) => void;
    onFinish?: () => void;
    preserveScroll?: boolean;
};

const router = vi.hoisted(() => ({
    post: vi.fn(),
    patch: vi.fn(),
    put: vi.fn(),
    reload: vi.fn(),
}));
const toast = vi.hoisted(() => ({ error: vi.fn(), success: vi.fn() }));

vi.mock('@inertiajs/react', () => ({
    router,
    Link: ({ href, children, ...rest }: { href: string; children: never }) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
}));
vi.mock('sonner', () => ({ toast }));
vi.mock(
    '@/hooks/use-whatsapp-recipients',
    async () =>
        (await import('@/components/whatsapp/whatsapp-test-fixtures'))
            .recipientsHookMock,
);


// Harapan dari domains/08-assistant-calendar/ui-panels.md §3.9 (D-313, D-317 (iv)), domains/08-assistant-calendar/ui-calendar-grid.md §3.4, §3.5 (anatomi kotak, Setujui/Tolak), domains/08-assistant-calendar/ui.md §2.8 (tumpukan:
// session-list paling bawah, detail/walk-in di atasnya), domains/08-assistant-calendar/ui-panels.md §3.9 (isi dari props kalender,
// sesi hilang = panel menutup diri; reorder `router.post` seluruh id + alasan), domains/08-assistant-calendar/ui.md §4 "Panel daftar sesi",
// design/06-accessibility.md §Kalender asisten (naik/turun, pengumuman), kontrak `SessionListPanelProps`.
const ENTRY: CalendarPanelEntry = {
    type: 'session-list',
    session_id: 10,
    column_key: 'doctor-2',
};
const onMoveRequest =
    vi.fn<(appointmentId: number, trigger?: HTMLElement | null) => void>();
let spies: PanelSpies;

function calendarWith(session: CalendarSession | null): AssistantCalendar {
    return {
        timezone: 'Asia/Jakarta',
        today: '2026-11-30',
        axis: { start_hour: 8, end_hour: 17 },
        appointment_count: 4,
        columns: [
            {
                key: 'doctor-2',
                date: '2026-11-30',
                doctor: { id: 2, display_name: 'drg. Rina' },
                patient_count: 4,
                sessions: session === null ? [] : [session],
                exceptions: [],
            },
        ],
    };
}

function sessionWithPending(
    overrides: Partial<CalendarSession> = {},
): CalendarSession {
    return moveSessionFixture({
        pending_appointments: [
            pendingBoxFixture({ is_reschedule_request: true }),
        ],
        ...overrides,
    });
}

beforeEach(() => {
    vi.stubGlobal(
        'fetch',
        vi.fn(async () => jsonResponse(detailFixture())),
    );
    spies = {
        onClose: vi.fn(),
        onStateChange: vi.fn(),
        onChanged: vi.fn(),
        onSavingChange: vi.fn(),
        onMoveRequest,
        calendar: calendarWith(sessionWithPending()),
    };
});

afterEach(() => {
    cleanupPanels();
    resetRecipientsHook();
    vi.unstubAllGlobals();
    vi.clearAllMocks();
});

async function openList(
    session: CalendarSession | null = sessionWithPending(),
) {
    renderPanels([ENTRY], { ...spies, calendar: calendarWith(session) });

    return (await screen.findByRole('dialog', {
        name: 'Pasien sesi 09.00–12.00 WIB',
    })) as HTMLElement;
}

function list(panel: HTMLElement): HTMLElement {
    return within(panel).getByRole('list', {
        name: 'Pasien sesi 09.00–12.00 WIB',
    });
}

function lastPost(): [string, Record<string, unknown>, VisitOptions] {
    return router.post.mock.calls.at(-1) as [
        string,
        Record<string, unknown>,
        VisitOptions,
    ];
}

describe('SessionListPanel: isi (domains/08-assistant-calendar/ui-panels.md §3.9)', () => {
    it('panel pertama bertanda calendar-panel-session-list: judul h2, meta dokter · cabang · tanggal, badge sesi, "Terisi n/m", tombol "×"', async () => {
        const panel = await openList();

        expect(panel.getAttribute('data-test')).toBe(
            'calendar-panel-session-list',
        );
        const title = within(panel).getByRole('heading', { level: 2 });
        expect(title.getAttribute('tabindex')).toBe('-1');
        expect(panel.textContent).toContain(
            'drg. Rina · Cabang Utama · Senin, 30 November 2026',
        );
        expect(within(panel).getByText('Dibuka')).not.toBeNull();
        expect(within(panel).getByText('Sedang berjalan')).not.toBeNull();
        expect(within(panel).getByText('Terisi 4/6')).not.toBeNull();

        fireEvent.click(within(panel).getByRole('button', { name: 'Tutup' }));
        expect(spies.onClose).toHaveBeenCalledTimes(1);
    });

    it('daftar ol penuh: kotak berantrean urut sort_order lalu pending (badge "Belum disetujui", label "Pindah jadwal"); baris 44px', async () => {
        const panel = await openList();
        const rows = within(list(panel)).getAllByRole('listitem');

        expect(list(panel).tagName).toBe('OL');
        expect(rows).toHaveLength(5);
        expect(
            rows.map((row) => row.getAttribute('data-appointment-id')),
        ).toEqual(['1', '2', '3', '4', '50']);
        expect(rows[0].textContent).toContain('1');
        expect(rows[0].textContent).toContain('Budi Santoso');
        expect(rows[0].textContent).toContain('Terdaftar');
        expect(rows[0].textContent).toContain('Online · RM-0001');
        expect(within(rows[4]).getByText('Belum disetujui')).not.toBeNull();
        expect(within(rows[4]).getByText('Pindah jadwal')).not.toBeNull();
        const open = within(rows[0]).getByRole('button', {
            name: 'No. 1, Budi Santoso, Terdaftar, Online',
        });
        expect(open.className).toContain('min-h-11');
    });

    it('klik baris membuka panel detail di atas panel ini (tumpukan session-list → detail)', async () => {
        const panel = await openList();
        fireEvent.click(
            within(panel).getByRole('button', {
                name: 'No. 2, Sari Dewi, Menunggu, Online',
            }),
        );

        expect(spies.onStateChange).toHaveBeenLastCalledWith(
            expect.objectContaining({
                stack: [ENTRY, { type: 'detail', appointment_id: 2 }],
            }),
        );
        expect(
            await screen.findByRole('dialog', { name: 'Detail Pendaftaran' }),
        ).not.toBeNull();
        expect(panelElement('session-list')?.hasAttribute('inert')).toBe(true);
    });

    it('"Pindahkan {nama}" per baris hanya untuk kotak can_drag → onMoveRequest(id, tombol)', async () => {
        const panel = await openList();

        expect(
            within(panel).queryByRole('button', {
                name: 'Pindahkan Joko Susilo',
            }),
        ).toBeNull();
        expect(
            within(panel).queryByRole('button', {
                name: 'Pindahkan Wati Lestari',
            }),
        ).toBeNull();
        const move = within(panel).getByRole('button', {
            name: 'Pindahkan Budi Santoso',
        });
        fireEvent.click(move);
        expect(onMoveRequest).toHaveBeenCalledWith(1, move);
    });

    it('pending: Setujui dan Tolak selalu tampak; Setujui = dialog setujui lalu POST approve dan onChanged(); Tolak membuka RejectDialog', async () => {
        const panel = await openList();
        const pendingRow = within(list(panel)).getAllByRole('listitem')[4];

        fireEvent.click(
            within(pendingRow).getByRole('button', {
                name: 'Setujui Wati Lestari',
            }),
        );
        // D-847: Setujui satu pendaftaran lewat dialog Kirim WhatsApp; polling dijeda selama dialog terbuka.
        const approveDialog = await screen.findByRole('dialog', {
            name: 'Setujui pendaftaran Wati Lestari?',
        });
        expect(spies.onSavingChange).toHaveBeenLastCalledWith(true);
        fireEvent.click(
            within(approveDialog).getByRole('button', { name: 'Setujui' }),
        );
        const [url, body, options] = lastPost();
        expect(url).toBe('/staff/appointments/50/approve');
        expect(body).toEqual({ whatsapp_send: true });
        await act(async () => options.onSuccess?.());
        expect(spies.onChanged).toHaveBeenCalledTimes(1);

        fireEvent.click(
            within(pendingRow).getByRole('button', {
                name: 'Tolak Wati Lestari',
            }),
        );
        expect(
            await screen.findByRole('dialog', {
                name: 'Tolak pendaftaran Wati Lestari?',
            }),
        ).not.toBeNull();
    });

    it('"Daftarkan pasien" (outline) membuka panel walk-in di atasnya; walk-in tidak tersedia = alasan server', async () => {
        const panel = await openList();
        fireEvent.click(
            within(panel).getByRole('button', { name: 'Daftarkan pasien' }),
        );
        expect(spies.onStateChange).toHaveBeenLastCalledWith(
            expect.objectContaining({
                stack: [
                    ENTRY,
                    expect.objectContaining({
                        type: 'walk-in',
                        session: expect.objectContaining({ id: 10 }),
                    }),
                ],
            }),
        );
        cleanupPanels();

        const closed = await openList(
            sessionWithPending({
                walk_in: { available: false, reason: 'Kuota penuh.' },
            }),
        );
        expect(
            within(closed).queryByRole('button', { name: 'Daftarkan pasien' }),
        ).toBeNull();
        expect(within(closed).getByText('Kuota penuh.')).not.toBeNull();
    });

    it('sesi hilang dari props kalender: panel menutup diri', async () => {
        renderPanels([ENTRY], { ...spies, calendar: calendarWith(null) });

        await waitFor(() => expect(spies.onClose).toHaveBeenCalled());
    });
});

describe('SessionListPanel: putaran perbaikan (R2 + V5)', () => {
    it('B6 (390): baris boleh pecah dua; aksi turun ke baris kedua di ponsel (basis-full < md), nama terpotong elipsis', async () => {
        const panel = await openList();
        const rows = within(list(panel)).getAllByRole('listitem');

        for (const row of [rows[0], rows[4]]) {
            expect(row.className).toContain('flex-wrap');
            const main = row.querySelector(
                '[data-test="session-row-open"]',
            ) as HTMLElement;
            expect(main.className).toContain('basis-full');
            expect(main.className).toContain('md:basis-0');
            expect(main.className).toContain('min-w-0');
            const actions = row.querySelector(
                '[data-test="session-row-actions"]',
            ) as HTMLElement;
            expect(actions.className).toContain('ml-auto');
            expect(main.contains(actions)).toBe(false);
        }
        expect(within(rows[0]).getByText('Budi Santoso').className).toContain(
            'truncate',
        );
        expect(within(rows[4]).getByText('Wati Lestari').className).toContain(
            'truncate',
        );
        // Isi panel tidak bergulir mendatar.
        expect((list(panel).parentElement as HTMLElement).className).toContain(
            'overflow-x-hidden',
        );
    });

    it('R10: baris menunggu berbingkai putus-putus 2px (sama kotak kalender)', async () => {
        const panel = await openList();
        const pendingRow = within(list(panel)).getAllByRole('listitem')[4];

        expect(pendingRow.className.split(' ')).toContain('border-2');
        expect(pendingRow.className).toContain('border-dashed');
    });

    // D-363/D-364 (keputusan user D-360): baris panel memakai peta warna kalender yang sama dengan kotak di grid
    // (Menunggu kuning, Tidak hadir netral, Sedang Diperiksa tint oranye tanpa garis kiri).
    it('D-363: latar baris = peta warna kalender (waiting warning, no_show muted, in_service primary-soft tanpa garis kiri)', async () => {
        const panel = await openList(
            moveSessionFixture({
                appointments: [
                    boxFixture({
                        id: 1,
                        status: 'waiting',
                        status_label: 'Menunggu',
                    }),
                    boxFixture({
                        id: 2,
                        queue_number: 2,
                        sort_order: 2,
                        status: 'no_show',
                        status_label: 'Tidak Hadir',
                    }),
                    boxFixture({
                        id: 3,
                        queue_number: 3,
                        sort_order: 3,
                        status: 'in_service',
                        status_label: 'Sedang Diperiksa',
                    }),
                ],
                pending_appointments: [],
            }),
        );
        const rows = within(list(panel)).getAllByRole('listitem');

        expect(rows[0].className).toContain('bg-warning-soft');
        expect(rows[1].className).toContain('bg-muted');
        expect(rows[1].className).not.toContain('bg-danger-soft');
        expect(rows[2].className).toContain('bg-primary-soft');
        expect(rows[2].className).not.toContain('border-l-3');
    });

    it('R4: polling dijeda selama dialog Tolak dari panel terbuka', async () => {
        const panel = await openList();
        const pendingRow = within(list(panel)).getAllByRole('listitem')[4];
        fireEvent.click(
            within(pendingRow).getByRole('button', {
                name: 'Tolak Wati Lestari',
            }),
        );
        const dialog = await screen.findByRole('dialog', {
            name: 'Tolak pendaftaran Wati Lestari?',
        });
        expect(spies.onSavingChange).toHaveBeenLastCalledWith(true);

        fireEvent.click(
            within(dialog).getByRole('button', { name: 'Kembali' }),
        );
        await waitFor(() =>
            expect(spies.onSavingChange).toHaveBeenLastCalledWith(false),
        );
    });

    it('R5: Setujui gagal 422 = toast error tetap tampil + muat ulang; 403/404 = toast akses hilang + muat ulang', async () => {
        const panel = await openList();
        const approveButton = () =>
            within(within(list(panel)).getAllByRole('listitem')[4]).getByRole(
                'button',
                { name: 'Setujui Wati Lestari' },
            );
        // D-847: tombol baris membuka dialog setujui; "Setujui" di dialog mengirim.
        const confirmApprove = async () =>
            fireEvent.click(
                within(
                    await screen.findByRole('dialog', {
                        name: 'Setujui pendaftaran Wati Lestari?',
                    }),
                ).getByRole('button', { name: 'Setujui' }),
            );

        fireEvent.click(approveButton());
        await confirmApprove();
        await act(async () =>
            lastPost()[2].onError?.({ session: 'Sesi sudah ditutup.' }),
        );
        expect(toast.error).toHaveBeenLastCalledWith('Sesi sudah ditutup.', {
            duration: Infinity,
        });
        expect(spies.onChanged).toHaveBeenCalledTimes(1);

        fireEvent.click(approveButton());
        await confirmApprove();
        const options = lastPost()[2] as VisitOptions & {
            onHttpException?: (response: { status: number }) => boolean;
        };
        await act(async () => {
            expect(options.onHttpException?.({ status: 403 })).toBe(false);
        });
        expect(toast.error).toHaveBeenLastCalledWith(
            'Anda tidak lagi punya akses ke pendaftaran ini.',
            { duration: Infinity },
        );
        expect(spies.onChanged).toHaveBeenCalledTimes(2);
    });
});

describe('SessionListPanel: mode "Atur urutan" (D-317 (iv))', () => {
    async function enterMode() {
        const panel = await openList();
        fireEvent.click(
            within(panel).getByRole('button', { name: 'Atur urutan' }),
        );

        return panel;
    }

    it('tombol hanya bila sesi can_reorder dan ≥2 kotak can_reorder', async () => {
        const panel = await openList(
            sessionWithPending({ can_reorder: false }),
        );
        expect(
            within(panel).queryByRole('button', { name: 'Atur urutan' }),
        ).toBeNull();
    });

    it('masuk mode: onSavingChange(true); kotak lain "Tidak bisa dipindah"; tiap kotak bisa diurutkan punya pegangan drag + Naikkan/Turunkan', async () => {
        const panel = await enterMode();

        expect(spies.onSavingChange).toHaveBeenLastCalledWith(true);
        expect(within(panel).getByText('Tidak bisa dipindah')).not.toBeNull();
        for (const name of ['Budi Santoso', 'Sari Dewi', 'Dewi Anggraini']) {
            expect(
                within(panel).getByRole('button', { name: `Naikkan ${name}` }),
            ).not.toBeNull();
            expect(
                within(panel).getByRole('button', { name: `Turunkan ${name}` }),
            ).not.toBeNull();
            expect(
                within(panel).getByRole('button', { name: `Seret ${name}` }),
            ).not.toBeNull();
        }
        expect(
            within(panel).queryByRole('button', {
                name: 'Naikkan Joko Susilo',
            }),
        ).toBeNull();
    });

    it('Turunkan: urutan berubah melompati kotak tetap, fokus mengikuti, pengumuman aria-live; simpan = router.post seluruh id + alasan', async () => {
        const panel = await enterMode();
        fireEvent.click(
            within(panel).getByRole('button', {
                name: 'Turunkan Budi Santoso',
            }),
        );

        const ids = within(list(panel))
            .getAllByRole('listitem')
            .map((row) => row.getAttribute('data-appointment-id'));
        // Joko (Sedang Diperiksa) tetap di posisi ke-3.
        expect(ids).toEqual(['2', '1', '3', '4']);
        await waitFor(() =>
            expect(document.activeElement).toBe(
                within(panel).getByRole('button', {
                    name: 'Turunkan Budi Santoso',
                }),
            ),
        );
        const live = panel.querySelector('[aria-live="polite"]');
        expect(live?.textContent).toBe(
            'Budi Santoso dipindah ke posisi 2 dari 3.',
        );

        const save = within(panel).getByRole('button', {
            name: 'Simpan urutan',
        });
        fireEvent.change(
            within(panel).getByLabelText('Alasan perubahan urutan'),
            { target: { value: 'Pasien lansia' } },
        );
        fireEvent.click(save);
        const [url, body, options] = lastPost();
        expect(url).toBe('/staff/queue/10/reorder');
        expect(body).toEqual({
            ordered_appointment_ids: [2, 1, 4],
            reason: 'Pasien lansia',
        });

        await act(async () => {
            options.onSuccess?.();
            options.onFinish?.();
        });
        expect(spies.onChanged).toHaveBeenCalledTimes(1);
        expect(spies.onSavingChange).toHaveBeenLastCalledWith(false);
        expect(
            within(panel).queryByRole('button', { name: 'Simpan urutan' }),
        ).toBeNull();
    });

    it('alasan wajib: Simpan urutan nonaktif bila kosong; "Kembali" keluar mode tanpa simpan', async () => {
        const panel = await enterMode();

        expect(
            within(panel).getByRole('button', { name: 'Simpan urutan' }),
        ).toHaveProperty('disabled', true);
        fireEvent.click(within(panel).getByRole('button', { name: 'Kembali' }));
        expect(router.post).not.toHaveBeenCalled();
        expect(spies.onSavingChange).toHaveBeenLastCalledWith(false);
        expect(
            within(panel).getByRole('button', { name: 'Atur urutan' }),
        ).not.toBeNull();
    });

    it('422 daftar berubah: Alert danger pesan server + "Muat ulang" (keluar mode, kalender dimuat ulang)', async () => {
        const panel = await enterMode();
        fireEvent.change(
            within(panel).getByLabelText('Alasan perubahan urutan'),
            { target: { value: 'x' } },
        );
        fireEvent.click(
            within(panel).getByRole('button', { name: 'Simpan urutan' }),
        );
        await act(async () =>
            lastPost()[2].onError?.({
                ordered_appointment_ids: 'Daftar antrean sudah berubah.',
            }),
        );

        const alert = within(panel).getByRole('alert');
        expect(alert.textContent).toContain('Daftar antrean sudah berubah.');
        fireEvent.click(
            within(alert).getByRole('button', { name: 'Muat ulang' }),
        );
        expect(spies.onChanged).toHaveBeenCalledTimes(1);
        expect(spies.onSavingChange).toHaveBeenLastCalledWith(false);
    });
});
