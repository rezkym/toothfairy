import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import {
    jsonResponse,
    sessionFixture,
} from '@/components/assistant-calendar/panels/panel-fixtures';
import {
    panelElement,
    cleanupPanels,
    renderPanels,
} from '@/components/assistant-calendar/panels/panel-harness';
import type { CalendarWalkInAlternative } from '@/types/assistant-calendar';

const toast = vi.hoisted(() => ({ error: vi.fn(), success: vi.fn() }));
const router = vi.hoisted(() => ({
    post: vi.fn(),
    patch: vi.fn(),
    put: vi.fn(),
    reload: vi.fn(),
}));

vi.mock('@inertiajs/react', () => ({
    router,
    usePage: () => ({ props: { clinicTimezone: 'Asia/Jakarta' } }),
    Link: ({ href, children, ...rest }: { href: string; children: never }) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
}));
vi.mock('sonner', () => ({ toast }));

// Harapan dari domains/08-assistant-calendar/ui-panels.md §3.13 (D-309, R0 W5, D-312 U5 no. 22), domains/08-assistant-calendar/backend.md §1 (POST staff/walk-in lewat `postJson`, 201
// `{booking}`, 422 kapasitas `{message, errors, alternativeSessions}`), domains/04-booking/ui.md §2.1 dan §3.4 (checklist petugas, sukses
// "Pasien terdaftar"), jawaban orchestrator P-Q1..Q3 (cutoff checklist, ringkasan sukses di panel, onChanged(id)).
const spies = {
    onClose: vi.fn(),
    onStateChange: vi.fn(),
    onChanged: vi.fn(),
    onSavingChange: vi.fn(),
};
const SITI = {
    id: 7,
    name: 'Siti Aminah',
    medical_record_number: 'RM-2026-00012',
    phone: '6281234567890',
    account_user_id: null,
    relationship_to_account: null,
    relationship_label: null,
    account_name: null,
    account_phone: null,
};
const ALTERNATIVE: CalendarWalkInAlternative = {
    id: 9,
    doctor_id: 2,
    branch_id: 1,
    starts_at: '2026-12-01T01:00:00.000000Z',
    ends_at: '2026-12-01T05:00:00.000000Z',
    state: 'open',
    capacity: 10,
    filled_capacity: 7,
    remaining_capacity: 3,
    doctor_name: 'drg. Rina',
    branch_name: 'Cabang Utama',
    branch_timezone: 'Asia/Jakarta',
    state_label: 'Dibuka',
    is_running: false,
    is_finished: false,
    is_full: false,
    can_book: true,
};
const BOOKING = {
    booking: {
        appointment: {
            id: 55,
            reference_number: 'TF-0055',
            patient_id: 7,
            patient_name: 'Siti Aminah',
            doctor_name: 'drg. Rina',
            branch_name: 'Cabang Utama',
            branch_timezone: 'Asia/Jakarta',
            starts_at: '2026-11-30T01:00:00.000000Z',
            ends_at: '2026-11-30T05:00:00.000000Z',
            created_at: '2026-11-30T02:00:00.000000Z',
            status: 'registered',
            status_label: 'Terdaftar',
            medical_record_number: 'RM-2026-00012',
            queue_number: 5,
            created_by_name: 'Asisten A',
        },
        queue: [],
        temporary_account_message: null,
    },
};
let storeResponse: () => Promise<Response>;
let fetchMock: ReturnType<typeof vi.fn>;

beforeEach(() => {
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe(): void {}
            unobserve(): void {}
            disconnect(): void {}
        },
    );
    document.cookie = 'XSRF-TOKEN=token-abc';
    storeResponse = async () => jsonResponse(BOOKING, 201);
    fetchMock = vi.fn((url: string, init?: RequestInit) => {
        if (url.startsWith('/staff/walk-in/patients')) {
            return Promise.resolve(jsonResponse({ data: [SITI] }));
        }

        if (url === '/staff/walk-in' && init?.method === 'POST') {
            return storeResponse();
        }

        return Promise.resolve(jsonResponse({}, 500));
    });
    vi.stubGlobal('fetch', fetchMock);
});

afterEach(() => {
    cleanupPanels();
    vi.unstubAllGlobals();
    vi.clearAllMocks();
});

/** Tanggal lahir 2 Mei 1980 lewat kalender (dropdown tahun dan bulan, lalu klik hari); popover tampil di luar panel, jadi dicari lewat `screen`. */
function pickBirthDate(button: HTMLElement): void {
    fireEvent.click(button);
    fireEvent.change(screen.getByRole('combobox', { name: 'Pilih tahun' }), {
        target: { value: '1980' },
    });
    fireEvent.change(screen.getByRole('combobox', { name: 'Pilih bulan' }), {
        target: { value: '4' },
    });
    fireEvent.click(
        screen.getAllByRole('button', {
            name: /(^|, )2 Mei 1980(,|$)/,
        })[0],
    );
}

function panel(): HTMLElement {
    return panelElement('walk-in') as HTMLElement;
}

async function openWalkIn() {
    renderPanels([{ type: 'walk-in', session: sessionFixture() }], spies);
    await screen.findByRole('dialog', { name: 'Daftarkan pasien' });
}

async function pickSiti() {
    fireEvent.change(within(panel()).getByLabelText('Cari pasien'), {
        target: { value: 'Siti' },
    });
    fireEvent.click(within(panel()).getByRole('button', { name: 'Cari' }));
    fireEvent.click(
        await within(panel()).findByRole('button', { name: /Siti/ }),
    );
}

function submitButton(): HTMLElement {
    return within(panel()).getByRole('button', { name: 'Daftarkan pasien' });
}

async function fillAndSubmit() {
    await pickSiti();
    fireEvent.click(
        within(panel()).getByLabelText('Identitas pasien sudah dicek'),
    );
    fireEvent.click(submitButton());
}

describe('WalkInPanel (domains/08-assistant-calendar/ui-panels.md §3.13)', () => {
    it('ringkasan sesi terisi dan hanya-baca dari entri (dokter, cabang, sesi, tanggal, sisa kuota)', async () => {
        await openWalkIn();
        const summary = panel().querySelector(
            '[data-test="walk-in-session"]',
        ) as HTMLElement;
        expect(summary.tagName).toBe('DL');

        expect(summary.textContent).toContain('drg. Rina');
        expect(summary.textContent).toContain('Cabang Utama');
        expect(summary.textContent).toContain('08.00–12.00 WIB');
        expect(summary.textContent).toContain('Senin, 30 November 2026');
        expect(summary.textContent).toContain('Sisa kuota 6');
    });

    it('checklist petugas memakai batas pembatalan dari props; tombol nonaktif sampai pasien dipilih dan identitas dicek', async () => {
        await openWalkIn();

        expect(
            within(panel()).getByText(
                'Pembatalan paling lambat 60 menit sebelum sesi dimulai',
            ),
        ).not.toBeNull();
        expect(submitButton().hasAttribute('disabled')).toBe(true);
        expect(within(panel()).getByText('Pilih pasien dulu')).not.toBeNull();

        await pickSiti();
        expect(submitButton().hasAttribute('disabled')).toBe(true);
        fireEvent.click(
            within(panel()).getByLabelText('Identitas pasien sudah dicek'),
        );
        expect(submitButton().hasAttribute('disabled')).toBe(false);
    });

    it('201: POST staff/walk-in lewat postJson; ringkasan sukses di panel yang sama; onChanged(id baru)', async () => {
        await openWalkIn();
        await fillAndSubmit();

        await waitFor(() =>
            expect(
                fetchMock.mock.calls.some(([url]) => url === '/staff/walk-in'),
            ).toBe(true),
        );
        const [, init] = fetchMock.mock.calls.find(
            ([url]) => url === '/staff/walk-in',
        ) as [string, RequestInit];
        expect((init.headers as Record<string, string>).Accept).toBe(
            'application/json',
        );
        expect((init.headers as Record<string, string>)['X-XSRF-TOKEN']).toBe(
            'token-abc',
        );
        expect(JSON.parse(init.body as string)).toEqual({
            appointment_session_id: 5,
            patient_mode: 'existing',
            identity_verified: true,
            patient_id: 7,
        });

        expect(
            await within(panel()).findByText('Pasien terdaftar'),
        ).not.toBeNull();
        expect(within(panel()).getByText('Terdaftar')).not.toBeNull();
        expect(within(panel()).getByText('Nomor antrean 5')).not.toBeNull();
        expect(spies.onChanged).toHaveBeenCalledWith(55);

        fireEvent.click(
            within(panel()).getByRole('button', { name: 'Selesai' }),
        );
        expect(spies.onClose).toHaveBeenCalledTimes(1);
    });

    it('"Daftarkan pasien lain" mengembalikan form kosong di sesi yang sama', async () => {
        await openWalkIn();
        await fillAndSubmit();
        fireEvent.click(
            await within(panel()).findByRole('button', {
                name: 'Daftarkan pasien lain',
            }),
        );

        expect(within(panel()).getByLabelText('Cari pasien')).not.toBeNull();
        expect(submitButton().hasAttribute('disabled')).toBe(true);
    });

    it('422 kapasitas penuh: alert danger + sesi alternatif; memilih alternatif mengganti sesi entri dan membuka form lagi', async () => {
        storeResponse = async () =>
            jsonResponse(
                {
                    message: 'Kuota sesi ini sudah penuh.',
                    errors: {
                        appointment_session_id: ['Kuota sesi ini sudah penuh.'],
                    },
                    alternativeSessions: [ALTERNATIVE],
                },
                422,
            );
        await openWalkIn();
        await fillAndSubmit();

        const alert = await within(panel()).findByRole('alert');
        expect(alert.textContent).toContain('Kuota sesi ini sudah penuh.');
        expect(alert.textContent).toContain('Sesi lain yang masih tersedia');
        expect(spies.onChanged).not.toHaveBeenCalled();

        fireEvent.click(within(alert).getByRole('button', { name: /3 sisa/ }));
        expect(spies.onStateChange).toHaveBeenLastCalledWith(
            expect.objectContaining({
                stack: [{ type: 'walk-in', session: ALTERNATIVE }],
            }),
        );
        await waitFor(() =>
            expect(
                panel().querySelector('[data-test="walk-in-session"]')
                    ?.textContent,
            ).toContain('Sisa kuota 3'),
        );
        expect(within(panel()).queryByRole('alert')).toBeNull();
        expect(
            panel().querySelector('[data-test="walk-in-session"]')?.textContent,
        ).toContain('Selasa, 1 Desember 2026');
    });

    it('422 validasi: pesan server tampil di panel tanpa alternatif', async () => {
        storeResponse = async () =>
            jsonResponse(
                {
                    message: 'Siti Aminah sudah terdaftar di sesi ini.',
                    errors: {
                        patient_id: [
                            'Siti Aminah sudah terdaftar di sesi ini.',
                        ],
                    },
                },
                422,
            );
        await openWalkIn();
        await fillAndSubmit();

        const alert = await within(panel()).findByRole('alert');
        expect(alert.textContent).toContain(
            'Siti Aminah sudah terdaftar di sesi ini.',
        );
        expect(alert.textContent).not.toContain(
            'Sesi lain yang masih tersedia',
        );
    });

    it('galat jaringan/server lain: toast error tetap tampil', async () => {
        storeResponse = async () => jsonResponse({}, 500);
        await openWalkIn();
        await fillAndSubmit();

        await waitFor(() =>
            expect(toast.error).toHaveBeenCalledWith(
                'Gagal mengirim pendaftaran. Periksa koneksi lalu coba lagi.',
                expect.objectContaining({ duration: Infinity }),
            ),
        );
    });

    it('V4, D-662, D-663: 409 membuka dialog pasien mirip; "Tetap buat pasien baru" mengirim ulang dengan penegasan', async () => {
        const post = await submitSimilar('identity');

        expect(similarDialog().textContent).toContain(
            'Data yang diisi mirip dengan pasien yang sudah terdaftar. Pakai data pasien yang ada bila orangnya sama.',
        );
        expect(post()).toMatchObject({
            patient_mode: 'offline',
            name: 'Siti Aminah',
            nik: '1371010101800001',
            birth_date: '1980-05-02',
        });
        expect(post()).not.toHaveProperty('confirm_new_patient');
        expect(toast.error).not.toHaveBeenCalled();

        storeResponse = async () => jsonResponse(BOOKING, 201);
        fireEvent.click(
            within(similarDialog()).getByRole('button', {
                name: 'Tetap buat pasien baru',
            }),
        );
        await waitFor(() => expect(spies.onChanged).toHaveBeenCalledWith(55));
        expect(post()).toMatchObject({ confirm_new_patient: true });
    });

    it('V4, D-665: "Pakai data ini" memilih pasien lama dan mengulang cek identitas', async () => {
        const post = await submitSimilar('identity');
        fireEvent.click(
            within(similarDialog()).getByRole('button', {
                name: /^Pakai data ini/,
            }),
        );

        await waitFor(() =>
            expect(
                document.querySelector('[data-test="similar-patients-dialog"]'),
            ).toBeNull(),
        );
        expect(
            panel().querySelector('[data-test="walk-in-selected-patient"]')!
                .textContent,
        ).toContain('RM-2026-00012');
        expect((submitButton() as HTMLButtonElement).disabled).toBe(true);

        storeResponse = async () => jsonResponse(BOOKING, 201);
        fireEvent.click(
            within(panel()).getByLabelText('Identitas pasien sudah dicek'),
        );
        fireEvent.click(submitButton());
        await waitFor(() => expect(spies.onChanged).toHaveBeenCalledWith(55));
        expect(post()).toMatchObject({
            patient_mode: 'existing',
            patient_id: 7,
        });
    });

    it('V4, D-517: NIK sama → "Kosongkan NIK" mengosongkan isian tanpa mengirim', async () => {
        await submitSimilar('nik');
        const requests = fetchMock.mock.calls.length;
        expect(
            within(similarDialog()).queryByRole('button', {
                name: 'Tetap buat pasien baru',
            }),
        ).toBeNull();
        fireEvent.click(
            within(similarDialog()).getByRole('button', {
                name: 'Kosongkan NIK',
            }),
        );

        expect(
            (
                within(panel()).getByLabelText(
                    'NIK (opsional)',
                ) as HTMLInputElement
            ).value,
        ).toBe('');
        expect(fetchMock.mock.calls.length).toBe(requests);
    });
});

function similarDialog(): HTMLElement {
    return document.querySelector<HTMLElement>(
        '[data-test="similar-patients-dialog"]',
    )!;
}

/** Isi pasien tanpa akun lalu kirim; server menjawab 409. Mengembalikan pembaca body POST terakhir. */
async function submitSimilar(reason: 'nik' | 'identity') {
    storeResponse = async () =>
        jsonResponse(
            {
                message: 'Kemungkinan pasien yang sama.',
                similar_patients: [SITI],
                similar_reason: reason,
            },
            409,
        );
    await openWalkIn();
    fireEvent.pointerDown(
        within(panel()).getByRole('button', { name: 'Pasien baru' }),
        { button: 0, ctrlKey: false },
    );
    fireEvent.click(await screen.findByText('Pasien tanpa akun'));
    const fill = (label: string, value: string) =>
        fireEvent.change(within(panel()).getByLabelText(label), {
            target: { value },
        });
    fill('Nama lengkap', 'Siti Aminah');
    fill('Nomor HP', '081399990000');
    fill('NIK (opsional)', '1371010101800001');
    pickBirthDate(within(panel()).getByLabelText('Tanggal lahir (opsional)'));
    fireEvent.click(
        within(panel()).getByLabelText('Identitas pasien sudah dicek'),
    );
    fireEvent.click(submitButton());
    await waitFor(() => expect(similarDialog()).not.toBeNull());

    return () => {
        const posts = fetchMock.mock.calls.filter(
            ([url, init]) =>
                url === '/staff/walk-in' &&
                (init as RequestInit | undefined)?.method === 'POST',
        );

        return JSON.parse((posts.at(-1)![1] as { body: string }).body);
    };
}
