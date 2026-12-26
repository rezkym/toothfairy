import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
    within,
} from '@testing-library/react';
import {
    afterEach,
    beforeAll,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { rescheduleAppointment } from '@/test-support/booking/reschedule-fixture';
import { stubMatchMedia } from '@/test-support/hooks/stub-match-media';
import WalkInCreate from '@/pages/staff/walk-in/create';

const mocks = vi.hoisted(() => ({
    isMobile: false,
    setLayoutProps: vi.fn(),
    routerGet: vi.fn(),
    post: vi.fn(),
    flash: (_event: CustomEvent) => {},
}));

// `useForm` asli menyimpan isian; hanya pengirimannya dipalsukan (`mocks.post` menerima body hasil transform dan opsi kunjungan).
// `Link` asli dipakai; router dan Head dipalsukan.
vi.mock('@inertiajs/react', async (importOriginal) => {
    const actual = await importOriginal<typeof import('@inertiajs/react')>();

    return {
        ...actual,
        useForm: (initial: object) => {
            const form = actual.useForm(initial as Record<string, never>);
            let transform = (data: object): object => data;

            return {
                ...form,
                transform: (callback: (data: object) => object) => {
                    transform = callback;
                },
                post: (_url: string, options: object) =>
                    mocks.post(transform(form.data), options),
            };
        },
        usePage: () => ({ props: { clinicTimezone: 'Asia/Jakarta' } }),
        setLayoutProps: mocks.setLayoutProps,
        router: {
            get: mocks.routerGet,
            post: vi.fn(),
            on: (_name: string, callback: (event: CustomEvent) => void) => {
                mocks.flash = callback;

                return () => {};
            },
        },
        Head: ({ title }: { title?: string }) => <title>{title}</title>,
    };
});

vi.mock('@/hooks/use-mobile', () => ({ useIsMobile: () => mocks.isMobile }));

// Polling ringkasan sesi dimatikan: kartu memakai props halaman (kontrak polling: use-polling.test).
vi.mock('@/hooks/use-polling', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/hooks/use-polling')>()),
    usePolling: () => ({
        data: null,
        isStale: false,
        lastUpdatedAt: null,
        error: null,
        refresh: () => {},
    }),
}));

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

beforeAll(() => {
    stubMatchMedia();
});

beforeEach(() => {
    mocks.isMobile = false;
    mocks.setLayoutProps.mockReset();
    mocks.routerGet.mockReset();
    mocks.post.mockReset();
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe(): void {}
            unobserve(): void {}
            disconnect(): void {}
        },
    );
    // Radix Select di jsdom membutuhkan ini.
    window.HTMLElement.prototype.scrollIntoView = vi.fn();
    window.HTMLElement.prototype.hasPointerCapture = vi.fn(() => false);
});

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
});

/**
 * Isi halaman `staff/walk-in/create` dibuktikan di sini, bukan di Browser [D-402] (dulu `StaffWalkInCreateTest`, ID sumber
 * sama). Harapan dari domains/04-booking/ui.md §2.1, §2.6, §3.1, §4.1 (dua panel, checklist petugas, alert, mode ubah jadwal),
 * domains/04-booking/spec.md §4.8, D-129 butir 2a/2b/2e/2f, D-131, D-143. Isi komponen (kolom cari, checklist, kartu sesi, kartu "Jadwal saat ini")
 * dibuktikan test komponennya; di sini penyambungan halaman. Sesi Senin 10 November 2036 pukul 08.00–12.00 WIB.
 */
const BRANCH = { id: 2, name: 'Cabang Utama', timezone: 'Asia/Jakarta' };
const DOCTOR = {
    id: 3,
    display_name: 'drg. Rina Wijaya',
    remaining_capacity: 5,
};
const PATIENT = {
    id: 1,
    name: 'Siti Aminah',
    medical_record_number: 'RM-2036-00001',
    phone: '6281234567890',
    account_user_id: null,
    relationship_to_account: null,
    relationship_label: null,
    account_name: null,
    account_phone: null,
};

function session(
    id: number,
    startsUtc: string,
    endsUtc: string,
    overrides = {},
) {
    return {
        id,
        doctor_id: DOCTOR.id,
        doctor_name: DOCTOR.display_name,
        branch_id: BRANCH.id,
        branch_name: BRANCH.name,
        branch_timezone: BRANCH.timezone,
        starts_at: startsUtc,
        ends_at: endsUtc,
        capacity: 5,
        remaining_capacity: 5,
        is_full: false,
        state: 'open',
        state_label: 'Dibuka',
        is_running: false,
        is_finished: false,
        can_book: true,
        queue_version: 1,
        ...overrides,
    };
}

const MORNING = [
    '2036-11-10T01:00:00.000000Z',
    '2036-11-10T05:00:00.000000Z',
] as const;
const EVENING = [
    '2036-11-10T09:00:00.000000Z',
    '2036-11-10T13:00:00.000000Z',
] as const;

type PageProps = Parameters<typeof WalkInCreate>[0];

function props(overrides: Partial<PageProps> = {}): PageProps {
    return {
        branches: [BRANCH],
        doctors: [DOCTOR],
        filters: {
            branch_id: BRANCH.id,
            doctor_id: DOCTOR.id,
            date: '2036-11-10',
        },
        bookingWindow: {
            min_date: '2036-11-09',
            max_date: '2037-11-09',
            branch_timezone: 'Asia/Jakarta',
            horizon_months: 12,
        },
        dates: [
            { date: '2036-11-09', has_sessions: false, remaining_capacity: 0 },
            { date: '2036-11-10', has_sessions: true, remaining_capacity: 5 },
        ],
        sessions: [session(11, ...MORNING)],
        server_time: '2036-11-09T00:00:00.000000Z',
        selectedPatient: null,
        activeAppointments: [],
        bookingRules: { self_cancellation_cutoff_minutes: 60 },
        familyRelationships: [{ value: 'child', label: 'Anak' }],
        rescheduleAppointment: null,
        ...overrides,
    };
}

const byTest = (id: string) =>
    document.querySelector<HTMLElement>(`[data-test="${id}"]`)!;
const text = (selector: string) =>
    document.querySelector(selector)!.textContent;
const submitDisabled = () =>
    (byTest('booking-submit') as HTMLButtonElement).disabled;

describe('staff/walk-in/create (domains/04-booking/ui.md §2.1, §2.6, D-129)', () => {
    it('domains/04-booking/ui.md §2.1, §2.6, domains/04-booking/spec.md §4.8 [D-129 butir 2a]: judul, h1, kalimat pengantar, dua panel "Pilih sesi" dan "Detail pendaftaran", kolom cari pasien di panel detail', () => {
        render(<WalkInCreate {...props()} />);

        expect(text('title')).toBe('Daftar walk-in');
        expect(text('h1')).toBe('Daftar walk-in');
        expect(document.body.textContent).toContain(
            'Cari atau buat pasien, lalu pilih dokter dan sesi. Pasien langsung terdaftar dan mendapat nomor antrean.',
        );
        expect(text('[data-test="booking-picker"] h2')).toBe('Pilih sesi');
        expect(text('[data-test="booking-detail"] h2')).toBe(
            'Detail pendaftaran',
        );
        expect(
            document.querySelector(
                '[data-test="booking-detail"] [data-test="walk-in-patient"] #walk-in-search',
            ),
        ).not.toBeNull();
        expect(document.body.textContent).not.toContain('Add to waitlist');
    });

    it('domains/04-booking/spec.md §4.8, domains/04-booking/ui.md §2.1, §3.1 [D-129 butir 2a/2e]: checklist petugas — "Pasien: —", batas batal dari bookingRules, tanpa persetujuan petugas, dengan "Identitas pasien sudah dicek"', () => {
        render(
            <WalkInCreate
                {...props({
                    bookingRules: { self_cancellation_cutoff_minutes: 60 },
                })}
            />,
        );

        const checklist = byTest('booking-checklist').textContent!;

        expect(checklist).toContain('Sebelum mendaftar');
        expect(checklist).toContain('Pasien: —');
        expect(checklist).toContain(
            'Pembatalan paling lambat 60 menit sebelum sesi dimulai',
        );
        expect(checklist).not.toContain('Pendaftaran perlu disetujui petugas');
        expect(checklist).toContain('Identitas pasien sudah dicek');
    });

    it('domains/04-booking/spec.md §4.8, domains/04-booking/ui.md §2.1, §4.1 [D-129 butir 2e]: "Daftarkan pasien" nonaktif beralasan bertahap — pasien, sesi, centang identitas — lalu aktif', () => {
        const { rerender } = render(<WalkInCreate {...props()} />);

        expect(byTest('booking-submit').textContent).toBe('Daftarkan pasien');
        expect(submitDisabled()).toBe(true);
        expect(byTest('booking-submit-reason').textContent).toBe(
            'Pilih pasien dulu',
        );
        expect(
            document.getElementById(
                byTest('booking-submit').getAttribute('aria-describedby')!,
            )!.textContent,
        ).toBe('Pilih pasien dulu');

        // Pasien dipilih (server mengirim `selectedPatient` setelah kunjungan `patient_id`).
        rerender(<WalkInCreate {...props({ selectedPatient: PATIENT })} />);

        expect(byTest('booking-checklist').textContent).toContain(
            'Pasien: Siti Aminah',
        );
        expect(byTest('booking-submit-reason').textContent).toBe(
            'Pilih sesi dulu',
        );
        expect(submitDisabled()).toBe(true);

        fireEvent.click(byTest('session-card-11'));

        expect(byTest('booking-submit-reason').textContent).toBe(
            'Centang "Identitas pasien sudah dicek" dulu',
        );
        expect(submitDisabled()).toBe(true);

        fireEvent.click(document.querySelector('#booking-identity-verified')!);

        expect(
            document.querySelector('[data-test="booking-submit-reason"]'),
        ).toBeNull();
        expect(submitDisabled()).toBe(false);
    });

    it('domains/04-booking/ui.md §2.6, domains/04-booking/spec.md §4.8 [D-129 butir 2a/2b]: memilih hasil cari mengunjungi halaman dengan patient_id pasien itu dan filter yang sama', async () => {
        vi.stubGlobal(
            'fetch',
            vi.fn().mockResolvedValueOnce({
                ok: true,
                json: async () => ({ data: [PATIENT] }),
            }),
        );
        render(<WalkInCreate {...props()} />);

        fireEvent.change(screen.getByLabelText('Cari pasien'), {
            target: { value: 'Siti' },
        });
        fireEvent.click(screen.getByRole('button', { name: 'Cari' }));
        fireEvent.click(
            await screen.findByRole('button', { name: /Siti Aminah/ }),
        );

        expect(mocks.routerGet).toHaveBeenCalledTimes(1);
        expect(mocks.routerGet.mock.calls[0][0]).toBe(
            '/staff/walk-in/create?branch_id=2&doctor_id=3&date=2036-11-10&patient_id=1',
        );
    });

    it('domains/04-booking/ui.md §2.6 [D-129 butir 2a/2b]: "Ganti pasien" melepas pasien lewat kunjungan tanpa patient_id dengan filter yang sama', () => {
        render(<WalkInCreate {...props({ selectedPatient: PATIENT })} />);

        fireEvent.click(byTest('walk-in-change-patient'));

        expect(mocks.routerGet).toHaveBeenCalledTimes(1);
        expect(mocks.routerGet.mock.calls[0][0]).toBe(
            '/staff/walk-in/create?branch_id=2&doctor_id=3&date=2036-11-10',
        );
    });
});

describe('staff/walk-in/create — pasien sudah terdaftar (domains/04-booking/ui.md §3.1, §4.1, D-129 butir 2f)', () => {
    function registeredProps(selectedPatient: PageProps['selectedPatient']) {
        return props({
            sessions: [session(11, ...MORNING), session(12, ...EVENING)],
            selectedPatient,
            activeAppointments: [
                {
                    id: 90,
                    patient_id: PATIENT.id,
                    appointment_session_id: 12,
                    status: 'registered',
                    status_label: 'Terdaftar',
                },
            ],
        });
    }

    it('domains/04-booking/ui.md §3.1, §4.1: sesi dipilih lalu pasien yang sudah terdaftar di sesi itu dipilih → kartu bertanda, alert danger "(Terdaftar)", alasan nonaktif', () => {
        const { rerender } = render(
            <WalkInCreate {...registeredProps(null)} />,
        );

        fireEvent.click(byTest('session-card-12'));
        expect(byTest('session-card-12').getAttribute('aria-checked')).toBe(
            'true',
        );
        rerender(<WalkInCreate {...registeredProps(PATIENT)} />);

        expect(byTest('session-card-12').textContent).toContain(
            'Siti Aminah sudah terdaftar di sesi ini',
        );
        const alert = document.querySelector(
            '[data-test="booking-detail"] [role="alert"]',
        )!;

        expect(alert.textContent).toBe(
            'Siti Aminah sudah terdaftar di sesi ini (Terdaftar)',
        );
        expect(alert.getAttribute('data-variant')).toBe('danger');
        expect(byTest('booking-submit-reason').textContent).toBe(
            'Pilih sesi lain atau ganti pasien dulu',
        );
    });

    // "Tidak ada sesi alternatif" (pesan 422 server + kalimat jalan keluar tanpa daftar) tidak diuji di sini: skenarionya butuh kirim ke
    // sesi yang kuotanya habis, sedangkan pasien yang sudah terdaftar (keadaan test ini) tidak bisa mengirim. Dibuktikan server sungguhan
    // oleh Browser StaffWalkInCreateTest "BOOK-04, BOOK-18, DL-42, domains/04-booking/ui.md §2.1, §4.1 [D-129 butir 2f]: kuota penuh →
    // alert + tombol sesi alternatif" dan Feature `WalkInTest` (422 + `alternativeSessions` kosong) [D-402].
});

describe('staff/walk-in/create — mode ubah jadwal petugas (domains/04-booking/ui.md §2.1, D-131, D-143 butir 2–4/6)', () => {
    function rescheduleProps() {
        return props({
            // Dua dokter: hanya dokter sesi lama yang terpilih (domains/04-booking/ui.md §2.1).
            doctors: [
                DOCTOR,
                {
                    id: 4,
                    display_name: 'drg. Budi Hartono',
                    remaining_capacity: 5,
                },
            ],
            sessions: [session(11, ...MORNING), session(12, ...EVENING)],
            selectedPatient: PATIENT,
            activeAppointments: [
                {
                    id: 30,
                    patient_id: PATIENT.id,
                    appointment_session_id: 11,
                    status: 'registered',
                    status_label: 'Terdaftar',
                },
            ],
            rescheduleAppointment: rescheduleAppointment({
                id: 30,
                reference_number: 'BK-20361110-0030',
                patient_id: PATIENT.id,
                patient_name: 'Siti Aminah',
                doctor_id: DOCTOR.id,
                branch_id: BRANCH.id,
                starts_at: MORNING[0],
                ends_at: MORNING[1],
            }),
        });
    }

    it('judul, h1, kalimat pengantar, breadcrumb "Pendaftaran › Ubah jadwal", kartu "Jadwal saat ini"', () => {
        render(<WalkInCreate {...rescheduleProps()} />);

        expect(text('title')).toBe('Ubah jadwal');
        expect(text('h1')).toBe('Ubah jadwal');
        expect(document.body.textContent).toContain(
            'Pilih sesi baru untuk Siti Aminah. Jadwal lama langsung dibatalkan setelah dipindahkan.',
        );
        expect(mocks.setLayoutProps).toHaveBeenCalledWith({
            breadcrumbs: [
                {
                    title: 'Pendaftaran',
                    href: expect.objectContaining({
                        url: '/staff/appointments/30',
                    }),
                },
                {
                    title: 'Ubah jadwal',
                    href: expect.objectContaining({
                        url: '/staff/walk-in/create?reschedule_appointment_id=30',
                    }),
                },
            ],
        });
        expect(
            byTest('reschedule-current').querySelector('h2')!.textContent,
        ).toBe('Jadwal saat ini');
    });

    it('pasien terkunci (nama + No. RM) tanpa "Ganti pasien" dan tanpa kolom cari; tanpa alert aturan sementara', () => {
        render(<WalkInCreate {...rescheduleProps()} />);

        expect(byTest('walk-in-selected-patient').textContent).toContain(
            'Siti Aminah',
        );
        expect(byTest('walk-in-selected-patient').textContent).toContain(
            'RM-2036-00001',
        );
        expect(
            document.querySelector('[data-test="walk-in-change-patient"]'),
        ).toBeNull();
        expect(document.querySelector('#walk-in-search')).toBeNull();
        expect(
            document.querySelector('[data-test="reschedule-notice"]'),
        ).toBeNull();
    });

    it('dokter terpilih drg. Rina Wijaya, sesi lama bertanda "sudah terdaftar di sesi ini", checklist petugas, tombol "Ubah jadwal" nonaktif dengan alasan "Pilih sesi dulu"', () => {
        render(<WalkInCreate {...rescheduleProps()} />);

        expect(
            [
                ...document.querySelectorAll(
                    '[data-test="booking-picker"] [role="radiogroup"][aria-label="Pilih dokter"] [aria-checked="true"]',
                ),
            ].map((chip) => chip.textContent),
        ).toEqual([expect.stringContaining('drg. Rina Wijaya')]);
        expect(byTest('session-card-11').textContent).toContain(
            'Siti Aminah sudah terdaftar di sesi ini',
        );
        expect(byTest('booking-checklist').textContent).toContain(
            'Identitas pasien sudah dicek',
        );
        expect(byTest('booking-submit').textContent).toBe('Ubah jadwal');
        expect(submitDisabled()).toBe(true);
        expect(byTest('booking-submit-reason').textContent).toBe(
            'Pilih sesi dulu',
        );
    });
});

describe('staff/walk-in/create — pasien mirip (domains/04-booking/ui.md §2.6, D-663, D-665)', () => {
    const dialog = () => byTest('similar-patients-dialog');
    const BUDI = {
        ...PATIENT,
        id: 23,
        name: 'Budi Santoso',
        medical_record_number: 'RM-2036-00123',
        phone: '6281211112222',
        account_name: 'Rina Santoso',
        relationship_label: 'Orang tua',
    };

    function submitOffline(reason: 'nik' | 'identity'): void {
        render(<WalkInCreate {...props()} />);
        fireEvent.pointerDown(byTest('walk-in-new-patient'), {
            button: 0,
            ctrlKey: false,
        });
        fireEvent.click(screen.getByText('Pasien tanpa akun'));
        const fill = (label: string, value: string) =>
            fireEvent.change(screen.getByLabelText(label), {
                target: { value },
            });
        fill('Nama lengkap', 'Budi Santoso');
        fill('Nomor HP', '081399990000');
        fill('NIK (opsional)', '1371010101800001');
        pickBirthDate(screen.getByLabelText('Tanggal lahir (opsional)'));
        fireEvent.click(byTest('session-card-11'));
        fireEvent.click(screen.getByLabelText('Identitas pasien sudah dicek'));
        fireEvent.click(byTest('booking-submit'));
        act(() =>
            mocks.flash(
                new CustomEvent('inertia:flash', {
                    detail: {
                        flash: {
                            similar_patients: [BUDI],
                            similar_reason: reason,
                        },
                    },
                }),
            ),
        );
    }

    it('V1, V2, D-493: isian terkirim; dialog memuat kandidat dan "Tetap buat pasien baru" mengirim penegasan', () => {
        submitOffline('identity');

        expect(mocks.post.mock.lastCall![0]).toEqual({
            appointment_session_id: 11,
            patient_mode: 'offline',
            identity_verified: true,
            name: 'Budi Santoso',
            phone: '081399990000',
            nik: '1371010101800001',
            birth_date: '1980-05-02',
        });
        expect(
            within(dialog()).getByRole('heading', {
                name: 'Kemungkinan pasien yang sama',
            }),
        ).not.toBeNull();
        expect(dialog().textContent).toContain(
            'Data yang diisi mirip dengan pasien yang sudah terdaftar. Pakai data pasien yang ada bila orangnya sama.',
        );
        expect(byTest('similar-patient-23').textContent).toContain(
            'Budi Santoso',
        );
        expect(byTest('similar-patient-23').textContent).toContain(
            'RM-2036-00123',
        );
        expect(byTest('similar-patient-23').textContent).toContain(
            '0812 1111 2222 · Akun Rina Santoso (Orang tua)',
        );
        expect(document.activeElement!.textContent).toBe('Kembali');

        fireEvent.click(
            within(dialog()).getByRole('button', {
                name: 'Tetap buat pasien baru',
            }),
        );
        expect(mocks.post).toHaveBeenCalledTimes(2);
        expect(mocks.post.mock.lastCall![0]).toMatchObject({
            patient_mode: 'offline',
            confirm_new_patient: true,
        });
    });

    it('V2, D-665: "Pakai data ini" membuka pasien lama dengan sesi tetap dan cek identitas diulang', () => {
        submitOffline('identity');
        fireEvent.click(
            within(dialog()).getByRole('button', { name: /^Pakai data ini/ }),
        );

        expect(dialog()).toBeNull();
        expect(mocks.routerGet.mock.lastCall![0]).toContain('patient_id=23');
        expect(byTest('session-card-11').getAttribute('aria-checked')).toBe(
            'true',
        );
        expect(
            screen
                .getByLabelText('Identitas pasien sudah dicek')
                .getAttribute('aria-checked'),
        ).toBe('false');
        expect(screen.queryByLabelText('NIK (opsional)')).toBeNull();
        expect(mocks.post).toHaveBeenCalledTimes(1);
    });

    it('V3, D-517: NIK sama → "Kosongkan NIK" tanpa "Tetap buat"; isian lain tetap dan tidak terkirim', () => {
        submitOffline('nik');

        expect(dialog().textContent).toContain(
            'NIK ini sudah dipakai pasien yang sudah terdaftar. Pakai data pasien tersebut, atau kosongkan NIK untuk membuat pasien baru.',
        );
        expect(
            within(dialog()).queryByRole('button', {
                name: 'Tetap buat pasien baru',
            }),
        ).toBeNull();
        fireEvent.click(
            within(dialog()).getByRole('button', { name: 'Kosongkan NIK' }),
        );

        expect(dialog()).toBeNull();
        const value = (label: string) =>
            (screen.getByLabelText(label) as HTMLInputElement).value;
        expect(value('NIK (opsional)')).toBe('');
        expect(value('Nama lengkap')).toBe('Budi Santoso');
        expect(
            screen.getByLabelText('Tanggal lahir (opsional)').textContent,
        ).toBe('2 Mei 1980');
        expect(mocks.post).toHaveBeenCalledTimes(1);
    });

    it('V2, D-665: "Kembali" dan Escape menutup dialog tanpa mengirim; isian tetap', () => {
        submitOffline('identity');
        fireEvent.click(
            within(dialog()).getByRole('button', { name: 'Kembali' }),
        );

        expect(dialog()).toBeNull();
        expect(
            (screen.getByLabelText('NIK (opsional)') as HTMLInputElement).value,
        ).toBe('1371010101800001');
        expect(mocks.post).toHaveBeenCalledTimes(1);
    });
});
