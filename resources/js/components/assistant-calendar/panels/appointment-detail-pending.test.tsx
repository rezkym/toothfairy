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
    detailFixture,
    jsonResponse,
} from '@/components/assistant-calendar/panels/panel-fixtures';
import {
    cleanupPanels,
    panelElement,
    renderPanels,
} from '@/components/assistant-calendar/panels/panel-harness';
import {
    recipientsHookControl,
    recipientsState,
    resetRecipientsHook,
    SITI,
} from '@/components/whatsapp/whatsapp-test-fixtures';
import type { PanelSpies } from '@/components/assistant-calendar/panels/panel-harness';
import type {
    CalendarAppointmentDetail,
    CalendarRescheduleFrom,
} from '@/types/assistant-calendar';

type VisitOptions = {
    onSuccess?: () => void;
    onError?: (errors: Record<string, string>) => void;
    onHttpException?: (response: { status: number }) => boolean | void;
    onFinish?: () => void;
    preserveScroll?: boolean;
};

const router = vi.hoisted(() => ({
    post: vi.fn(),
    patch: vi.fn(),
    put: vi.fn(),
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

// Harapan dari domains/08-assistant-calendar/ui.md §2.9, domains/08-assistant-calendar/ui-panels.md §3.10 (pending D-315, jadwal lama D-323, "Pindahkan…" D-316 (6)), domains/08-assistant-calendar/ui-calendar-grid.md §3.5 (Setujui langsung,
// Tolak = RejectDialog apa adanya, galat approve = toast error + muat ulang), domains/08-assistant-calendar/backend.md §1 (route approve/reject lewat
// `router` Inertia, `actions.approve/reject/reorder/reschedule`, `reschedule_from`), domains/08-assistant-calendar/ui.md §4 (teks).
let detail: CalendarAppointmentDetail;
let fetchMock: ReturnType<typeof vi.fn>;
const onMoveRequest =
    vi.fn<(appointmentId: number, trigger?: HTMLElement | null) => void>();
let spies: PanelSpies;

const RESCHEDULE_FROM: CalendarRescheduleFrom = {
    reference_number: 'TF-0008',
    status: 'registered',
    status_label: 'Terdaftar',
    doctor_name: 'drg. Sari',
    branch_name: 'Cabang Barat',
    branch_timezone: 'Asia/Jakarta',
    starts_at: '2026-11-28T02:00:00.000000Z',
    ends_at: '2026-11-28T04:00:00.000000Z',
    note: 'Jadwal lama dibatalkan bila permintaan ini disetujui.',
};

function pendingFixture(
    overrides: Partial<CalendarAppointmentDetail> = {},
): CalendarAppointmentDetail {
    return detailFixture({
        status: 'pending_approval',
        status_label: 'Menunggu Persetujuan',
        queue_number: null,
        source: 'online',
        source_label: 'Online',
        visit_id: null,
        visit_url: null,
        actions: {
            check_in: false,
            call: false,
            complete: false,
            complete_reason: 'Pendaftaran belum disetujui.',
            mark_no_show: false,
            restore: false,
            cancel: false,
            approve: true,
            reject: true,
            reorder: false,
            reschedule: false,
        },
        reschedule_from: null,
        ...overrides,
    });
}

beforeEach(() => {
    detail = pendingFixture();
    // Pendaftaran fixture (id 12) = pasien ber-HP tanpa akun induk: body tanpa pilihan penerima (pilihan anggota diuji di
    // `whatsapp-send-choice.test.tsx` dan dialog lain).
    recipientsHookControl.state = recipientsState('ready', [
        { ...SITI, appointment_id: 12, patient_name: 'Budi Santoso' },
    ]);
    fetchMock = vi.fn(async () => jsonResponse(detail));
    vi.stubGlobal('fetch', fetchMock);
    spies = {
        onClose: vi.fn(),
        onStateChange: vi.fn(),
        onChanged: vi.fn(),
        onSavingChange: vi.fn(),
        onMoveRequest,
    };
});

afterEach(() => {
    cleanupPanels();
    resetRecipientsHook();
    vi.unstubAllGlobals();
    vi.clearAllMocks();
});

async function openDetail(extra: Partial<PanelSpies> = {}) {
    renderPanels([{ type: 'detail', appointment_id: 12 }], {
        ...spies,
        ...extra,
    });
    await screen.findByText('TF-0012');

    return panelElement('detail') as HTMLElement;
}

function lastPost(): [string, Record<string, unknown>, VisitOptions] {
    return router.post.mock.calls.at(-1) as [
        string,
        Record<string, unknown>,
        VisitOptions,
    ];
}

/** D-847: "Setujui" di kaki panel membuka dialog setujui; "Setujui" di dialog mengirim. Polling dijeda selama dialog terbuka. */
async function approveFromFooter(): Promise<void> {
    fireEvent.click(screen.getByRole('button', { name: 'Setujui' }));
    const dialog = await screen.findByRole('dialog', {
        name: 'Setujui pendaftaran Budi Santoso?',
    });
    expect(spies.onSavingChange).toHaveBeenLastCalledWith(true);
    fireEvent.click(within(dialog).getByRole('button', { name: 'Setujui' }));
}

describe('Panel detail pendaftaran menunggu persetujuan (domains/08-assistant-calendar/ui-panels.md §3.10, D-315)', () => {
    it('kaki: "Setujui" tombol utama penuh lebar dan "Tolak" outline merah menggantikan catatan pemeriksaan dan "Selesai"; No. antrean "—"', async () => {
        const panel = await openDetail();
        const footer = panel.querySelector('footer') as HTMLElement;

        const approve = within(footer).getByRole('button', { name: 'Setujui' });
        expect(approve.getAttribute('data-variant')).toBe('default');
        expect(approve.className).toContain('w-full');
        expect(approve.className).toContain('h-11');
        const reject = within(footer).getByRole('button', { name: 'Tolak' });
        expect(reject.getAttribute('data-variant')).toBe('outline');
        // Warna merah tulisan dibuktikan Browser sebagai warna terhitung dari token --danger-foreground: AssistantCalendarV2Test "D-315, D-323, domains/08-assistant-calendar/ui.md §2.2, …" [D-404].

        expect(
            within(footer).queryByRole('button', { name: 'Selesai' }),
        ).toBeNull();
        expect(
            within(footer).queryByRole('button', {
                name: 'Isi catatan pemeriksaan',
            }),
        ).toBeNull();
        expect(within(footer).queryByText('Buka halaman kunjungan')).toBeNull();
        expect(within(panel).getByText('—')).not.toBeNull();
    });

    it('Setujui = dialog setujui lalu POST approve berisi pilihan Kirim (router, preserveScroll); sukses memuat ulang detail dan onChanged()', async () => {
        await openDetail();
        await approveFromFooter();

        const [url, body, options] = lastPost();
        expect(url).toBe('/staff/appointments/12/approve');
        // D-856: pilihan Kirim ikut terkirim (D-847).
        expect(body).toEqual({ whatsapp_send: true });
        expect(options.preserveScroll).toBe(true);

        const calls = fetchMock.mock.calls.length;
        await act(async () => options.onSuccess?.());
        expect(spies.onChanged).toHaveBeenCalledTimes(1);
        await waitFor(() =>
            expect(fetchMock.mock.calls.length).toBe(calls + 1),
        );
    });

    it('Setujui gagal 422: toast error berisi pesan server dan kalender dimuat ulang (domains/08-assistant-calendar/ui-calendar-grid.md §3.5)', async () => {
        await openDetail();
        await approveFromFooter();

        await act(async () =>
            lastPost()[2].onError?.({
                session: 'Sesi sudah ditutup.',
            }),
        );
        expect(toast.error).toHaveBeenCalledWith(
            'Sesi sudah ditutup.',
            expect.anything(),
        );
        expect(spies.onChanged).toHaveBeenCalledTimes(1);
    });

    it('Tolak membuka RejectDialog yang ada (judul, "Kembali" fokus awal); kirim = POST reject; sukses memuat ulang dan onChanged()', async () => {
        await openDetail();
        fireEvent.click(screen.getByRole('button', { name: 'Tolak' }));

        const dialog = await screen.findByRole('dialog', {
            name: 'Tolak pendaftaran Budi Santoso?',
        });
        await waitFor(() =>
            expect(document.activeElement).toBe(
                within(dialog).getByRole('button', { name: 'Kembali' }),
            ),
        );
        fireEvent.change(within(dialog).getByLabelText('Alasan penolakan'), {
            target: { value: 'Jadwal dokter berubah' },
        });
        fireEvent.click(within(dialog).getByRole('button', { name: 'Tolak' }));

        const [url, body, options] = lastPost();
        expect(url).toBe('/staff/appointments/12/reject');
        // D-856: pilihan Kirim WhatsApp ikut terkirim (D-847).
        expect(body).toEqual({
            rejection_reason: 'Jadwal dokter berubah',
            whatsapp_send: true,
        });
        await act(async () => options.onSuccess?.());
        expect(spies.onChanged).toHaveBeenCalledTimes(1);
    });

    it('tanpa flag approve/reject: tanpa Setujui/Tolak, keterangan alasan server tampil', async () => {
        detail = pendingFixture({
            actions: {
                ...pendingFixture().actions,
                approve: false,
                reject: false,
            },
        });
        const panel = await openDetail();

        expect(
            within(panel).queryByRole('button', { name: 'Setujui' }),
        ).toBeNull();
        expect(
            within(panel).queryByRole('button', { name: 'Tolak' }),
        ).toBeNull();
        expect(
            within(panel).getByText('Pendaftaran belum disetujui.'),
        ).not.toBeNull();
    });
});

describe('Panel detail: putaran perbaikan (R2 + V5)', () => {
    it('B7 (390): badge status di baris sendiri saat sempit (basis-full < sm) agar nama dan No. RM tidak pecah', async () => {
        const panel = await openDetail();
        const status = panel.querySelector(
            '[data-test="patient-card-status"]',
        ) as HTMLElement;

        expect(status.className).toContain('basis-full');
        expect(status.className).toContain('sm:basis-auto');
        const card = status.parentElement as HTMLElement;
        expect(card.className).toContain('flex-wrap');
        const identity = panel.querySelector(
            '[data-test="patient-card-identity"]',
        ) as HTMLElement;
        expect(identity.className).toContain('min-w-0');
        expect(identity.className).toContain('flex-1');
        expect(identity.contains(status)).toBe(false);
    });

    it('R4: polling dijeda selama dialog Tolak dari panel detail terbuka', async () => {
        await openDetail();
        fireEvent.click(screen.getByRole('button', { name: 'Tolak' }));
        const dialog = await screen.findByRole('dialog', {
            name: 'Tolak pendaftaran Budi Santoso?',
        });
        expect(spies.onSavingChange).toHaveBeenLastCalledWith(true);

        fireEvent.click(
            within(dialog).getByRole('button', { name: 'Kembali' }),
        );
        await waitFor(() =>
            expect(spies.onSavingChange).toHaveBeenLastCalledWith(false),
        );
    });

    it('R5: Setujui 404 = tumpukan ditutup + toast akses hilang (sama aksi status panel)', async () => {
        await openDetail();
        await approveFromFooter();
        const options = lastPost()[2];

        await act(async () => {
            expect(options.onHttpException?.({ status: 404 })).toBe(false);
        });
        expect(toast.error).toHaveBeenCalledWith(
            'Anda tidak lagi punya akses ke pendaftaran ini.',
            { duration: Infinity },
        );
        expect(spies.onClose).toHaveBeenCalled();
    });
});

describe('Jadwal lama permintaan pindah jadwal (D-323)', () => {
    it('kotak "Jadwal lama" (sumur --muted): jam + zona · tanggal pendek, dokter · cabang, referensi · status, catatan server apa adanya; label "Pindah jadwal" di header', async () => {
        detail = pendingFixture({ reschedule_from: RESCHEDULE_FROM });
        const panel = await openDetail();

        const box = panel.querySelector(
            '[data-test="reschedule-from"]',
        ) as HTMLElement;
        expect(box.className).toContain('bg-muted');
        expect(within(box).getByText('Jadwal lama')).not.toBeNull();
        expect(box.textContent).toContain('09.00–11.00 WIB · 28 Nov 2026');
        expect(box.textContent).toContain('drg. Sari · Cabang Barat');
        expect(box.textContent).toContain('TF-0008 · Terdaftar');
        expect(
            within(box).getByText(
                'Jadwal lama dibatalkan bila permintaan ini disetujui.',
            ),
        ).not.toBeNull();

        const header = panel.querySelector('header') as HTMLElement;
        expect(within(header).getByText('Pindah jadwal')).not.toBeNull();
        expect(
            within(panel).getByRole('heading', {
                level: 2,
                name: 'Detail Pendaftaran',
            }),
        ).not.toBeNull();
    });

    it('note null: catatan tidak dirender; reschedule_from null: tanpa kotak dan tanpa label', async () => {
        detail = pendingFixture({
            reschedule_from: { ...RESCHEDULE_FROM, note: null },
        });
        const panel = await openDetail();
        const box = panel.querySelector(
            '[data-test="reschedule-from"]',
        ) as HTMLElement;
        expect(box.querySelectorAll('p')).toHaveLength(3);
        cleanupPanels();

        detail = pendingFixture();
        const plain = await openDetail();
        expect(plain.querySelector('[data-test="reschedule-from"]')).toBeNull();
        expect(within(plain).queryByText('Pindah jadwal')).toBeNull();
    });
});

describe('Tombol "Pindahkan…" (D-316 (6), domains/08-assistant-calendar/ui-panels.md §3.10)', () => {
    it('tampil bila actions.reorder atau actions.reschedule; memanggil onMoveRequest(id, tombol)', async () => {
        detail = detailFixture({
            status: 'registered',
            status_label: 'Terdaftar',
            actions: {
                ...detailFixture().actions,
                complete: false,
                complete_reason: 'Pasien belum check-in.',
                reorder: false,
                reschedule: true,
            },
        });
        const panel = await openDetail();

        const move = within(panel).getByRole('button', { name: 'Pindahkan…' });
        expect(move.getAttribute('data-variant')).toBe('outline');
        fireEvent.click(move);
        expect(onMoveRequest).toHaveBeenCalledWith(12, move);
    });

    it('tidak tampil bila reorder dan reschedule false, atau halaman tidak memberi onMoveRequest', async () => {
        detail = detailFixture({
            actions: {
                ...detailFixture().actions,
                reorder: false,
                reschedule: false,
            },
        });
        const panel = await openDetail();
        expect(
            within(panel).queryByRole('button', { name: 'Pindahkan…' }),
        ).toBeNull();
        cleanupPanels();

        detail = detailFixture({
            actions: { ...detailFixture().actions, reorder: true },
        });
        const noProp = await openDetail({ onMoveRequest: undefined });
        expect(
            within(noProp).queryByRole('button', { name: 'Pindahkan…' }),
        ).toBeNull();
    });
});
