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
    wizardFixture,
} from '@/components/assistant-calendar/panels/panel-fixtures';
import {
    panelElement,
    cleanupPanels,
    renderPanels,
} from '@/components/assistant-calendar/panels/panel-harness';
import {
    recipientsHookControl,
    recipientsState,
    resetRecipientsHook,
    SITI,
} from '@/components/whatsapp/whatsapp-test-fixtures';
import type { CalendarAppointmentDetail } from '@/types/assistant-calendar';

type VisitOptions = {
    onSuccess?: () => void;
    onError?: (errors: Record<string, string>) => void;
    onHttpException?: (response: { status: number }) => boolean | void;
    onFinish?: () => void;
    preserveScroll?: boolean;
    preserveState?: boolean;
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

// Harapan dari domains/08-assistant-calendar/ui.md §2.9, domains/08-assistant-calendar/ui-panels.md §3.10 (D-310 butir 2, 5, 6; D-312 U3), domains/08-assistant-calendar/backend.md §1 dan §5 (JSON detail, `actions`, `complete_reason`,
// route lama lewat `router` Inertia, 403/404 menutup tumpukan), design/04-components/05-overlays-feedback.md §1 (dialog batal), design/04-components/05-overlays-feedback.md §8 (skeleton `bg-muted`),
// domains/08-assistant-calendar/ui.md §4 (teks).
const spies = {
    onClose: vi.fn(),
    onStateChange: vi.fn(),
    onChanged: vi.fn(),
    onSavingChange: vi.fn(),
};
let detail: CalendarAppointmentDetail;
let fetchMock: ReturnType<typeof vi.fn>;

beforeEach(() => {
    detail = detailFixture();
    // Pendaftaran fixture (id 12) = pasien ber-HP tanpa akun induk: body tanpa pilihan penerima (pilihan anggota diuji di
    // `whatsapp-send-choice.test.tsx` dan dialog lain).
    recipientsHookControl.state = recipientsState('ready', [
        { ...SITI, appointment_id: 12, patient_name: 'Budi Santoso' },
    ]);
    fetchMock = vi.fn(async () => jsonResponse(detail));
    vi.stubGlobal('fetch', fetchMock);
});

afterEach(() => {
    cleanupPanels();
    resetRecipientsHook();
    vi.unstubAllGlobals();
    vi.clearAllMocks();
});

async function openDetail() {
    const view = renderPanels([{ type: 'detail', appointment_id: 12 }], spies);
    await screen.findByText('TF-0012');

    return view;
}

function lastVisit(): [string, Record<string, unknown>, VisitOptions] {
    return router.post.mock.calls.at(-1) as [
        string,
        Record<string, unknown>,
        VisitOptions,
    ];
}

function openStatusMenu() {
    const trigger = screen.getByRole('button', {
        name: 'Status: Sedang Diperiksa',
    });
    // Radix DropdownMenu: Enter pada pemicu membuka menu (jsdom tanpa PointerEvent).
    fireEvent.keyDown(trigger, { key: 'Enter' });
}

describe('AppointmentDetailPanel: memuat dan isi (domains/08-assistant-calendar/ui.md §2.9, domains/08-assistant-calendar/ui-panels.md §3.10)', () => {
    it('memuat GET staff/calendar/appointments/{id} saat dibuka dengan skeleton bg-muted', async () => {
        let resolve: (response: Response) => void = () => {};
        fetchMock.mockImplementationOnce(
            () => new Promise<Response>((done) => (resolve = done)),
        );
        renderPanels([{ type: 'detail', appointment_id: 12 }], spies);

        expect(fetchMock.mock.calls[0][0]).toBe(
            '/staff/calendar/appointments/12',
        );
        const loading = document.querySelector(
            '[data-test="appointment-detail-loading"]',
        );
        expect(loading).not.toBeNull();
        expect(loading?.querySelector('.bg-muted')).not.toBeNull();

        await act(async () => resolve(jsonResponse(detail)));
        expect(await screen.findByText('TF-0012')).not.toBeNull();
        expect(
            document.querySelector('[data-test="appointment-detail-loading"]'),
        ).toBeNull();
    });

    it('menampilkan header, kartu pasien, baris info, dan informasi umum whitelist', async () => {
        await openDetail();
        const panel = panelElement('detail') as HTMLElement;

        expect(within(panel).getByText('No. Referensi')).not.toBeNull();
        expect(within(panel).getAllByText('Langsung (petugas)').length).toBe(2);
        expect(within(panel).getAllByText('Budi Santoso').length).toBe(2);
        expect(within(panel).getAllByText('RM-000123').length).toBe(2);
        expect(within(panel).getByText('No. 3')).not.toBeNull();
        expect(
            within(panel).getByText('drg. Rina · Cabang Utama'),
        ).not.toBeNull();
        expect(within(panel).getByText(/08\.00–12\.00 WIB/)).not.toBeNull();
        for (const label of [
            'Nama lengkap',
            'No. RM',
            'Cabang',
            'Dokter',
            'Sumber',
            'Status',
        ]) {
            expect(within(panel).getByText(label)).not.toBeNull();
        }
        expect(within(panel).queryByText(/NIK|Nomor HP|Alamat/)).toBeNull();
    });

    // D-717 (domains/08-assistant-calendar/spec.md §7), domains/08-assistant-calendar/ui-panels.md §3.10: di kotak "Sesi", di bawah tanggal, "Jadwal mundur sekitar N menit" dengan ikon
    // `ClockAlert` 16px, 14px/500 `--warning-foreground`, boleh membungkus, bukan Badge, tanpa tombol; tidak ada bila tanpa jadwal mundur.
    it('jadwal mundur aktif: baris "Jadwal mundur sekitar 40 menit" di kotak Sesi, sesudah tanggal, ikon 16px, 14px/500 --warning-foreground, bukan Badge dan bukan tombol', async () => {
        detail = detailFixture({ session_delay_minutes: 40 });
        await openDetail();

        const panel = panelElement('detail') as HTMLElement;
        const line = within(panel).getByText('Jadwal mundur sekitar 40 menit');
        const date = within(panel).getByText(/Senin, 30 November 2026/);
        const session = line.closest(
            '[data-test="appointment-detail-session-delay"]',
        );

        expect(session).not.toBeNull();
        expect(session?.textContent).toBe('Jadwal mundur sekitar 40 menit');
        expect(
            date.compareDocumentPosition(session as Node) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        expect((session as HTMLElement).parentElement?.textContent).toContain(
            '08.00–12.00 WIB',
        );

        const className = (session as HTMLElement).className;

        for (const name of [
            'text-sm',
            'font-medium',
            'text-warning-foreground',
        ]) {
            expect(className).toContain(name);
        }

        expect(session?.getAttribute('data-slot')).toBeNull();
        expect(session?.querySelector('[data-slot="badge"]')).toBeNull();
        expect(session?.closest('button, a')).toBeNull();

        const icon = session?.querySelector('svg');

        expect(icon?.getAttribute('aria-hidden')).toBe('true');
        expect(icon?.getAttribute('class')).toContain('size-4');
    });

    it('tanpa jadwal mundur: baris tidak ada dan tidak ada tempat kosong', async () => {
        await openDetail();

        expect(
            document.querySelector(
                '[data-test="appointment-detail-session-delay"]',
            ),
        ).toBeNull();
        expect(
            within(panelElement('detail') as HTMLElement).queryByText(
                /Jadwal mundur/,
            ),
        ).toBeNull();
    });

    it('rel ikon: Riwayat kunjungan dan Lampiran; Profil pasien hanya bila patient_url ada (D-132)', async () => {
        await openDetail();

        expect(
            screen.getByRole('button', { name: 'Riwayat kunjungan' }),
        ).not.toBeNull();
        expect(screen.getByRole('button', { name: 'Lampiran' })).not.toBeNull();
        expect(
            screen
                .getByRole('link', { name: 'Profil pasien' })
                .getAttribute('href'),
        ).toBe('/staff/patients/9');
    });

    it('tanpa patient_url: Profil pasien tidak dirender', async () => {
        detail = detailFixture({ patient_url: null });
        await openDetail();

        expect(
            screen.queryByRole('link', { name: 'Profil pasien' }),
        ).toBeNull();
    });

    it('galat memuat: alert danger + "Coba lagi" memuat ulang', async () => {
        fetchMock.mockImplementationOnce(async () => jsonResponse({}, 500));
        renderPanels([{ type: 'detail', appointment_id: 12 }], spies);

        expect(
            await screen.findByText('Gagal memuat detail pendaftaran.'),
        ).not.toBeNull();
        fireEvent.click(screen.getByRole('button', { name: 'Coba lagi' }));
        expect(await screen.findByText('TF-0012')).not.toBeNull();
        expect(fetchMock).toHaveBeenCalledTimes(2);
    });

    it('404: tumpukan ditutup dan toast error "Pendaftaran tidak ditemukan."', async () => {
        fetchMock.mockImplementationOnce(async () => jsonResponse({}, 404));
        renderPanels([{ type: 'detail', appointment_id: 12 }], spies);

        await waitFor(() => expect(spies.onClose).toHaveBeenCalledTimes(1));
        expect(toast.error).toHaveBeenCalledWith(
            'Pendaftaran tidak ditemukan.',
            expect.objectContaining({ duration: Infinity }),
        );
    });
});

describe('AppointmentDetailPanel: dropdown Status (D-310 butir 6)', () => {
    it('hanya aksi yang diizinkan server; "Selesai" tidak ada di dropdown', async () => {
        detail = detailFixture({
            actions: {
                ...detailFixture().actions,
                check_in: true,
                cancel: true,
            },
        });
        await openDetail();
        openStatusMenu();

        const items = (await screen.findAllByRole('menuitem')).map(
            (item) => item.textContent,
        );
        expect(items).toEqual(['Check-in', 'Batalkan pendaftaran']);
    });

    it('tanpa aksi: pemicu hanya badge status tanpa menu', async () => {
        detail = detailFixture({
            actions: { ...detailFixture().actions, complete: false },
        });
        await openDetail();

        expect(
            screen.queryByRole('button', { name: 'Status: Sedang Diperiksa' }),
        ).toBeNull();
        expect(
            within(panelElement('detail') as HTMLElement).getAllByText(
                'Sedang Diperiksa',
            ).length,
        ).toBeGreaterThan(0);
    });

    it('Check-in memakai route lama lewat router Inertia, lalu memuat ulang detail dan onChanged', async () => {
        detail = detailFixture({
            actions: { ...detailFixture().actions, check_in: true },
        });
        await openDetail();
        openStatusMenu();
        fireEvent.click(
            await screen.findByRole('menuitem', { name: 'Check-in' }),
        );

        const [url, body, options] = lastVisit();
        expect(url).toBe('/staff/appointments/12/check-in');
        expect(body).toEqual({});
        expect(options.preserveScroll).toBe(true);
        expect(options.preserveState).toBe(true);

        await act(async () => options.onSuccess?.());
        expect(spies.onChanged).toHaveBeenCalledTimes(1);
        await waitFor(() => expect(fetchMock).toHaveBeenCalledTimes(2));
    });

    it('galat 422 aksi tampil sebagai alert danger di panel', async () => {
        detail = detailFixture({
            actions: { ...detailFixture().actions, call: true },
        });
        await openDetail();
        openStatusMenu();
        fireEvent.click(
            await screen.findByRole('menuitem', { name: 'Panggil' }),
        );

        await act(async () =>
            lastVisit()[2].onError?.({ status: 'Masih ada pasien diperiksa.' }),
        );
        expect(screen.getByRole('alert').textContent).toContain(
            'Masih ada pasien diperiksa.',
        );
        expect(spies.onChanged).not.toHaveBeenCalled();
    });

    it('403/404 di tengah jalan menutup tumpukan dan toast error, tanpa modal galat Inertia', async () => {
        detail = detailFixture({
            actions: { ...detailFixture().actions, restore: true },
        });
        await openDetail();
        openStatusMenu();
        fireEvent.click(
            await screen.findByRole('menuitem', {
                name: 'Pulihkan ke antrean',
            }),
        );

        let result: boolean | void = undefined;
        await act(async () => {
            result = lastVisit()[2].onHttpException?.({ status: 404 });
        });
        expect(result).toBe(false);
        expect(spies.onClose).toHaveBeenCalledTimes(1);
        expect(toast.error).toHaveBeenCalledWith(
            'Anda tidak lagi punya akses ke pendaftaran ini.',
            expect.anything(),
        );
    });

    // D-640 (domains/08-assistant-calendar/ui-panels.md §3.10): pulihkan saat sesi penuh = dialog konfirmasi "Sesi sudah penuh".
    describe('pulihkan saat sesi penuh (D-640)', () => {
        const FULL =
            'Kuota sesi ini sudah penuh. Konfirmasi untuk tetap memulihkan Budi Santoso ke antrean.';

        async function openFullSessionDialog() {
            detail = detailFixture({
                actions: { ...detailFixture().actions, restore: true },
            });
            await openDetail();
            openStatusMenu();
            fireEvent.click(
                await screen.findByRole('menuitem', {
                    name: 'Pulihkan ke antrean',
                }),
            );
            expect(lastVisit()[1]).toEqual({});

            await act(async () =>
                lastVisit()[2].onError?.({ confirm_full_session: FULL }),
            );

            return screen.findByRole('dialog', { name: 'Sesi sudah penuh' });
        }

        it('galat confirm_full_session membuka dialog dengan pesan server tepat sekali, tanpa alert panel, fokus awal "Kembali"', async () => {
            const dialog = await openFullSessionDialog();

            expect(within(dialog).getAllByText(FULL)).toHaveLength(1);
            expect(screen.queryByRole('alert')).toBeNull();
            const back = within(dialog).getByRole('button', {
                name: 'Kembali',
            });
            expect(back.getAttribute('data-variant')).toBe('outline');
            expect(
                within(dialog)
                    .getByRole('button', { name: 'Tetap pulihkan' })
                    .getAttribute('data-variant'),
            ).toBe('default');
            await waitFor(() => expect(document.activeElement).toBe(back));
            expect(spies.onChanged).not.toHaveBeenCalled();
        });

        it('"Tetap pulihkan" mengirim ulang restore dengan confirm_full_session true (boolean)', async () => {
            const dialog = await openFullSessionDialog();
            router.post.mockClear();

            fireEvent.click(
                within(dialog).getByRole('button', { name: 'Tetap pulihkan' }),
            );

            const [url, body] = lastVisit();
            expect(url).toBe('/staff/appointments/12/restore');
            expect(body).toEqual({ confirm_full_session: true });
        });

        it('"Kembali" menutup dialog tanpa mengirim apa pun', async () => {
            const dialog = await openFullSessionDialog();
            router.post.mockClear();

            fireEvent.click(
                within(dialog).getByRole('button', { name: 'Kembali' }),
            );

            await waitFor(() =>
                expect(
                    screen.queryByRole('dialog', { name: 'Sesi sudah penuh' }),
                ).toBeNull(),
            );
            expect(router.post).not.toHaveBeenCalled();
        });
    });

    it('"Batalkan pendaftaran" membuka dialog alasan wajib, lalu POST cancel dengan cancellation_reason', async () => {
        detail = detailFixture({
            actions: { ...detailFixture().actions, cancel: true },
        });
        await openDetail();
        openStatusMenu();
        fireEvent.click(
            await screen.findByRole('menuitem', {
                name: 'Batalkan pendaftaran',
            }),
        );

        const dialog = await screen.findByRole('dialog', {
            name: 'Batalkan pendaftaran Budi Santoso?',
        });
        expect(
            within(dialog).getByText(
                'Kuota sesi akan dibuka untuk pasien lain.',
            ),
        ).not.toBeNull();
        await waitFor(() =>
            expect(document.activeElement).toBe(
                within(dialog).getByRole('button', { name: 'Kembali' }),
            ),
        );
        fireEvent.change(within(dialog).getByLabelText('Alasan pembatalan'), {
            target: { value: 'Pasien pulang' },
        });
        fireEvent.click(
            within(dialog).getByRole('button', {
                name: 'Batalkan pendaftaran',
            }),
        );

        const [url, body] = lastVisit();
        expect(url).toBe('/staff/appointments/12/cancel');
        // D-856: pilihan Kirim ikut terkirim (D-847).
        expect(body).toEqual({
            cancellation_reason: 'Pasien pulang',
            whatsapp_send: true,
        });
    });

    it('"Tandai Tidak Hadir" lewat dialog konfirmasi, lalu POST no-show', async () => {
        detail = detailFixture({
            actions: { ...detailFixture().actions, mark_no_show: true },
        });
        await openDetail();
        openStatusMenu();
        fireEvent.click(
            await screen.findByRole('menuitem', { name: 'Tandai Tidak Hadir' }),
        );

        const dialog = await screen.findByRole('dialog', {
            name: 'Tandai Budi Santoso tidak hadir?',
        });
        fireEvent.click(
            within(dialog).getByRole('button', { name: 'Tandai Tidak Hadir' }),
        );
        expect(lastVisit()[0]).toBe('/staff/appointments/12/no-show');
    });
});

// Harapan: project_doc/domains/08-assistant-calendar/ui-panels.md baris 26 dan 05-queue/ui.md baris 55 (D-699): untuk pasien tersisa setelah sesi
// lewat dialog Tandai Tidak Hadir memakai kalimat `no_show_notice` dari server; pada hari sesi kalimat lama tetap (PK-38).
describe('AppointmentDetailPanel: dialog Tandai Tidak Hadir pasien tersisa (PK-38, D-699)', () => {
    async function openNoShowDialog() {
        await openDetail();
        openStatusMenu();
        fireEvent.click(
            await screen.findByRole('menuitem', { name: 'Tandai Tidak Hadir' }),
        );

        return screen.findByRole('dialog', {
            name: 'Tandai Budi Santoso tidak hadir?',
        });
    }

    it('PK-38, D-699: no_show_notice dari server menggantikan kalimat kedua; kalimat pertama tetap', async () => {
        const notice =
            'Sesi ini sudah lewat, jadi pasien tidak dapat dipulihkan ke antrean setelah ditandai tidak hadir.';
        detail = detailFixture({
            no_show_notice: notice,
            actions: { ...detailFixture().actions, mark_no_show: true },
        });

        const dialog = await openNoShowDialog();

        expect(dialog.textContent).toContain(
            `Tempat pasien di kuota sesi langsung dibuka kembali. ${notice}`,
        );
        expect(dialog.textContent).not.toContain(
            'bisa dipulihkan ke antrean nanti',
        );
    });

    it('PK-38, D-699: tanpa no_show_notice (pada hari sesi) kalimat lama tetap persis', async () => {
        detail = detailFixture({
            actions: { ...detailFixture().actions, mark_no_show: true },
        });

        const dialog = await openNoShowDialog();

        expect(dialog.textContent).toContain(
            'Tempat pasien di kuota sesi langsung dibuka kembali. Pasien bisa dipulihkan ke antrean nanti.',
        );
    });
});

describe('AppointmentDetailPanel: kaki panel (D-312 U3)', () => {
    it('"Selesai" aktif bila actions.complete; klik = POST complete tanpa dialog; tanpa keterangan', async () => {
        await openDetail();

        const button = screen.getByRole('button', { name: 'Selesai' });
        expect(button.hasAttribute('disabled')).toBe(false);
        fireEvent.click(button);
        expect(lastVisit()[0]).toBe('/staff/appointments/12/complete');
        expect(
            document.querySelector('[data-test="complete-reason"]'),
        ).toBeNull();
    });

    it('"Selesai" nonaktif dengan keterangan complete_reason dari server apa adanya', async () => {
        detail = detailFixture({
            status: 'waiting',
            status_label: 'Menunggu',
            actions: {
                ...detailFixture().actions,
                complete: false,
                complete_reason: 'Pasien belum dipanggil.',
            },
        });
        await openDetail();

        expect(
            screen
                .getByRole('button', { name: 'Selesai' })
                .hasAttribute('disabled'),
        ).toBe(true);
        expect(
            document.querySelector('[data-test="complete-reason"]')
                ?.textContent,
        ).toBe('Pasien belum dipanggil.');
    });

    it('catatan belum berisi: tombol putus-putus "Isi catatan pemeriksaan" membuka wizard', async () => {
        await openDetail();

        const button = screen.getByRole('button', {
            name: 'Isi catatan pemeriksaan',
        });
        expect(button.className).toContain('border-dashed');
        expect(button.className).toContain('border-primary');
        fireEvent.click(button);
        expect(spies.onStateChange).toHaveBeenLastCalledWith(
            expect.objectContaining({
                stack: [
                    { type: 'detail', appointment_id: 12 },
                    {
                        type: 'wizard',
                        appointment_id: 12,
                        start_step: undefined,
                    },
                ],
            }),
        );
    });

    it('catatan sudah berisi: tombol hijau penuh "Edit catatan pemeriksaan" + centang', async () => {
        detail = detailFixture({
            wizard: wizardFixture({ has_content: true }),
        });
        await openDetail();

        const button = screen.getByRole('button', {
            name: 'Edit catatan pemeriksaan',
        });
        expect(button.className).toContain('bg-success-solid');
        expect(button.className).toContain('text-primary-foreground');
        expect(button.querySelector('svg')).not.toBeNull();
    });

    it('wizard tidak aktif: tombol catatan nonaktif dengan alasan terlihat; Lampiran juga nonaktif', async () => {
        detail = detailFixture({
            visit_id: null,
            visit_url: null,
            wizard: wizardFixture({
                active: false,
                reason: 'Catatan pemeriksaan bisa diisi setelah pasien dipanggil.',
                mode: null,
            }),
        });
        await openDetail();

        expect(
            screen
                .getByRole('button', { name: 'Isi catatan pemeriksaan' })
                .hasAttribute('disabled'),
        ).toBe(true);
        expect(
            screen.getByText(
                'Catatan pemeriksaan bisa diisi setelah pasien dipanggil.',
            ),
        ).not.toBeNull();
        expect(
            screen
                .getByRole('button', { name: 'Lampiran' })
                .hasAttribute('disabled'),
        ).toBe(true);
        expect(
            screen
                .getByRole('button', { name: 'Buka halaman kunjungan' })
                .hasAttribute('disabled'),
        ).toBe(true);
    });

    it('"Buka halaman kunjungan" = tautan ke visit_url', async () => {
        await openDetail();

        expect(
            screen
                .getByRole('link', { name: 'Buka halaman kunjungan' })
                .getAttribute('href'),
        ).toBe('/staff/visits/40');
    });

    it('rel Lampiran membuka wizard langsung di langkah 3', async () => {
        await openDetail();

        fireEvent.click(screen.getByRole('button', { name: 'Lampiran' }));
        expect(spies.onStateChange).toHaveBeenLastCalledWith(
            expect.objectContaining({
                stack: [
                    { type: 'detail', appointment_id: 12 },
                    { type: 'wizard', appointment_id: 12, start_step: 3 },
                ],
            }),
        );
    });
});

// V4 T4/T5: jsdom tidak mengukur tata letak, jadi test mengunci kelas yang menjamin muat (kolom `minmax(0,1fr)` lewat
// `grid-cols-*`, `min-w-0`, teks boleh terbungkus) sesuai domains/08-assistant-calendar/ui.md §2.9 dan DESIGN.md aturan 10 (tanpa scroll
// horizontal), tanpa nilai arbitrer.
describe('AppointmentDetailPanel: tata letak sempit (V4 T4, T5)', () => {
    it('T4: kaki panel satu kolom minmax(0,1fr); dua tombol putus-putus bertumpuk di ponsel, berdampingan mulai sm; teks boleh terbungkus', async () => {
        detail = detailFixture({
            wizard: wizardFixture({ has_content: true }),
        });
        await openDetail();

        const edit = screen.getByRole('button', {
            name: 'Edit catatan pemeriksaan',
        });
        const visit = screen.getByRole('link', {
            name: 'Buka halaman kunjungan',
        });
        const row = edit.parentElement as HTMLElement;
        const footer = row.parentElement as HTMLElement;

        expect(footer.tagName).toBe('FOOTER');
        expect(footer.className).toContain('grid-cols-1');
        expect(row.className).toContain('grid');
        expect(row.className).toContain('grid-cols-1');
        expect(row.className).toContain('sm:grid-cols-2');
        for (const button of [edit, visit]) {
            expect(button.className).toContain('min-w-0');
            expect(button.className).toContain('whitespace-normal');
            expect(button.className).toContain('h-auto');
            expect(button.className).toContain('min-h-11');
            expect(button.className).not.toMatch(/\[[^\]]*(px|calc)/);
        }
        expect(
            screen.getByRole('button', { name: 'Selesai' }).className,
        ).toContain('min-w-0');
    });

    it('T5: baris info dua kolom mulai sm, "Dokter & cabang" selebar baris; satu kolom di ponsel', async () => {
        await openDetail();

        const doctor = screen.getByText('Dokter & cabang');
        const list = doctor.closest('dl') as HTMLElement;
        const doctorBox = doctor.closest('dl > div') as HTMLElement;

        expect(list.className).toContain('sm:grid-cols-2');
        expect(list.className).not.toContain('md:grid-cols-3');
        expect(doctorBox.className).toContain('sm:col-span-2');
    });
});

// Harapan D-784 (domains/08-assistant-calendar/spec.md §7), domains/08-assistant-calendar/ui-panels.md §3.10: di kotak "Sesi", di bawah baris jadwal mundur (atau di
// bawah tanggal bila tanpa jadwal mundur), "Melewati jam praktik, N pasien belum dilayani" dengan ikon `TimerOff` 16px aria-hidden, 14px/500
// `--warning-foreground`, boleh membungkus, bukan Badge dan bukan tombol. Tanda mengikuti sesinya, bukan status pendaftaran yang dibuka, jadi tampil
// juga pada pendaftaran Menunggu Persetujuan.
describe('AppointmentDetailPanel: penanda melewati jam praktik (D-784)', () => {
    const TEXT = 'Melewati jam praktik, 3 pasien belum dilayani';
    const row = () =>
        document.querySelector<HTMLElement>(
            '[data-test="appointment-detail-session-past-hours"]',
        );

    function expectRowLook(element: HTMLElement): void {
        expect(element.textContent).toBe(TEXT);

        for (const name of [
            'mt-1',
            'flex',
            'items-start',
            'gap-1.5',
            'text-sm',
            'font-medium',
            'text-warning-foreground',
        ]) {
            expect(element.className).toContain(name);
        }

        expect(element.className).not.toContain('whitespace-nowrap');
        expect(element.getAttribute('data-slot')).toBeNull();
        expect(element.querySelector('[data-slot="badge"]')).toBeNull();
        expect(element.closest('button, a')).toBeNull();

        const icon = element.querySelector('svg');

        expect(icon?.getAttribute('aria-hidden')).toBe('true');
        expect(icon?.getAttribute('class')).toContain('size-4');
        expect(icon?.getAttribute('class')).toContain('lucide-timer-off');
    }

    it('D1: dengan jadwal mundur — baris tepat sesudah baris jadwal mundur di kotak Sesi, ikon 16px', async () => {
        detail = detailFixture({
            session_delay_minutes: 40,
            session_past_hours_unserved_count: 3,
        });
        await openDetail();

        const delay = document.querySelector<HTMLElement>(
            '[data-test="appointment-detail-session-delay"]',
        ) as HTMLElement;
        const line = row() as HTMLElement;

        expect(line).not.toBeNull();
        expectRowLook(line);
        expect(delay.nextElementSibling).toBe(line);
        expect(line.parentElement?.textContent).toContain('08.00–12.00 WIB');
    });

    it('D2: tanpa jadwal mundur — baris tepat sesudah tanggal', async () => {
        detail = detailFixture({ session_past_hours_unserved_count: 3 });
        await openDetail();

        const panel = panelElement('detail') as HTMLElement;
        const date = within(panel).getByText(/Senin, 30 November 2026/);
        const line = row() as HTMLElement;

        expect(line).not.toBeNull();
        expectRowLook(line);
        expect(date.nextElementSibling).toBe(line);
    });

    it('D3: tanpa angka — baris tidak ada dan tidak ada tempat kosong', async () => {
        await openDetail();

        expect(row()).toBeNull();
        expect(
            within(panelElement('detail') as HTMLElement).queryByText(
                /Melewati jam praktik/,
            ),
        ).toBeNull();
    });

    it('D4: pendaftaran Menunggu Persetujuan — baris yang sama tampil di kotak Sesi (tanda mengikuti sesi)', async () => {
        detail = detailFixture({
            status: 'pending_approval',
            status_label: 'Menunggu Persetujuan',
            queue_number: null,
            session_past_hours_unserved_count: 3,
            actions: {
                ...detailFixture().actions,
                complete: false,
                approve: true,
                reject: true,
            },
        });
        await openDetail();

        const panel = panelElement('detail') as HTMLElement;
        const date = within(panel).getByText(/Senin, 30 November 2026/);
        const line = row() as HTMLElement;

        expect(line).not.toBeNull();
        expectRowLook(line);
        expect(date.nextElementSibling).toBe(line);
    });
});

// Sumber: domains/09-notifications/spec.md §4.4 butir 3 dan §4.6 butir 3, domains/09-notifications/ui.md §3.3 dan §4 (D-845, D-847);
// spec tukang 3b §3.4 (cabang batal dan Tidak Hadir `status-confirm-dialog`).
describe('AppointmentDetailPanel: pop-up Kirim WhatsApp di dialog status (D-845, D-847)', () => {
    const WHATSAPP_HINT =
        'Alasan ini ikut dikirim ke WhatsApp pasien. Jangan tulis keluhan atau hal medis.';

    async function openConfirm(menuName: string, dialogName: string) {
        await openDetail();
        openStatusMenu();
        fireEvent.click(
            await screen.findByRole('menuitem', { name: menuName }),
        );

        return screen.findByRole('dialog', { name: dialogName });
    }

    it('batal: petunjuk WhatsApp di bawah alasan selama Kirim; "Jangan kirim" mengirim `whatsapp_send=false`', async () => {
        detail = detailFixture({
            actions: { ...detailFixture().actions, cancel: true },
        });
        const dialog = await openConfirm(
            'Batalkan pendaftaran',
            'Batalkan pendaftaran Budi Santoso?',
        );

        expect(recipientsHookControl.calls.at(-1)).toEqual([[12], 'cancel']);
        expect(
            within(dialog)
                .getByLabelText('Alasan pembatalan')
                .getAttribute('aria-describedby'),
        ).toBe('panel-cancellation-reason-whatsapp-hint');
        expect(within(dialog).getByText(WHATSAPP_HINT)).not.toBeNull();

        fireEvent.click(
            within(dialog).getByRole('radio', { name: 'Jangan kirim' }),
        );
        expect(within(dialog).queryByText(WHATSAPP_HINT)).toBeNull();
        fireEvent.change(within(dialog).getByLabelText('Alasan pembatalan'), {
            target: { value: 'Pasien pulang' },
        });
        fireEvent.click(
            within(dialog).getByRole('button', {
                name: 'Batalkan pendaftaran',
            }),
        );

        expect(lastVisit()[1]).toEqual({
            cancellation_reason: 'Pasien pulang',
            whatsapp_send: false,
        });
    });

    it('Tidak Hadir: pilihan Kirim tampil dan body membawa `whatsapp_send`', async () => {
        detail = detailFixture({
            actions: { ...detailFixture().actions, mark_no_show: true },
        });
        const dialog = await openConfirm(
            'Tandai Tidak Hadir',
            'Tandai Budi Santoso tidak hadir?',
        );

        expect(recipientsHookControl.calls.at(-1)).toEqual([[12], 'no_show']);
        fireEvent.click(
            within(dialog).getByRole('button', { name: 'Tandai Tidak Hadir' }),
        );

        expect(lastVisit()[1]).toEqual({ whatsapp_send: true });
    });
});
