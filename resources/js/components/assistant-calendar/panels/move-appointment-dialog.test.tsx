import {
    act,
    cleanup,
    fireEvent,
    render,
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

import { MoveAppointmentDialog } from '@/components/assistant-calendar/panels/move-appointment-dialog';
import {
    jsonResponse,
    moveSessionFixture,
    targetSessionsFixture,
} from '@/components/assistant-calendar/panels/panel-fixtures';
import {
    recipientsHookControl,
    recipientsState,
    resetRecipientsHook,
} from '@/components/whatsapp/whatsapp-test-fixtures';
import type {
    CalendarSession,
    MoveAppointmentDialogProps,
} from '@/types/assistant-calendar';

type VisitOptions = {
    onSuccess?: () => void;
    onError?: (errors: Record<string, string>) => void;
    onHttpException?: (response: { status: number }) => boolean | void;
    onStart?: () => void;
    onFinish?: () => void;
    preserveScroll?: boolean;
};

const router = vi.hoisted(() => ({ post: vi.fn(), reload: vi.fn() }));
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

// Harapan dari domains/08-assistant-calendar/ui-calendar-grid.md §3.7 dan §3.6 (D-316), domains/08-assistant-calendar/backend.md §1 (urut ulang = `router.post`
// seluruh id yang bisa diurutkan + `reason`; pindah = `postJson` 201 `{booking}` / 422 + `alternativeSessions`), domains/08-assistant-calendar/ui.md
// §4 "Dialog Pindahkan" dan design/06-accessibility.md §Kalender asisten (fokus), kontrak `MoveAppointmentDialogProps`. Toast sukses pindah sesi dari klien
// (jawaban orchestrator msg_654afe766f3e Q1); 403/404 = tutup + toast error (Q3). Putaran perbaikan (R2 + V5): `onMoved`
// membawa hasil `MoveResult` (B8), isi dialog bergulir dengan judul/akibat/kaki tetap (B10), kotak Menunggu hanya urut
// ulang (C5, D-316 (3)), galat klien setelah 201 tidak ditelan (R6).
const onClose = vi.fn();
const onMoved = vi.fn();
let fetchMock: ReturnType<typeof vi.fn>;

beforeEach(() => {
    document.cookie = 'XSRF-TOKEN=token-uji';
    fetchMock = vi.fn();
    vi.stubGlobal('fetch', fetchMock);
    // Radix Select di jsdom.
    Element.prototype.scrollIntoView = vi.fn();
    Element.prototype.hasPointerCapture = vi.fn(() => false);
    Element.prototype.releasePointerCapture = vi.fn();
});

afterEach(() => {
    cleanup();
    resetRecipientsHook();
    vi.unstubAllGlobals();
    vi.clearAllMocks();
});

function renderDialog(overrides: Partial<MoveAppointmentDialogProps> = {}) {
    const session = moveSessionFixture();
    const props: MoveAppointmentDialogProps = {
        open: true,
        appointment: session.appointments[0],
        session,
        source: 'button',
        initialIntent: null,
        targetSessions: targetSessionsFixture(),
        otherDateHref: '/staff/walk-in/create?reschedule_appointment_id=1',
        onClose,
        onMoved,
        ...overrides,
    };

    return render(<MoveAppointmentDialog {...props} />);
}

function lastPost(): [string, Record<string, unknown>, VisitOptions] {
    return router.post.mock.calls.at(-1) as [
        string,
        Record<string, unknown>,
        VisitOptions,
    ];
}

function dialog(): HTMLElement {
    return screen.getByRole('dialog');
}

function submitButton(name: 'Simpan urutan' | 'Pindahkan'): HTMLElement {
    return within(dialog()).getByRole('button', { name });
}

function typeReason(label: string, value: string): void {
    fireEvent.change(within(dialog()).getByLabelText(label), {
        target: { value },
    });
}

describe('MoveAppointmentDialog: urut ulang dari drag (domains/08-assistant-calendar/ui-calendar-grid.md §3.7)', () => {
    const intent = {
        kind: 'reorder' as const,
        session_id: 10,
        ordered_appointment_ids: [2, 1, 4],
    };

    it('judul, kalimat akibat, alasan wajib; "Kembali" fokus awal; Simpan urutan nonaktif sampai alasan diisi', async () => {
        renderDialog({ source: 'drag', initialIntent: intent });

        expect(
            screen.getByRole('heading', { name: 'Ubah urutan Budi Santoso?' }),
        ).not.toBeNull();
        expect(
            within(dialog()).getByText(
                'Urutan antrean sesi ini berubah. Nomor antrean tidak berubah.',
            ),
        ).not.toBeNull();
        await waitFor(() =>
            expect(document.activeElement).toBe(
                within(dialog()).getByRole('button', { name: 'Kembali' }),
            ),
        );
        const reason = within(dialog()).getByLabelText(
            'Alasan perubahan urutan',
        );
        expect(reason.tagName).toBe('TEXTAREA');
        expect(reason.getAttribute('maxlength')).toBe('255');
        expect(submitButton('Simpan urutan')).toHaveProperty('disabled', true);

        typeReason('Alasan perubahan urutan', '   ');
        expect(submitButton('Simpan urutan')).toHaveProperty('disabled', true);
        typeReason('Alasan perubahan urutan', 'Pasien lansia didahulukan');
        expect(submitButton('Simpan urutan')).toHaveProperty('disabled', false);
    });

    it('kirim = router.post reorder dengan seluruh id dari drag + reason; sukses onMoved() tanpa argumen', async () => {
        renderDialog({ source: 'drag', initialIntent: intent });
        typeReason('Alasan perubahan urutan', 'Pasien lansia didahulukan');
        fireEvent.click(submitButton('Simpan urutan'));

        const [url, body, options] = lastPost();
        expect(url).toBe('/staff/queue/10/reorder');
        expect(body).toEqual({
            ordered_appointment_ids: [2, 1, 4],
            reason: 'Pasien lansia didahulukan',
        });
        expect(options.preserveScroll).toBe(true);
        expect(fetchMock).not.toHaveBeenCalled();

        await act(async () => options.onSuccess?.());
        expect(onMoved).toHaveBeenCalledWith(undefined, { kind: 'reorder' });
    });

    it('422: galat alasan di bawah field; daftar berubah = Alert danger + "Muat ulang"', async () => {
        renderDialog({ source: 'drag', initialIntent: intent });
        typeReason('Alasan perubahan urutan', 'x');
        fireEvent.click(submitButton('Simpan urutan'));

        await act(async () =>
            lastPost()[2].onError?.({
                reason: 'Alasan wajib diisi.',
                ordered_appointment_ids: 'Daftar antrean sudah berubah.',
            }),
        );
        expect(
            within(dialog()).getByText('Alasan wajib diisi.'),
        ).not.toBeNull();
        const alert = within(dialog()).getByRole('alert');
        expect(alert.textContent).toContain('Daftar antrean sudah berubah.');
        fireEvent.click(
            within(alert).getByRole('button', { name: 'Muat ulang' }),
        );
        expect(router.reload).toHaveBeenCalledTimes(1);
        expect(onMoved).not.toHaveBeenCalled();
    });

    it('403/404: dialog ditutup + toast error akses hilang', async () => {
        renderDialog({ source: 'drag', initialIntent: intent });
        typeReason('Alasan perubahan urutan', 'x');
        fireEvent.click(submitButton('Simpan urutan'));

        await act(async () => {
            lastPost()[2].onHttpException?.({ status: 404 });
        });
        expect(toast.error).toHaveBeenCalledWith(
            'Anda tidak lagi punya akses ke pendaftaran ini.',
            expect.anything(),
        );
        expect(onClose).toHaveBeenCalledTimes(1);
    });
});

describe('MoveAppointmentDialog: pindah sesi dari drag (D-316 (b))', () => {
    const intent = { kind: 'reschedule' as const, target_session_id: 11 };

    function booked(id: number, queueNumber: number): Response {
        return jsonResponse(
            {
                booking: {
                    appointment: {
                        id,
                        queue_number: queueNumber,
                        patient_name: 'Budi Santoso',
                    },
                    queue: [],
                    temporary_account_message: null,
                },
            },
            201,
        );
    }

    it('judul sesi tujuan, kalimat akibat (nomor berubah, jadwal lama dibatalkan, pasien diberi tahu), label "Alasan pindah jadwal"', () => {
        renderDialog({ source: 'drag', initialIntent: intent });

        expect(
            screen.getByRole('heading', {
                name: 'Pindahkan Budi Santoso ke sesi 13.00–15.00 WIB?',
            }),
        ).not.toBeNull();
        expect(dialog().textContent).toContain(
            'Nomor antrean akan berubah: pasien masuk akhir antrean sesi tujuan dengan nomor baru, jadwal lama dibatalkan, dan pasien diberi tahu lewat notifikasi.',
        );
        expect(
            within(dialog()).getByLabelText('Alasan pindah jadwal'),
        ).not.toBeNull();
        expect(submitButton('Pindahkan')).toHaveProperty('disabled', true);
    });

    it('tujuan beda hari: judul ditambah tanggal pendek', () => {
        renderDialog({
            source: 'drag',
            initialIntent: { kind: 'reschedule', target_session_id: 12 },
            targetSessions: targetSessionsFixture().map((session) => ({
                ...session,
                move_target: { available: true, reason: null },
            })),
        });

        expect(
            screen.getByRole('heading', {
                name: 'Pindahkan Budi Santoso ke sesi 09.00–12.00 WIB, 1 Des 2026?',
            }),
        ).not.toBeNull();
    });

    it('kirim = postJson reschedule {appointment_session_id, reason}; 201 = toast sukses klien + onMoved(id pengganti)', async () => {
        fetchMock.mockResolvedValueOnce(booked(99, 4));
        renderDialog({ source: 'drag', initialIntent: intent });
        typeReason('Alasan pindah jadwal', 'Dokter berhalangan');
        fireEvent.click(submitButton('Pindahkan'));

        await waitFor(() =>
            expect(onMoved).toHaveBeenCalledWith(99, {
                kind: 'reschedule',
                booking: expect.objectContaining({
                    appointment: expect.objectContaining({ id: 99 }),
                }),
            }),
        );
        const [url, init] = fetchMock.mock.calls[0] as [string, RequestInit];
        expect(url).toBe('/staff/appointments/1/reschedule');
        expect(init.method).toBe('POST');
        expect((init.headers as Record<string, string>).Accept).toBe(
            'application/json',
        );
        // D-856: pilihan Kirim ikut terkirim pada pindah sesi (D-847).
        expect(JSON.parse(init.body as string)).toEqual({
            appointment_session_id: 11,
            reason: 'Dokter berhalangan',
            whatsapp_send: true,
        });
        expect(router.post).not.toHaveBeenCalled();
        expect(toast.success).toHaveBeenCalledWith(
            'Budi Santoso dipindah ke sesi 13.00–15.00 WIB, nomor antrean 4.',
            expect.objectContaining({ duration: 4000 }),
        );
    });

    it('422 kuota penuh: Alert danger pesan server + sesi alternatif DL-42; memilih alternatif mengganti tujuan', async () => {
        fetchMock.mockResolvedValueOnce(
            jsonResponse(
                {
                    message: 'Kuota sesi penuh.',
                    errors: { appointment_session_id: ['Kuota sesi penuh.'] },
                    alternativeSessions: [
                        {
                            ...targetSessionsFixture()[0],
                            id: 21,
                            starts_at: '2026-12-02T06:00:00.000000Z',
                            ends_at: '2026-12-02T08:00:00.000000Z',
                            remaining_capacity: 2,
                            is_full: false,
                            can_book: true,
                        },
                    ],
                },
                422,
            ),
        );
        renderDialog({ source: 'drag', initialIntent: intent });
        typeReason('Alasan pindah jadwal', 'Dokter berhalangan');
        fireEvent.click(submitButton('Pindahkan'));

        const alert = await within(dialog()).findByRole('alert');
        expect(alert.textContent).toContain('Kuota sesi penuh.');
        expect(alert.textContent).toContain('Sesi lain yang masih ada kuota');
        expect(onMoved).not.toHaveBeenCalled();

        fireEvent.click(
            within(alert).getByRole('button', { name: /13\.00–15\.00 WIB/ }),
        );
        expect(
            screen.getByRole('heading', {
                name: 'Pindahkan Budi Santoso ke sesi 13.00–15.00 WIB, 2 Des 2026?',
            }),
        ).not.toBeNull();

        fetchMock.mockResolvedValueOnce(booked(100, 1));
        fireEvent.click(submitButton('Pindahkan'));
        await waitFor(() =>
            expect(onMoved).toHaveBeenCalledWith(100, {
                kind: 'reschedule',
                booking: expect.objectContaining({
                    appointment: expect.objectContaining({ id: 100 }),
                }),
            }),
        );
        expect(
            JSON.parse(
                (fetchMock.mock.calls[1] as [string, RequestInit])[1]
                    .body as string,
            ),
        ).toEqual({
            appointment_session_id: 21,
            reason: 'Dokter berhalangan',
            whatsapp_send: true,
        });
    });

    it('422 validasi: galat alasan di bawah field, galat lain sebagai Alert', async () => {
        fetchMock.mockResolvedValueOnce(
            jsonResponse(
                {
                    message: 'Data tidak valid.',
                    errors: {
                        reason: ['Alasan maksimal 255 karakter.'],
                        patient_id: ['Pasien sudah terdaftar di sesi ini.'],
                    },
                },
                422,
            ),
        );
        renderDialog({ source: 'drag', initialIntent: intent });
        typeReason('Alasan pindah jadwal', 'x');
        fireEvent.click(submitButton('Pindahkan'));

        expect(
            await within(dialog()).findByText('Alasan maksimal 255 karakter.'),
        ).not.toBeNull();
        expect(within(dialog()).getByRole('alert').textContent).toContain(
            'Pasien sudah terdaftar di sesi ini.',
        );
    });

    it('403/404: dialog ditutup + toast error akses hilang', async () => {
        fetchMock.mockResolvedValueOnce(jsonResponse({}, 403));
        renderDialog({ source: 'drag', initialIntent: intent });
        typeReason('Alasan pindah jadwal', 'x');
        fireEvent.click(submitButton('Pindahkan'));

        await waitFor(() => expect(onClose).toHaveBeenCalledTimes(1));
        expect(toast.error).toHaveBeenCalledWith(
            'Anda tidak lagi punya akses ke pendaftaran ini.',
            expect.anything(),
        );
    });
});

describe('MoveAppointmentDialog: dari tombol "Pindahkan…" (source = button)', () => {
    it('judul "Pindahkan {nama}", grup radio "Tujuan": tetap di sesi, sesi tujuan unik, sesi nonaktif beralasan, tautan "Pilih tanggal lain"', () => {
        const [first, second] = targetSessionsFixture();
        renderDialog({ targetSessions: [first, second, first] });

        expect(
            screen.getByRole('heading', { name: 'Pindahkan Budi Santoso' }),
        ).not.toBeNull();
        const group = within(dialog()).getByRole('radiogroup', {
            name: 'Tujuan',
        });
        const radios = within(group).getAllByRole('radio');
        expect(radios).toHaveLength(3);
        expect(
            within(group).getByRole('radio', {
                name: 'Tetap di sesi ini, ubah urutan',
            }),
        ).not.toBeNull();
        expect(
            within(group).getByRole('radio', {
                name: '13.00–15.00 WIB · drg. Sari · Cabang Barat · sisa 3',
            }),
        ).toHaveProperty('disabled', false);
        const full = within(group).getByRole('radio', {
            name: /09\.00–12\.00 WIB · drg\. Rina · Cabang Utama · sisa 0/,
        });
        expect(full).toHaveProperty('disabled', true);
        expect(group.textContent).toContain('1 Des 2026');
        expect(group.textContent).toContain('Kuota penuh.');
        expect(
            within(dialog())
                .getByRole('link', { name: 'Pilih tanggal lain' })
                .getAttribute('href'),
        ).toBe('/staff/walk-in/create?reschedule_appointment_id=1');
        expect(submitButton('Pindahkan')).toHaveProperty('disabled', true);
    });

    it('memilih sesi tujuan: judul, akibat, dan label berganti; kirim reschedule ke sesi itu', async () => {
        fetchMock.mockResolvedValueOnce(
            jsonResponse(
                {
                    booking: {
                        appointment: { id: 77, queue_number: 2 },
                        queue: [],
                        temporary_account_message: null,
                    },
                },
                201,
            ),
        );
        renderDialog();
        fireEvent.click(
            within(dialog()).getByRole('radio', {
                name: '13.00–15.00 WIB · drg. Sari · Cabang Barat · sisa 3',
            }),
        );

        expect(
            screen.getByRole('heading', {
                name: 'Pindahkan Budi Santoso ke sesi 13.00–15.00 WIB?',
            }),
        ).not.toBeNull();
        typeReason('Alasan pindah jadwal', 'Permintaan pasien');
        fireEvent.click(submitButton('Pindahkan'));
        await waitFor(() =>
            expect(onMoved).toHaveBeenCalledWith(77, {
                kind: 'reschedule',
                booking: expect.objectContaining({
                    appointment: expect.objectContaining({ id: 77 }),
                }),
            }),
        );
    });

    it('"Tetap di sesi ini": pemilih "Posisi di antrean" ("Paling depan", "Setelah nomor {n} · {nama}" untuk kotak yang bisa diurutkan); kirim seluruh id', async () => {
        renderDialog();
        fireEvent.click(
            within(dialog()).getByRole('radio', {
                name: 'Tetap di sesi ini, ubah urutan',
            }),
        );
        expect(
            screen.getByRole('heading', { name: 'Ubah urutan Budi Santoso?' }),
        ).not.toBeNull();

        const trigger = within(dialog()).getByRole('combobox', {
            name: 'Posisi di antrean',
        });
        // D-387 (pengecualian D-334 (5)): nilai panjang dibungkus tanpa "…" (`text-clip` menimpa `truncate` kit).
        expect(trigger.className.split(' ')).toEqual(
            expect.arrayContaining([
                '*:data-[slot=select-value]:text-clip',
                '*:data-[slot=select-value]:whitespace-normal',
            ]),
        );
        fireEvent.keyDown(trigger, { key: 'Enter' });
        const options = (await screen.findAllByRole('option')).map(
            (option) => option.textContent,
        );
        expect(options).toEqual([
            'Paling depan',
            'Setelah nomor 2 · Sari Dewi',
            'Setelah nomor 4 · Dewi Anggraini',
        ]);
        fireEvent.click(
            screen.getByRole('option', {
                name: 'Setelah nomor 4 · Dewi Anggraini',
            }),
        );

        typeReason('Alasan perubahan urutan', 'Menunggu hasil rontgen');
        fireEvent.click(submitButton('Simpan urutan'));
        expect(lastPost()[0]).toBe('/staff/queue/10/reorder');
        expect(lastPost()[1]).toEqual({
            ordered_appointment_ids: [2, 4, 1],
            reason: 'Menunggu hasil rontgen',
        });
    });

    it('tanpa hak urut ulang: tidak ada "Tetap di sesi ini"; tanpa hak pindah: tanpa sesi tujuan dan tanpa tautan', () => {
        const session = moveSessionFixture({ can_reorder: false });
        renderDialog({ session, appointment: session.appointments[0] });
        expect(
            within(dialog()).queryByRole('radio', {
                name: 'Tetap di sesi ini, ubah urutan',
            }),
        ).toBeNull();
        cleanup();

        const waiting: CalendarSession = moveSessionFixture();
        renderDialog({
            session: waiting,
            appointment: waiting.appointments[1],
            targetSessions: [],
            otherDateHref: null,
        });
        // C5 (D-316 (3)): hanya urut ulang yang tersedia = langsung posisi, tanpa grup Tujuan.
        expect(within(dialog()).queryAllByRole('radio')).toHaveLength(0);
        expect(
            within(dialog()).queryByRole('link', {
                name: 'Pilih tanggal lain',
            }),
        ).toBeNull();
    });

    it('Esc dan "Kembali" menutup tanpa request', () => {
        renderDialog();
        fireEvent.keyDown(dialog(), { key: 'Escape' });
        expect(onClose).toHaveBeenCalledTimes(1);
        fireEvent.click(
            within(dialog()).getByRole('button', { name: 'Kembali' }),
        );
        expect(onClose).toHaveBeenCalledTimes(2);
        expect(router.post).not.toHaveBeenCalled();
        expect(fetchMock).not.toHaveBeenCalled();
    });
});

describe('MoveAppointmentDialog: putaran perbaikan (R2 + V5)', () => {
    it('B10: tinggi maksimum; hanya isi tengah yang bergulir, judul + akibat + kaki di luar area gulir', () => {
        renderDialog({
            source: 'drag',
            initialIntent: { kind: 'reschedule', target_session_id: 11 },
        });

        const content = dialog();
        expect(content.className).toContain('max-h-11/12');
        expect(content.className).toContain('overflow-hidden');
        expect(content.className).not.toContain('overflow-y-auto');
        const body = content.querySelector(
            '[data-test="move-dialog-body"]',
        ) as HTMLElement;
        expect(body.className).toContain('overflow-y-auto');
        expect(body.className).toContain('min-h-0');
        const title = within(content).getByRole('heading');
        const effect = within(content).getByText(/Nomor antrean akan berubah/);
        const back = within(content).getByRole('button', { name: 'Kembali' });
        for (const fixed of [title, effect, back]) {
            expect(body.contains(fixed)).toBe(false);
        }
        expect(
            body.contains(
                within(content).getByLabelText('Alasan pindah jadwal'),
            ),
        ).toBe(true);
    });

    it('C5: kotak Menunggu (can_reschedule false) dari tombol = langsung urut ulang, tanpa grup Tujuan, sesi lain, atau tautan tanggal lain', () => {
        const session = moveSessionFixture();
        renderDialog({
            session,
            appointment: session.appointments[1],
            targetSessions: targetSessionsFixture(),
            otherDateHref: '/staff/walk-in/create?reschedule_appointment_id=2',
        });

        expect(
            screen.getByRole('heading', { name: 'Ubah urutan Sari Dewi?' }),
        ).not.toBeNull();
        expect(within(dialog()).queryByRole('radiogroup')).toBeNull();
        expect(within(dialog()).queryAllByRole('radio')).toHaveLength(0);
        expect(
            within(dialog()).queryByRole('link', {
                name: 'Pilih tanggal lain',
            }),
        ).toBeNull();
        expect(
            within(dialog()).getByRole('combobox', {
                name: 'Posisi di antrean',
            }),
        ).not.toBeNull();
    });

    it('R6: 201 tetapi respons tidak terbaca = galat dicatat, pengguna diberi tahu pemindahan berhasil, kalender dimuat ulang', async () => {
        const consoleError = vi
            .spyOn(console, 'error')
            .mockImplementation(() => undefined);
        fetchMock.mockResolvedValueOnce(
            new Response('bukan json', { status: 201 }),
        );
        renderDialog({
            source: 'drag',
            initialIntent: { kind: 'reschedule', target_session_id: 11 },
        });
        typeReason('Alasan pindah jadwal', 'x');
        fireEvent.click(submitButton('Pindahkan'));

        await waitFor(() => expect(router.reload).toHaveBeenCalledTimes(1));
        expect(consoleError).toHaveBeenCalled();
        expect(toast.success).toHaveBeenCalledWith(
            'Budi Santoso sudah dipindah. Kalender dimuat ulang.',
            expect.objectContaining({ duration: 4000 }),
        );
        expect(toast.error).not.toHaveBeenCalled();
        expect(onClose).toHaveBeenCalledTimes(1);
        consoleError.mockRestore();
    });

    it('R6: galat jaringan (fetch gagal) = toast error "Gagal menyimpan…", dialog tetap terbuka', async () => {
        fetchMock.mockRejectedValueOnce(new TypeError('Failed to fetch'));
        renderDialog({
            source: 'drag',
            initialIntent: { kind: 'reschedule', target_session_id: 11 },
        });
        typeReason('Alasan pindah jadwal', 'x');
        fireEvent.click(submitButton('Pindahkan'));

        await waitFor(() =>
            expect(toast.error).toHaveBeenCalledWith(
                'Gagal menyimpan. Periksa koneksi lalu coba lagi.',
                expect.anything(),
            ),
        );
        expect(onClose).not.toHaveBeenCalled();
        expect(onMoved).not.toHaveBeenCalled();
    });
});

// Sumber: domains/09-notifications/spec.md §4.4 butir 3 dan §4.6 butir 3, domains/09-notifications/ui.md §3.3 dan §4 (D-845, D-847),
// jawaban mandor P6 (ubah urutan tidak memicu pesan, jadi pilihan Kirim tidak tampil di sana).
describe('MoveAppointmentDialog: pop-up Kirim WhatsApp (D-845, D-847)', () => {
    const WHATSAPP_HINT =
        'Alasan ini ikut dikirim ke WhatsApp pasien. Jangan tulis keluhan atau hal medis.';
    const reschedule = { kind: 'reschedule' as const, target_session_id: 11 };

    it('pindah sesi: pilihan Kirim tampil dan petunjuk WhatsApp terhubung ke kolom alasan', () => {
        renderDialog({ source: 'drag', initialIntent: reschedule });

        expect(recipientsHookControl.calls[0]).toEqual([[1], 'reschedule']);
        expect(
            within(dialog()).getByRole('group', {
                name: 'Pesan WhatsApp ke pasien',
            }),
        ).not.toBeNull();
        expect(
            within(dialog())
                .getByLabelText('Alasan pindah jadwal')
                .getAttribute('aria-describedby'),
        ).toBe('reason-whatsapp-hint');
        expect(within(dialog()).getByText(WHATSAPP_HINT)).not.toBeNull();
    });

    it('ubah urutan: tanpa pilihan Kirim dan tanpa petunjuk WhatsApp', () => {
        renderDialog({
            source: 'drag',
            initialIntent: {
                kind: 'reorder',
                session_id: 10,
                ordered_appointment_ids: [2, 1, 4],
            },
        });

        expect(
            within(dialog()).queryByRole('group', {
                name: 'Pesan WhatsApp ke pasien',
            }),
        ).toBeNull();
        expect(within(dialog()).queryByText(WHATSAPP_HINT)).toBeNull();
    });

    it('"Jangan kirim": body pindah sesi `whatsapp_send=false`', async () => {
        fetchMock.mockResolvedValueOnce(jsonResponse({}, 500));
        renderDialog({ source: 'drag', initialIntent: reschedule });
        fireEvent.click(
            within(dialog()).getByRole('radio', { name: 'Jangan kirim' }),
        );

        expect(within(dialog()).queryByText(WHATSAPP_HINT)).toBeNull();

        typeReason('Alasan pindah jadwal', 'Dokter berhalangan');
        fireEvent.click(submitButton('Pindahkan'));

        await waitFor(() => expect(fetchMock).toHaveBeenCalledTimes(1));
        expect(
            JSON.parse(
                (fetchMock.mock.calls[0] as [string, RequestInit])[1]
                    .body as string,
            ),
        ).toEqual({
            appointment_session_id: 11,
            reason: 'Dokter berhalangan',
            whatsapp_send: false,
        });
    });

    it('pratinjau memuat dengan Kirim: "Pindahkan" nonaktif walau alasan terisi', () => {
        recipientsHookControl.state = recipientsState('loading');
        renderDialog({ source: 'drag', initialIntent: reschedule });
        typeReason('Alasan pindah jadwal', 'Dokter berhalangan');

        expect(submitButton('Pindahkan')).toHaveProperty('disabled', true);
    });

    it('galat 422 `whatsapp_recipient`: alert danger di dalam dialog', async () => {
        fetchMock.mockResolvedValueOnce(
            jsonResponse(
                {
                    message:
                        'Pilih penerima pesan WhatsApp untuk Budi Santoso.',
                    errors: {
                        whatsapp_recipient: [
                            'Pilih penerima pesan WhatsApp untuk Budi Santoso.',
                        ],
                    },
                },
                422,
            ),
        );
        renderDialog({ source: 'drag', initialIntent: reschedule });
        typeReason('Alasan pindah jadwal', 'Dokter berhalangan');
        fireEvent.click(submitButton('Pindahkan'));

        await waitFor(() =>
            expect(
                document.querySelector('[data-test="move-error"]')?.textContent,
            ).toContain('Pilih penerima pesan WhatsApp untuk Budi Santoso.'),
        );
    });
});
