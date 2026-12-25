import {
    act,
    fireEvent,
    screen,
    waitFor,
    within,
} from '@testing-library/react';
import {
    afterAll,
    afterEach,
    beforeAll,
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
    wizardFixture,
} from '@/components/assistant-calendar/panels/panel-fixtures';
import {
    panelElement,
    cleanupPanels,
    clickOverlay,
    renderPanels,
} from '@/components/assistant-calendar/panels/panel-harness';
import type {
    CalendarAppointmentDetail,
    CalendarWizard,
} from '@/types/assistant-calendar';

type VisitOptions = {
    onStart?: () => void;
    onSuccess?: (page?: unknown) => void;
    onError?: (errors: Record<string, string>) => void;
    onHttpException?: (response: { status: number }) => boolean | void;
    onFinish?: () => void;
};
type VisitCall = [string, Record<string, unknown>, VisitOptions];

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

/** Jawaban sukses `PATCH` catatan: flash `saved_version` (domains/06-clinical-records/backend.md §3.5). */
function savedPage(version = 2) {
    return {
        flash: {
            saved_version: {
                kind: 'medical_record',
                visit_id: 40,
                tooth_number: null,
                follow_up_id: null,
                version,
            },
        },
    };
}

// Harapan dari domains/08-assistant-calendar/ui-panels.md §3.11 (D-308, D-312 U1/U2/U4 (e)), domains/08-assistant-calendar/ui-panels.md §3.11 dan domains/08-assistant-calendar/backend.md §1 (rantai PATCH → permintaan →
// visibilitas, berurutan lewat onSuccess; alasan hanya bila ada perubahan `request_fields`; gagal sebagian; jeda polling;
// 403/404), domains/08-assistant-calendar/ui.md §4 (teks), design/06-accessibility.md §Kalender asisten (stepper, kotak info `role="status"`).
const spies = {
    onClose: vi.fn(),
    onStateChange: vi.fn(),
    onChanged: vi.fn(),
    onSavingChange: vi.fn(),
};
let detail: CalendarAppointmentDetail;
let fetchMock: ReturnType<typeof vi.fn>;

function useWizard(overrides: Partial<CalendarWizard>) {
    detail = detailFixture({ wizard: wizardFixture(overrides) });
}

// `cmdk` di jsdom: gulir ke butir tersorot dan ukuran popover tidak dihitung peramban tiruan.
beforeAll(() => {
    HTMLElement.prototype.scrollIntoView = () => {};
});

afterAll(() => {
    Reflect.deleteProperty(HTMLElement.prototype, 'scrollIntoView');
});

beforeEach(() => {
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe(): void {}
            unobserve(): void {}
            disconnect(): void {}
        },
    );
    detail = detailFixture();
    fetchMock = vi.fn(async () => jsonResponse(detail));
    vi.stubGlobal('fetch', fetchMock);
});

afterEach(() => {
    cleanupPanels();
    vi.unstubAllGlobals();
    vi.clearAllMocks();
});

async function openWizard(startStep?: 1 | 2 | 3 | 4) {
    renderPanels(
        [
            { type: 'detail', appointment_id: 12 },
            { type: 'wizard', appointment_id: 12, start_step: startStep },
        ],
        spies,
    );
    await screen.findByRole('dialog', { name: 'Catatan Pemeriksaan' });
    // Isi wizard tampil sesudah detail JSON termuat; tunggu judul langkah agar footer sudah ada.
    await screen.findByRole('heading', { level: 3 });

    return panelElement('wizard') as HTMLElement;
}

function wizardPanel(): HTMLElement {
    return panelElement('wizard') as HTMLElement;
}

function button(name: string): HTMLElement {
    return within(wizardPanel()).getByRole('button', { name });
}

async function goToStep(step: number) {
    for (let current = 1; current < step; current++) {
        fireEvent.click(button('Lanjut'));
        await screen.findByRole('heading', {
            level: 3,
            name: STEP_TITLES[current],
        });
    }
}

const STEP_TITLES = [
    'Keluhan & Pemeriksaan',
    'Diagnosis & Tindakan',
    'Obat & Lampiran',
    'Ringkasan, Rekomendasi & Visibilitas',
];

function type(label: string, value: string) {
    fireEvent.change(within(wizardPanel()).getByLabelText(label), {
        target: { value },
    });
}

function lastCall(mock: ReturnType<typeof vi.fn>): VisitCall {
    return mock.mock.calls.at(-1) as VisitCall;
}

describe('ExamWizardPanel: susunan dan navigasi (domains/08-assistant-calendar/ui.md §2.10, domains/08-assistant-calendar/ui-panels.md §3.11)', () => {
    it('keputusan orchestrator P-#4: pergantian langkah memakai --motion-step-duration (150ms; keluar + masuk = 300ms), bukan durasi panel', async () => {
        const panel = await openWizard();
        const content = panel.querySelector('[role="region"] > div');

        expect(content?.className).toContain(
            'duration-(--motion-step-duration)',
        );
        expect(content?.className).not.toContain('--motion-panel-duration');
        expect(content?.className).toContain('ease-(--motion-panel-ease)');
        expect(content?.className).toContain('motion-reduce:animate-none');
    });

    it('kepala "Catatan Pemeriksaan" + ">" Tutup panel; stepper; kotak info role=status; isi langkah 1 terisi catatan', async () => {
        const panel = await openWizard();

        expect(
            within(panel).getByRole('heading', {
                level: 2,
                name: 'Catatan Pemeriksaan',
            }),
        ).not.toBeNull();
        expect(
            within(panel).getByRole('button', { name: 'Tutup panel' }),
        ).not.toBeNull();
        expect(
            within(panel)
                .getByRole('list', { name: 'Langkah catatan pemeriksaan' })
                .querySelector('[aria-current="step"]')?.textContent,
        ).toContain('Keluhan & Pemeriksaan');
        expect(within(panel).getByRole('status').textContent).toContain(
            'Perubahan Anda langsung disimpan sesuai delegasi dokter.',
        );
        expect(
            (within(panel).getByLabelText('Keluhan') as HTMLTextAreaElement)
                .value,
        ).toBe('Gigi ngilu');
        expect(
            within(panel).getByLabelText('Hasil pemeriksaan'),
        ).not.toBeNull();
        expect(
            within(panel).getByRole('region', { name: 'Isi langkah 1' }),
        ).not.toBeNull();
    });

    it('footer langkah 1: Batal + Lanjut melebar, tanpa Sebelumnya; panah Lanjut hanya saat hover/fokus', async () => {
        await openWizard();

        expect(button('Batal')).not.toBeNull();
        expect(
            within(wizardPanel()).queryByRole('button', { name: 'Sebelumnya' }),
        ).toBeNull();
        const next = button('Lanjut');
        expect(next.className).toContain('basis-1/2');
        const arrow = next.querySelector('svg');
        expect(arrow?.getAttribute('class')).toContain('hidden');
        expect(arrow?.getAttribute('class')).toContain('group-hover:block');
        expect(arrow?.getAttribute('class')).toContain(
            'group-focus-visible:block',
        );
    });

    it('Lanjut pindah langkah, fokus ke judul langkah (h3); langkah 2–3 punya Sebelumnya; langkah 4 = Simpan', async () => {
        await openWizard();

        await goToStep(2);
        const heading = screen.getByRole('heading', {
            level: 3,
            name: 'Diagnosis & Tindakan',
        });
        await waitFor(() => expect(document.activeElement).toBe(heading));
        expect(button('Sebelumnya')).not.toBeNull();
        expect(button('Lanjut').className).toContain('basis-3/8');
        expect(
            within(wizardPanel()).getByLabelText('Diagnosis'),
        ).not.toBeNull();
        expect(
            within(wizardPanel()).getByLabelText('Catatan tindakan'),
        ).not.toBeNull();

        await goToStepFrom(2, 4);
        expect(button('Simpan')).not.toBeNull();
        expect(
            within(wizardPanel()).queryByRole('button', { name: 'Lanjut' }),
        ).toBeNull();

        fireEvent.click(button('Sebelumnya'));
        expect(
            await screen.findByRole('heading', {
                level: 3,
                name: 'Obat & Lampiran',
            }),
        ).not.toBeNull();
    });

    it('start_step 3 (rel Lampiran) membuka langsung langkah 3 dengan daftar lampiran dan input unggah', async () => {
        useWizard({
            files: [
                {
                    id: 3,
                    name: 'rontgen.png',
                    size: 2048,
                    mime_type: 'image/png',
                    created_at: '2026-11-30T02:00:00.000000Z',
                    uploaded_by_name: 'Asisten A',
                    visible_to_patient: true,
                    download_url: '/staff/files/3/download',
                },
            ],
        });
        await openWizard(3);

        expect(
            screen.getByRole('heading', { level: 3, name: 'Obat & Lampiran' }),
        ).not.toBeNull();
        const panel = wizardPanel();
        expect(within(panel).getByText('rontgen.png')).not.toBeNull();
        expect(within(panel).getByText('Tampil ke pasien')).not.toBeNull();
        expect(within(panel).getByLabelText('Pilih berkas')).not.toBeNull();
    });

    it('tanpa can_manage_files: keterangan "Anda tidak punya izin mengelola lampiran."', async () => {
        useWizard({ can_manage_files: false });
        await openWizard(3);

        expect(
            within(wizardPanel()).getByText(
                'Anda tidak punya izin mengelola lampiran.',
            ),
        ).not.toBeNull();
        expect(
            within(wizardPanel()).queryByLabelText('Pilih berkas'),
        ).toBeNull();
    });

    it('memilih berkas langsung mengunggah lewat route lampiran lama (tanpa menunggu Simpan)', async () => {
        await openWizard(3);

        const file = new File(['x'], 'foto.png', { type: 'image/png' });
        fireEvent.change(within(wizardPanel()).getByLabelText('Pilih berkas'), {
            target: { files: [file] },
        });
        const [url, body, options] = lastCall(router.post);
        expect(url).toBe('/staff/visits/40/files');
        expect(body).toEqual({ files: [file] });
        expect(options).toEqual(
            expect.objectContaining({ forceFormData: true }),
        );
        await act(async () => options.onSuccess?.());
        expect(spies.onChanged).toHaveBeenCalled();
    });

    it('langkah 2: "Lihat riwayat kunjungan" membuka panel ketiga di atas wizard', async () => {
        await openWizard(2);

        fireEvent.click(button('Lihat riwayat kunjungan'));
        expect(spies.onStateChange).toHaveBeenLastCalledWith(
            expect.objectContaining({
                stack: [
                    { type: 'detail', appointment_id: 12 },
                    { type: 'wizard', appointment_id: 12, start_step: 2 },
                    { type: 'history', appointment_id: 12 },
                ],
            }),
        );
    });

    it('langkah 4: satu sakelar "Tampilkan ke pasien" per bagian; tanpa izin nonaktif + keterangan', async () => {
        useWizard({ can_manage_visibility: false });
        await openWizard(4);

        const switches = within(wizardPanel()).getAllByRole('switch');
        expect(switches).toHaveLength(7);
        switches.forEach((item) =>
            expect(item.hasAttribute('disabled')).toBe(true),
        );
        expect(
            within(wizardPanel()).getByText(
                'Anda tidak punya izin mengatur visibilitas.',
            ),
        ).not.toBeNull();
    });
});

describe('ExamWizardPanel: mode simpan (D-308, D-312 U2)', () => {
    it('unavailable: alert warning + tautan halaman kunjungan; Simpan nonaktif; field hanya-baca', async () => {
        useWizard({
            mode: 'unavailable',
            direct_fields: [],
            request_fields: [],
            has_record: false,
            record: null,
        });
        await openWizard(4);
        const panel = wizardPanel();

        expect(
            within(panel).getByText('Catatan belum bisa disimpan'),
        ).not.toBeNull();
        expect(
            within(panel)
                .getByRole('link', { name: 'Buka halaman kunjungan' })
                .getAttribute('href'),
        ).toBe('/staff/visits/40');
        expect(button('Simpan').hasAttribute('disabled')).toBe(true);
        const summary = within(panel).getByLabelText('Ringkasan pemeriksaan');
        expect(summary.hasAttribute('readonly')).toBe(true);
        expect(within(panel).getAllByText('Hanya-baca.').length).toBe(2);
    });

    it('request_change: field berubah diberi badge "Menunggu dokter"; Simpan tanpa alasan ditolak di tempat', async () => {
        useWizard({
            mode: 'request_change',
            direct_fields: [],
            request_fields: [
                'complaint',
                'findings',
                'diagnosis',
                'treatment',
                'medication',
                'summary',
                'recommendation',
            ],
            can_manage_visibility: false,
        });
        await openWizard();
        const panel = wizardPanel();

        expect(within(panel).getByRole('status').textContent).toContain(
            'Perubahan Anda dikirim ke dokter sebagai permintaan dan menunggu persetujuan.',
        );
        expect(within(panel).queryByText('Menunggu dokter')).toBeNull();
        type('Keluhan', 'Ngilu saat minum dingin');
        expect(within(panel).getByText('Menunggu dokter')).not.toBeNull();

        await goToStep(4);
        expect(within(panel).getByLabelText('Alasan perubahan')).not.toBeNull();
        fireEvent.click(button('Simpan'));

        expect(within(panel).getByText('Alasan wajib diisi.')).not.toBeNull();
        await waitFor(() =>
            expect(document.activeElement).toBe(
                within(panel).getByLabelText('Alasan perubahan'),
            ),
        );
        expect(router.post).not.toHaveBeenCalled();
        expect(router.patch).not.toHaveBeenCalled();
    });

    it('request_change: hanya POST permintaan perubahan dengan field berubah + alasan; sukses → ringkasan di panel detail', async () => {
        useWizard({
            mode: 'request_change',
            direct_fields: [],
            request_fields: ['complaint', 'diagnosis'],
        });
        await openWizard();
        type('Keluhan', 'Ngilu saat minum dingin');
        await goToStep(4);
        type('Alasan perubahan', 'Pasien menambah keluhan');
        fireEvent.click(button('Simpan'));

        expect(router.patch).not.toHaveBeenCalled();
        const [url, body, options] = lastCall(router.post);
        expect(url).toBe('/staff/visits/40/medical-record/change-requests');
        expect(body).toEqual({
            proposed_values: { complaint: 'Ngilu saat minum dingin' },
            reason: 'Pasien menambah keluhan',
        });
        expect(spies.onSavingChange).toHaveBeenLastCalledWith(true);

        await act(async () => {
            options.onSuccess?.();
            options.onFinish?.();
        });
        expect(spies.onSavingChange).toHaveBeenLastCalledWith(false);
        expect(spies.onChanged).toHaveBeenCalledTimes(1);
        await waitFor(() => expect(panelElement('wizard')).toBeNull());
        await waitFor(() =>
            expect(
                document.querySelector('[data-test="save-summary"]')
                    ?.textContent,
            ).toBe('Menunggu persetujuan dokter: Keluhan.'),
        );
    });

    it('direct penuh: PATCH hanya field berubah, lalu PUT visibilitas per sakelar berubah, berurutan', async () => {
        await openWizard();
        type('Keluhan', 'Ngilu');
        await goToStep(4);
        expect(
            within(wizardPanel()).queryByLabelText('Alasan perubahan'),
        ).toBeNull();
        const findingsSwitch = within(wizardPanel()).getByRole('switch', {
            name: 'Tampilkan ke pasien: Hasil pemeriksaan',
        });
        fireEvent.click(findingsSwitch);
        fireEvent.click(button('Simpan'));

        const [url, body, options] = lastCall(router.patch);
        expect(url).toBe('/staff/visits/40/medical-record');
        expect(body).toEqual({ complaint: 'Ngilu', base_version: 1 });
        expect(router.put).not.toHaveBeenCalled();

        await act(async () => {
            options.onSuccess?.(savedPage());
            options.onFinish?.();
        });
        const [putUrl, putBody, putOptions] = lastCall(router.put);
        expect(putUrl).toBe('/staff/visits/40/medical-record/visibility');
        expect(putBody).toEqual({
            field: 'findings',
            is_visible_to_patient: true,
        });
        expect(spies.onSavingChange).toHaveBeenCalledTimes(1);

        await act(async () => {
            putOptions.onSuccess?.();
            putOptions.onFinish?.();
        });
        expect(spies.onSavingChange).toHaveBeenLastCalledWith(false);
        expect(spies.onChanged).toHaveBeenCalledTimes(1);
        await waitFor(() =>
            expect(
                document.querySelector('[data-test="save-summary"]')
                    ?.textContent,
            ).toBe('Tersimpan: Keluhan.'),
        );
    });

    it('direct sebagian: PATCH field delegasi dulu, sesudah onSuccess baru POST permintaan untuk field lain', async () => {
        useWizard({
            direct_fields: ['complaint', 'findings'],
            request_fields: [
                'diagnosis',
                'treatment',
                'medication',
                'summary',
                'recommendation',
            ],
        });
        await openWizard();
        expect(within(wizardPanel()).getByRole('status').textContent).toContain(
            'Perubahan pada bagian yang didelegasikan langsung disimpan; bagian lain dikirim ke dokter sebagai permintaan.',
        );
        type('Keluhan', 'Ngilu');
        await goToStep(2);
        type('Diagnosis', 'Karies');
        await goToStepFrom(2, 4);
        type('Alasan perubahan', 'Diagnosis dari dokter jaga');
        fireEvent.click(button('Simpan'));

        expect(lastCall(router.patch)[1]).toEqual({
            complaint: 'Ngilu',
            base_version: 1,
        });
        expect(router.post).not.toHaveBeenCalled();

        await act(async () => {
            lastCall(router.patch)[2].onSuccess?.(savedPage());
            lastCall(router.patch)[2].onFinish?.();
        });
        const [url, body, options] = lastCall(router.post);
        expect(url).toBe('/staff/visits/40/medical-record/change-requests');
        expect(body).toEqual({
            proposed_values: { diagnosis: 'Karies' },
            reason: 'Diagnosis dari dokter jaga',
        });

        await act(async () => {
            options.onSuccess?.();
            options.onFinish?.();
        });
        await waitFor(() =>
            expect(
                document.querySelector('[data-test="save-summary"]')
                    ?.textContent,
            ).toBe(
                'Tersimpan: Keluhan. Menunggu persetujuan dokter: Diagnosis.',
            ),
        );
    });

    it('direct sebagian, langkah kedua gagal: bagian pertama tersimpan, alert danger, isian permintaan tetap, wizard tetap terbuka', async () => {
        useWizard({
            direct_fields: ['complaint'],
            request_fields: ['diagnosis'],
        });
        await openWizard();
        type('Keluhan', 'Ngilu');
        await goToStep(2);
        type('Diagnosis', 'Karies');
        await goToStepFrom(2, 4);
        type('Alasan perubahan', 'Koreksi');
        fireEvent.click(button('Simpan'));
        await act(async () => {
            lastCall(router.patch)[2].onSuccess?.(savedPage());
            lastCall(router.patch)[2].onFinish?.();
        });

        // Server sudah menyimpan bagian langsung: detail dimuat ulang dengan catatan terbaru.
        detail = detailFixture({
            wizard: wizardFixture({
                direct_fields: ['complaint'],
                request_fields: ['diagnosis'],
                record: { ...wizardFixture().record!, complaint: 'Ngilu' },
            }),
        });
        await act(async () => {
            lastCall(router.post)[2].onError?.({
                change_request: 'Catatan sedang diubah dokter.',
            });
            lastCall(router.post)[2].onFinish?.();
        });

        expect(within(wizardPanel()).getByRole('alert').textContent).toContain(
            'Perubahan langsung sudah tersimpan, tetapi permintaan perubahan belum terkirim. Catatan sedang diubah dokter.',
        );
        expect(spies.onSavingChange).toHaveBeenLastCalledWith(false);
        expect(panelElement('wizard')).not.toBeNull();
        await waitFor(() =>
            expect(fetchMock.mock.calls.length).toBeGreaterThan(1),
        );

        // Simpan berikutnya hanya mengirim permintaan (PATCH terlewat karena tidak ada beda).
        router.patch.mockClear();
        fireEvent.click(button('Sebelumnya'));
        await screen.findByRole('heading', {
            level: 3,
            name: 'Obat & Lampiran',
        });
        fireEvent.click(button('Sebelumnya'));
        await screen.findByRole('heading', {
            level: 3,
            name: 'Diagnosis & Tindakan',
        });
        expect(
            (
                within(wizardPanel()).getByLabelText(
                    'Diagnosis',
                ) as HTMLTextAreaElement
            ).value,
        ).toBe('Karies');
        await goToStepFrom(2, 4);
        fireEvent.click(button('Simpan'));
        expect(router.patch).not.toHaveBeenCalled();
        expect(lastCall(router.post)[1]).toEqual({
            proposed_values: { diagnosis: 'Karies' },
            reason: 'Koreksi',
        });
    });

    it('galat 422 field di langkah lain: pindah ke langkah itu dan fokus ke field galat pertama (domains/08-assistant-calendar/ui-panels.md §3.11)', async () => {
        await openWizard();
        type('Keluhan', 'Ngilu');
        await goToStep(4);
        fireEvent.click(button('Simpan'));

        await act(async () => {
            lastCall(router.patch)[2].onError?.({
                complaint: 'Keluhan maksimal 5000 karakter.',
            });
            lastCall(router.patch)[2].onFinish?.();
        });

        const field = await within(wizardPanel()).findByLabelText('Keluhan');
        await waitFor(() => expect(document.activeElement).toBe(field));
        expect(field.getAttribute('aria-invalid')).toBe('true');
        expect(
            within(wizardPanel()).getByText('Keluhan maksimal 5000 karakter.'),
        ).not.toBeNull();
    });

    it('mode direct tanpa catatan + hanya perubahan permintaan: PATCH {} lebih dulu untuk membuat catatan', async () => {
        useWizard({
            direct_fields: ['complaint'],
            request_fields: ['diagnosis'],
            has_record: false,
            record: null,
        });
        await openWizard(2);
        type('Diagnosis', 'Karies');
        await goToStepFrom(2, 4);
        type('Alasan perubahan', 'Koreksi');
        fireEvent.click(button('Simpan'));

        expect(lastCall(router.patch)[1]).toEqual({ base_version: 1 });
        expect(router.post).not.toHaveBeenCalled();
    });

    it('R1 #2: langkah 1 dari 2 berakhir tanpa onSuccess/onError (500): rantai berhenti, processing false, onSavingChange(false), alert galat', async () => {
        useWizard({
            direct_fields: ['complaint'],
            request_fields: ['diagnosis'],
        });
        await openWizard();
        type('Keluhan', 'Ngilu');
        await goToStep(2);
        type('Diagnosis', 'Karies');
        await goToStepFrom(2, 4);
        type('Alasan perubahan', 'Koreksi');
        fireEvent.click(button('Simpan'));
        expect(spies.onSavingChange).toHaveBeenLastCalledWith(true);

        await act(async () => {
            lastCall(router.patch)[2].onHttpException?.({ status: 500 });
            lastCall(router.patch)[2].onFinish?.();
        });

        expect(spies.onSavingChange).toHaveBeenLastCalledWith(false);
        expect(button('Simpan').hasAttribute('disabled')).toBe(false);
        expect(router.post).not.toHaveBeenCalled();
        expect(within(wizardPanel()).getByRole('alert').textContent).toContain(
            'Gagal menyimpan. Periksa koneksi lalu coba lagi.',
        );
        expect(spies.onClose).not.toHaveBeenCalled();
        expect(panelElement('wizard')).not.toBeNull();
    });

    it('R1 #2: langkah 2 berakhir tanpa onSuccess/onError sesudah PATCH sukses: alert gagal sebagian, detail dimuat ulang', async () => {
        useWizard({
            direct_fields: ['complaint'],
            request_fields: ['diagnosis'],
        });
        await openWizard();
        type('Keluhan', 'Ngilu');
        await goToStep(2);
        type('Diagnosis', 'Karies');
        await goToStepFrom(2, 4);
        type('Alasan perubahan', 'Koreksi');
        fireEvent.click(button('Simpan'));
        await act(async () => {
            lastCall(router.patch)[2].onSuccess?.(savedPage());
            lastCall(router.patch)[2].onFinish?.();
        });
        const fetchCount = fetchMock.mock.calls.length;

        await act(async () => {
            lastCall(router.post)[2].onHttpException?.({ status: 419 });
            lastCall(router.post)[2].onFinish?.();
        });

        expect(spies.onSavingChange).toHaveBeenLastCalledWith(false);
        expect(button('Simpan').hasAttribute('disabled')).toBe(false);
        expect(within(wizardPanel()).getByRole('alert').textContent).toContain(
            'Perubahan langsung sudah tersimpan, tetapi permintaan perubahan belum terkirim. Gagal menyimpan. Periksa koneksi lalu coba lagi.',
        );
        await waitFor(() =>
            expect(fetchMock.mock.calls.length).toBeGreaterThan(fetchCount),
        );
        expect(spies.onChanged).toHaveBeenCalledTimes(1);
    });

    it('403 di tengah rantai: tumpukan ditutup, toast error izin, polling dilanjutkan', async () => {
        await openWizard();
        type('Keluhan', 'Ngilu');
        await goToStep(4);
        fireEvent.click(button('Simpan'));

        let result: boolean | void = undefined;
        await act(async () => {
            result = lastCall(router.patch)[2].onHttpException?.({
                status: 403,
            });
        });
        expect(result).toBe(false);
        expect(spies.onClose).toHaveBeenCalledTimes(1);
        expect(toast.error).toHaveBeenCalledWith(
            'Anda tidak punya izin menyimpan catatan ini.',
            expect.anything(),
        );
        expect(spies.onSavingChange).toHaveBeenLastCalledWith(false);
    });
});

describe('ExamWizardPanel: buang isian (domains/08-assistant-calendar/ui-panels.md §3.11, domains/08-assistant-calendar/ui.md §3.8)', () => {
    it('tanpa perubahan: Batal menutup wizard tanpa dialog', async () => {
        await openWizard();

        fireEvent.click(button('Batal'));
        await waitFor(() => expect(panelElement('wizard')).toBeNull());
        expect(
            screen.queryByText('Buang isian yang belum disimpan?'),
        ).toBeNull();
    });

    it('dengan perubahan: Batal membuka dialog; "Kembali" mempertahankan isian; "Buang" menutup wizard', async () => {
        await openWizard();
        type('Keluhan', 'Ngilu');

        fireEvent.click(button('Batal'));
        const dialog = await screen.findByRole('dialog', {
            name: 'Buang isian yang belum disimpan?',
        });
        expect(
            within(dialog).getByText(
                'Perubahan pada catatan pemeriksaan Budi Santoso tidak akan disimpan.',
            ),
        ).not.toBeNull();
        await waitFor(() =>
            expect(document.activeElement).toBe(
                within(dialog).getByRole('button', { name: 'Kembali' }),
            ),
        );
        fireEvent.click(
            within(dialog).getByRole('button', { name: 'Kembali' }),
        );
        await waitFor(() =>
            expect(
                screen.queryByRole('dialog', {
                    name: 'Buang isian yang belum disimpan?',
                }),
            ).toBeNull(),
        );
        expect(
            (
                within(wizardPanel()).getByLabelText(
                    'Keluhan',
                ) as HTMLTextAreaElement
            ).value,
        ).toBe('Ngilu');

        fireEvent.click(button('Batal'));
        fireEvent.click(
            within(
                await screen.findByRole('dialog', {
                    name: 'Buang isian yang belum disimpan?',
                }),
            ).getByRole('button', { name: 'Buang' }),
        );
        await waitFor(() => expect(panelElement('wizard')).toBeNull());
        expect(panelElement('detail')).not.toBeNull();
    });

    it('BR2 putaran 3 (design/04-components/05-overlays-feedback.md §1): "Kembali" pada dialog buang isian mengembalikan fokus ke tombol Batal pemicunya, bukan BODY', async () => {
        await openWizard();
        type('Keluhan', 'Ngilu');
        const cancel = button('Batal');
        cancel.focus();
        fireEvent.click(cancel);
        const dialog = await screen.findByRole('dialog', {
            name: 'Buang isian yang belum disimpan?',
        });

        fireEvent.click(
            within(dialog).getByRole('button', { name: 'Kembali' }),
        );
        await waitFor(() =>
            expect(
                screen.queryByRole('dialog', {
                    name: 'Buang isian yang belum disimpan?',
                }),
            ).toBeNull(),
        );
        await waitFor(() => expect(document.activeElement).toBe(cancel));
    });

    it('BR2 putaran 3: Esc menutup dialog buang isian dan fokus kembali ke pemicu; pemicu tidak terfokus = judul panel wizard, tidak pernah BODY', async () => {
        await openWizard();
        type('Keluhan', 'Ngilu');
        const field = within(wizardPanel()).getByLabelText('Keluhan');
        field.focus();
        fireEvent.keyDown(field, { key: 'Escape' });
        const dialog = await screen.findByRole('dialog', {
            name: 'Buang isian yang belum disimpan?',
        });
        fireEvent.keyDown(dialog, { key: 'Escape' });
        await waitFor(() =>
            expect(
                screen.queryByRole('dialog', {
                    name: 'Buang isian yang belum disimpan?',
                }),
            ).toBeNull(),
        );
        await waitFor(() => expect(document.activeElement).toBe(field));

        // Klik di Safari/alat otomatis tidak memfokuskan tombol (V4 T6): pemicu tidak diketahui.
        (document.activeElement as HTMLElement).blur();
        fireEvent.click(button('Batal'));
        const again = await screen.findByRole('dialog', {
            name: 'Buang isian yang belum disimpan?',
        });
        fireEvent.click(within(again).getByRole('button', { name: 'Kembali' }));
        await waitFor(() =>
            expect(document.activeElement).toBe(
                within(wizardPanel()).getByRole('heading', { level: 2 }),
            ),
        );
        expect(document.activeElement).not.toBe(document.body);
    });

    it('dengan perubahan: Esc dan klik overlay juga meminta konfirmasi', async () => {
        await openWizard();
        type('Keluhan', 'Ngilu');

        fireEvent.keyDown(document.activeElement ?? document.body, {
            key: 'Escape',
        });
        expect(
            await screen.findByRole('dialog', {
                name: 'Buang isian yang belum disimpan?',
            }),
        ).not.toBeNull();
        expect(panelElement('wizard')).not.toBeNull();
        fireEvent.click(screen.getByRole('button', { name: 'Kembali' }));
        await waitFor(() =>
            expect(
                screen.queryByRole('dialog', {
                    name: 'Buang isian yang belum disimpan?',
                }),
            ).toBeNull(),
        );

        await clickOverlay();
        expect(
            await screen.findByRole('dialog', {
                name: 'Buang isian yang belum disimpan?',
            }),
        ).not.toBeNull();
        expect(spies.onClose).not.toHaveBeenCalled();
    });
});

async function goToStepFrom(from: number, to: number) {
    for (let current = from; current < to; current++) {
        fireEvent.click(button('Lanjut'));
        await screen.findByRole('heading', {
            level: 3,
            name: STEP_TITLES[current],
        });
    }
}

// V4 T6 (domains/08-assistant-calendar/ui.md §3.8): fokus kembali ke tombol pemicu, juga bila klik tidak memberi fokus ke tombol (Safari, klik
// lewat alat bantu; `fireEvent.click` di jsdom juga tidak memfokuskan).
describe('ExamWizardPanel: fokus kembali ke pemicu (V4 T6, domains/08-assistant-calendar/ui.md §3.8)', () => {
    async function openWizardFromDetail() {
        renderPanels([{ type: 'detail', appointment_id: 12 }], spies);
        const fill = await screen.findByRole('button', {
            name: 'Isi catatan pemeriksaan',
        });
        fireEvent.click(fill);
        await screen.findByRole('dialog', { name: 'Catatan Pemeriksaan' });

        return fill;
    }

    it('Esc menutup wizard: fokus ke tombol "Isi catatan pemeriksaan"', async () => {
        const fill = await openWizardFromDetail();

        fireEvent.keyDown(document.activeElement ?? document.body, {
            key: 'Escape',
        });

        await waitFor(() => expect(panelElement('wizard')).toBeNull());
        await waitFor(() => expect(document.activeElement).toBe(fill));
    });

    it('Simpan sukses menutup wizard: fokus ke tombol catatan pemeriksaan', async () => {
        const fill = await openWizardFromDetail();
        type('Keluhan', 'Ngilu');
        await goToStep(4);
        fireEvent.click(button('Simpan'));
        await act(async () => {
            lastCall(router.patch)[2].onSuccess?.(savedPage());
            lastCall(router.patch)[2].onFinish?.();
        });

        await waitFor(() => expect(panelElement('wizard')).toBeNull());
        await waitFor(() => expect(document.activeElement).toBe(fill));
    });

    it('menutup riwayat (dibuka dari langkah 2): fokus ke tombol "Lihat riwayat kunjungan"', async () => {
        fetchMock.mockImplementation(async (url: string) =>
            url.includes('visit-history')
                ? jsonResponse(historyFixture())
                : jsonResponse(detail),
        );
        await openWizardFromDetail();
        await goToStep(2);
        const history = button('Lihat riwayat kunjungan');
        fireEvent.click(history);
        await screen.findByRole('dialog', { name: /Riwayat Kunjungan/ });

        fireEvent.keyDown(document.activeElement ?? document.body, {
            key: 'Escape',
        });

        await waitFor(() => expect(panelElement('history')).toBeNull());
        await waitFor(() => expect(document.activeElement).toBe(history));
    });
});

const VERSION_CONFLICT =
    'Catatan sudah diubah orang lain. Salin isian Anda bila masih diperlukan, lalu muat ulang.';
const UNCERTAIN =
    'Belum pasti tersimpan. Salin isian Anda bila masih diperlukan, lalu muat ulang untuk memeriksanya.';
const LOAD_FAILED = 'Gagal memuat detail pendaftaran.';

// Harapan: domains/06-clinical-records/spec.md §4.18, domains/08-assistant-calendar/spec.md §4.11, ui-panels.md §3.11 (D-985).
describe('ExamWizardPanel: versi yang dipegang (PK-40, D-985)', () => {
    const conflict = () =>
        wizardPanel().querySelector<HTMLElement>(
            '[data-test="wizard-conflict"]',
        );
    const textareaValue = (label: string) =>
        (within(wizardPanel()).getByLabelText(label) as HTMLTextAreaElement)
            .value;

    async function rejectFirstPatch() {
        await openWizard();
        type('Keluhan', 'Ngilu');
        await goToStep(4);
        type('Ringkasan pemeriksaan', 'Ketikan asisten');
        fireEvent.click(button('Simpan'));
        await act(async () => {
            lastCall(router.patch)[2].onError?.({
                base_version: VERSION_CONFLICT,
            });
            lastCall(router.patch)[2].onFinish?.();
        });
    }

    async function reload() {
        await act(async () => {
            fireEvent.click(button('Muat ulang'));
        });
    }

    it('PATCH mengirim versi catatan saat wizard dibuka', async () => {
        useWizard({ record_version: 3 });
        await openWizard();
        type('Keluhan', 'Ngilu');
        await goToStep(4);
        fireEvent.click(button('Simpan'));

        expect(lastCall(router.patch)[1]).toEqual({
            complaint: 'Ngilu',
            base_version: 3,
        });
    });

    it('PATCH pertama ditolak: pesan di tempat galat rantai, rantai berhenti, isian tetap', async () => {
        useWizard({
            direct_fields: ['complaint', 'summary'],
            request_fields: ['diagnosis'],
        });
        await openWizard();
        type('Keluhan', 'Ngilu');
        await goToStep(2);
        type('Diagnosis', 'Karies');
        await goToStepFrom(2, 4);
        type('Alasan perubahan', 'Koreksi');
        fireEvent.click(button('Simpan'));
        await act(async () => {
            lastCall(router.patch)[2].onError?.({
                base_version: VERSION_CONFLICT,
            });
            lastCall(router.patch)[2].onFinish?.();
        });

        expect(conflict()?.textContent).toBe(`${VERSION_CONFLICT}Muat ulang`);
        expect(document.activeElement).toBe(conflict());
        expect(router.post).not.toHaveBeenCalled();
        expect(spies.onSavingChange).toHaveBeenLastCalledWith(false);
        expect(textareaValue('Alasan perubahan')).toBe('Koreksi');
        expect(panelElement('wizard')).not.toBeNull();
    });

    it('sukses tanpa saved_version yang cocok: rantai berhenti, panel tidak ditutup, pesan belum pasti', async () => {
        await openWizard();
        type('Keluhan', 'Ngilu');
        await goToStep(4);
        fireEvent.click(
            within(wizardPanel()).getByRole('switch', {
                name: 'Tampilkan ke pasien: Hasil pemeriksaan',
            }),
        );
        fireEvent.click(button('Simpan'));
        await act(async () => {
            lastCall(router.patch)[2].onSuccess?.({ flash: {} });
            lastCall(router.patch)[2].onFinish?.();
        });

        expect(router.put).not.toHaveBeenCalled();
        expect(conflict()?.textContent).toBe(`${UNCERTAIN}Muat ulang`);
        expect(button('Simpan').hasAttribute('disabled')).toBe(false);
        expect(spies.onSavingChange).toHaveBeenLastCalledWith(false);
        expect(panelElement('wizard')).not.toBeNull();
    });

    it('unggah berkas memuat ulang detail tetapi tidak mengganti versi yang dipegang', async () => {
        await openWizard(3);
        detail = detailFixture({
            wizard: wizardFixture({ record_version: 9 }),
        });
        fireEvent.change(within(wizardPanel()).getByLabelText('Pilih berkas'), {
            target: { files: [new File(['x'], 'foto.png')] },
        });
        const fetchCount = fetchMock.mock.calls.length;
        await act(async () => lastCall(router.post)[2].onSuccess?.());
        await waitFor(() =>
            expect(fetchMock.mock.calls.length).toBeGreaterThan(fetchCount),
        );
        await goToStepFrom(3, 4);
        type('Ringkasan pemeriksaan', 'Sudah ditambal');
        fireEvent.click(button('Simpan'));

        expect(lastCall(router.patch)[1]).toMatchObject({ base_version: 1 });
    });

    it('PATCH berhasil lalu permintaan gagal: Simpan berikutnya memakai versi baru dari flash', async () => {
        useWizard({
            direct_fields: ['complaint'],
            request_fields: ['diagnosis'],
        });
        await openWizard();
        type('Keluhan', 'Ngilu');
        await goToStep(2);
        type('Diagnosis', 'Karies');
        await goToStepFrom(2, 4);
        type('Alasan perubahan', 'Koreksi');
        fireEvent.click(button('Simpan'));
        await act(async () => {
            lastCall(router.patch)[2].onSuccess?.(savedPage(2));
            lastCall(router.patch)[2].onFinish?.();
        });
        await act(async () => {
            lastCall(router.post)[2].onError?.({
                change_request: 'Catatan sedang diubah dokter.',
            });
            lastCall(router.post)[2].onFinish?.();
        });
        fireEvent.click(button('Simpan'));

        // Catatan fixture masih berisi keluhan lama, jadi PATCH dikirim lagi, kini dengan versi 2.
        expect(lastCall(router.patch)[1]).toMatchObject({ base_version: 2 });
    });

    it('"Muat ulang" memasang ulang isi sesudah data datang, di langkah yang sama, fokus ke judul langkah', async () => {
        await rejectFirstPatch();
        detail = detailFixture({
            wizard: wizardFixture({
                record_version: 5,
                record: {
                    ...wizardFixture().record!,
                    summary: 'Ringkasan dokter',
                },
            }),
        });
        await reload();

        await waitFor(() =>
            expect(textareaValue('Ringkasan pemeriksaan')).toBe(
                'Ringkasan dokter',
            ),
        );
        expect(conflict()).toBeNull();
        expect(document.activeElement).toBe(
            within(wizardPanel()).getByRole('heading', {
                level: 3,
                name: STEP_TITLES[3],
            }),
        );
        type('Ringkasan pemeriksaan', 'Ringkasan baru');
        fireEvent.click(button('Simpan'));
        expect(lastCall(router.patch)[1]).toMatchObject({ base_version: 5 });
    });

    it('"Muat ulang" yang gagal memuat mempertahankan isian dan bisa ditekan lagi', async () => {
        await rejectFirstPatch();
        fetchMock.mockImplementationOnce(async () => jsonResponse({}, 500));
        await reload();

        await waitFor(() =>
            expect(conflict()?.textContent).toBe(
                `${VERSION_CONFLICT}${LOAD_FAILED}Muat ulang`,
            ),
        );
        expect(textareaValue('Ringkasan pemeriksaan')).toBe('Ketikan asisten');

        detail = detailFixture({
            wizard: wizardFixture({ record_version: 5 }),
        });
        await reload();
        await waitFor(() => expect(conflict()).toBeNull());
        expect(textareaValue('Ringkasan pemeriksaan')).toBe('');
    });
});

// Harapan: domains/08-assistant-calendar/ui-panels.md §3.11 (bagian Tindakan, D-1032), design/04-components/01-buttons-forms.md §12.
describe('ExamWizardPanel: bagian Tindakan (§3.11)', () => {
    const SCALING = { id: 4, name: 'Scaling' };
    const TAMBAL = { id: 7, name: 'Tambal gigi' };
    const ALL_FIELDS = wizardFixture().direct_fields;

    function picker(): HTMLElement {
        return document.getElementById('wizard-treatment_ids') as HTMLElement;
    }

    function section(): HTMLElement {
        return within(wizardPanel()).getByRole('region', { name: 'Tindakan' });
    }

    /** Buka daftar, klik tiap nama, lalu tutup lagi dengan Esc. */
    async function pick(...names: string[]) {
        fireEvent.click(picker());

        for (const name of names) {
            fireEvent.click(await screen.findByRole('option', { name }));
        }

        fireEvent.keyDown(screen.getByRole('combobox'), { key: 'Escape' });
        await waitFor(() => expect(screen.queryByRole('option')).toBeNull());
    }

    function giveChoices(
        choices: { id: number; name: string }[],
        overrides: Partial<CalendarWizard> = {},
    ) {
        useWizard({
            record: {
                ...wizardFixture().record!,
                treatment_choices: choices,
            },
            ...overrides,
        });
    }

    async function save() {
        await goToStepFrom(2, 4);
        fireEvent.click(button('Simpan'));
    }

    async function summaryAfter(options: VisitOptions, page?: unknown) {
        await act(async () => {
            options.onSuccess?.(page);
            options.onFinish?.();
        });
        await waitFor(() => expect(panelElement('wizard')).toBeNull());
        await waitFor(() =>
            expect(
                document.querySelector('[data-test="save-summary"]'),
            ).not.toBeNull(),
        );

        return document.querySelector('[data-test="save-summary"]')!
            .textContent;
    }

    it('satu bagian "Tindakan": Pilihan tindakan lalu Catatan tindakan', async () => {
        await openWizard(2);
        const inside = within(section());

        expect(inside.getByText('Pilihan tindakan')).not.toBeNull();
        expect(
            picker().compareDocumentPosition(
                inside.getByLabelText('Catatan tindakan'),
            ) & Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        expect(inside.queryByText('Menunggu dokter')).toBeNull();
        expect(inside.queryByText('Hanya-baca.')).toBeNull();
    });

    it('langsung, pilihan saja: PATCH treatment_ids tanpa treatment; ringkasan menyebut "Tindakan"', async () => {
        await openWizard(2);
        await pick('Tambal gigi', 'Scaling');
        await save();

        const [, body, options] = lastCall(router.patch);
        expect(body).toEqual({ treatment_ids: [7, 4], base_version: 1 });
        expect(await summaryAfter(options, savedPage())).toBe(
            'Tersimpan: Tindakan.',
        );
    });

    it('langsung, catatan saja: PATCH treatment tanpa treatment_ids', async () => {
        giveChoices([SCALING]);
        await openWizard(2);
        type('Catatan tindakan', 'gigi 16, komposit');
        await save();

        expect(lastCall(router.patch)[1]).toEqual({
            treatment: 'gigi 16, komposit',
            base_version: 1,
        });
    });

    it('langsung, pilihan dan catatan: keduanya terkirim dan "Tindakan" disebut sekali', async () => {
        await openWizard(2);
        await pick('Scaling');
        type('Catatan tindakan', 'gigi 16, komposit');
        await save();

        const [, body, options] = lastCall(router.patch);
        expect(body).toEqual({
            treatment: 'gigi 16, komposit',
            treatment_ids: [4],
            base_version: 1,
        });
        expect(await summaryAfter(options, savedPage())).toBe(
            'Tersimpan: Tindakan.',
        );
    });

    it('semua pilihan dilepas: PATCH treatment_ids []', async () => {
        giveChoices([SCALING]);
        await openWizard(2);
        fireEvent.click(
            within(section()).getByRole('button', { name: 'Lepas Scaling' }),
        );
        await save();

        expect(lastCall(router.patch)[1]).toEqual({
            treatment_ids: [],
            base_version: 1,
        });
    });

    it('permintaan: proposed_values.treatment_ids, satu bantuan dan satu badge, alasan wajib', async () => {
        useWizard({
            mode: 'request_change',
            direct_fields: [],
            request_fields: ALL_FIELDS,
        });
        await openWizard(2);
        await pick('Tambal gigi');
        expect(within(section()).getAllByText('Menunggu dokter')).toHaveLength(
            1,
        );
        type('Catatan tindakan', 'gigi 16');
        expect(within(section()).getAllByText('Menunggu dokter')).toHaveLength(
            1,
        );
        expect(
            within(section()).getAllByText(
                'Dikirim ke dokter sebagai permintaan.',
            ),
        ).toHaveLength(1);

        await save();
        expect(
            within(wizardPanel()).getByText('Alasan wajib diisi.'),
        ).not.toBeNull();
        expect(router.post).not.toHaveBeenCalled();

        type('Alasan perubahan', 'Tambahan dari dokter');
        fireEvent.click(button('Simpan'));
        expect(router.patch).not.toHaveBeenCalled();
        const [, body, options] = lastCall(router.post);
        expect(body).toEqual({
            proposed_values: { treatment: 'gigi 16', treatment_ids: [7] },
            reason: 'Tambahan dari dokter',
        });
        expect(await summaryAfter(options)).toBe(
            'Menunggu persetujuan dokter: Tindakan.',
        );
    });

    it('urutan berbeda bukan perubahan: Batal menutup tanpa dialog', async () => {
        giveChoices([TAMBAL, SCALING]);
        await openWizard(2);
        // Lepas lalu pilih lagi: urutan menjadi Scaling, Tambal gigi.
        fireEvent.click(
            within(section()).getByRole('button', {
                name: 'Lepas Tambal gigi',
            }),
        );
        await pick('Tambal gigi');
        fireEvent.click(button('Batal'));

        await waitFor(() => expect(panelElement('wizard')).toBeNull());
        expect(
            screen.queryByText('Buang isian yang belum disimpan?'),
        ).toBeNull();
    });

    it('pilihan berubah: Batal meminta konfirmasi buang isian', async () => {
        await openWizard(2);
        await pick('Scaling');
        fireEvent.click(button('Batal'));

        expect(
            await screen.findByRole('dialog', {
                name: 'Buang isian yang belum disimpan?',
            }),
        ).not.toBeNull();
    });

    it.each(['treatment_ids', 'proposed_values.treatment_ids'])(
        'galat %s saat di langkah 4: pindah ke langkah 2, fokus pemicu, hilang saat pilihan diganti',
        async (key) => {
            const isRequest = key.startsWith('proposed_values');

            if (isRequest) {
                useWizard({
                    mode: 'request_change',
                    direct_fields: [],
                    request_fields: ALL_FIELDS,
                });
            }

            await openWizard(2);
            await pick('Scaling');
            await goToStepFrom(2, 4);

            if (isRequest) {
                type('Alasan perubahan', 'Koreksi');
            }

            fireEvent.click(button('Simpan'));
            const send = isRequest ? router.post : router.patch;
            await act(async () => {
                lastCall(send)[2].onError?.({
                    [key]: 'Tindakan yang dipilih tidak tersedia.',
                    [isRequest ? 'proposed_values.treatment' : 'treatment']:
                        'Catatan terlalu panjang.',
                });
                lastCall(send)[2].onFinish?.();
            });

            await within(wizardPanel()).findByText(
                'Tindakan yang dipilih tidak tersedia.',
            );
            await waitFor(() => expect(document.activeElement).toBe(picker()));
            expect(picker().getAttribute('aria-invalid')).toBe('true');
            expect(picker().getAttribute('aria-describedby')).toContain(
                'wizard-treatment_ids-error',
            );

            await pick('Tambal gigi');
            expect(
                within(wizardPanel()).queryByText(
                    'Tindakan yang dipilih tidak tersedia.',
                ),
            ).toBeNull();
            expect(picker().getAttribute('aria-invalid')).toBeNull();
        },
    );

    it('hanya-baca: pemicu nonaktif, nama terbaca, catatan readOnly, satu bantuan', async () => {
        giveChoices([SCALING, TAMBAL], {
            direct_fields: ['complaint'],
            treatment_options: [],
        });
        await openWizard(2);
        const inside = within(section());

        expect(picker().hasAttribute('disabled')).toBe(true);
        expect(inside.getByText('Scaling')).not.toBeNull();
        expect(inside.getByText('Tambal gigi')).not.toBeNull();
        expect(
            inside.getByLabelText('Catatan tindakan').hasAttribute('readonly'),
        ).toBe(true);
        expect(inside.getAllByText('Hanya-baca.')).toHaveLength(1);
    });
});

// Harapan: design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis (galat lalu bantuan, `aria-invalid`),
// design/04-components/01-buttons-forms.md §5.
describe('ExamWizardPanel: galat unggah lampiran (PK-63)', () => {
    const HELP_ID = 'wizard-files-input-help';
    const ERROR_ID = 'wizard-files-input-error';
    const TOO_BIG_FIRST = 'Berkas rontgen.png lebih dari 10 MB.';
    const TOO_BIG_SECOND = 'Berkas foto.png lebih dari 10 MB.';

    function fileInput(): HTMLElement {
        return within(wizardPanel()).getByLabelText('Pilih berkas');
    }

    function selectFile(): VisitOptions {
        fireEvent.change(fileInput(), {
            target: { files: [new File(['x'], 'foto.png')] },
        });

        return lastCall(router.post)[2];
    }

    /** Urutan Inertia yang gagal validasi: onStart, onError, onFinish, masing-masing dirender dulu. */
    function failUpload(errors: Record<string, string>): void {
        const options = selectFile();
        act(() => options.onStart?.());
        act(() => options.onError?.(errors));
        act(() => options.onFinish?.());
    }

    it('semua pesan dibacakan dulu lalu bantuan, isian bertanda tidak sah', async () => {
        await openWizard(3);

        failUpload({
            'files.0': TOO_BIG_FIRST,
            'files.1': TOO_BIG_SECOND,
        });

        const input = fileInput();
        expect(input.getAttribute('aria-describedby')).toBe(
            `${ERROR_ID} ${HELP_ID}`,
        );
        expect(input.getAttribute('aria-invalid')).toBe('true');
        expect(document.getElementById(HELP_ID)).not.toBeNull();
        const errorText = document.getElementById(ERROR_ID)?.textContent;
        expect(errorText).toContain(TOO_BIG_FIRST);
        expect(errorText).toContain(TOO_BIG_SECOND);
    });

    it('dua berkas dengan pesan sama: keduanya tampil tanpa peringatan React', async () => {
        await openWizard(3);
        const consoleError = vi.spyOn(console, 'error');

        try {
            failUpload({
                'files.0': TOO_BIG_FIRST,
                'files.1': TOO_BIG_FIRST,
            });

            expect(
                within(wizardPanel()).getAllByText(TOO_BIG_FIRST),
            ).toHaveLength(2);
            expect(consoleError).not.toHaveBeenCalled();
        } finally {
            consoleError.mockRestore();
        }
    });

    // Karakterisasi: sudah berlaku sebelum PK-63, dijaga agar id galat tidak ditunjuk tanpa galat.
    it('tanpa galat: hanya menunjuk bantuan, tanpa aria-invalid dan tanpa elemen galat', async () => {
        await openWizard(3);

        expect(fileInput().getAttribute('aria-describedby')).toBe(HELP_ID);
        expect(fileInput().hasAttribute('aria-invalid')).toBe(false);
        expect(document.getElementById(ERROR_ID)).toBeNull();
    });

    it('unggah ulang dimulai: galat hilang dan isian kembali hanya menunjuk bantuan', async () => {
        await openWizard(3);
        failUpload({ files: TOO_BIG_FIRST });
        expect(document.getElementById(ERROR_ID)).not.toBeNull();

        const options = selectFile();
        act(() => options.onStart?.());

        expect(document.getElementById(ERROR_ID)).toBeNull();
        expect(fileInput().getAttribute('aria-describedby')).toBe(HELP_ID);
        expect(fileInput().hasAttribute('aria-invalid')).toBe(false);
    });
});

// Harapan: design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis (fokus ke isian bermasalah; D-1107:
// dipindah sesudah unggah berhenti dan tidak direbut dari isian lain).
describe('ExamWizardPanel: fokus sesudah unggah lampiran gagal (D-1107)', () => {
    const ERRORS = { files: 'Berkas rontgen.png lebih dari 10 MB.' };

    function panel() {
        return within(wizardPanel());
    }

    /** Memilih berkas lalu menerima onStart: isian nonaktif, unggah masih berjalan. */
    function startUpload(): VisitOptions {
        fireEvent.change(panel().getByLabelText('Pilih berkas'), {
            target: { files: [new File(['x'], 'rontgen.png')] },
        });
        const options = lastCall(router.post)[2];
        act(() => options.onStart?.());

        return options;
    }

    function fail(options: VisitOptions): void {
        act(() => options.onError?.(ERRORS));
        act(() => options.onFinish?.());
    }

    it('pemakai tidak berpindah: fokus ke isian "Pilih berkas"', async () => {
        await openWizard(3);

        fail(startUpload());

        expect(document.activeElement).toBe(
            panel().getByLabelText('Pilih berkas'),
        );
    });

    it('pemakai sedang di "Obat/resep": fokus tidak direbut', async () => {
        await openWizard(3);
        const options = startUpload();
        const medication = panel().getByLabelText('Obat/resep');
        medication.focus();

        fail(options);

        expect(document.activeElement).toBe(medication);
    });

    it('pemakai mengeklik bagian kosong langkah (fokus di wadahnya): fokus kembali ke "Pilih berkas"', async () => {
        await openWizard(3);
        const options = startUpload();
        const region = panel()
            .getByLabelText('Pilih berkas')
            .closest('[role="region"]') as HTMLElement;
        region.focus();
        expect(document.activeElement).toBe(region);

        fail(options);

        expect(document.activeElement).toBe(
            panel().getByLabelText('Pilih berkas'),
        );
    });

    it('render ulang sesudah gagal tidak memindahkan fokus lagi', async () => {
        await openWizard(3);
        fail(startUpload());
        (document.activeElement as HTMLElement).blur();

        type('Obat/resep', 'Paracetamol');

        expect(document.activeElement).toBe(document.body);
    });

    it('unggah berhasil tidak memindahkan fokus', async () => {
        await openWizard(3);
        const options = startUpload();
        const focused = document.activeElement;

        await act(async () => options.onSuccess?.());
        act(() => options.onFinish?.());

        expect(document.activeElement).toBe(focused);
    });
});
