import { cleanup, fireEvent, render, screen } from '@testing-library/react';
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
import BookingCreate from '@/pages/patient/booking/create';

const mocks = vi.hoisted(() => ({
    isMobile: false,
    setLayoutProps: vi.fn(),
}));

// `useForm` dan `Link` asli dipakai (form hanya menyimpan isian; tidak ada request); router dan Head dipalsukan.
vi.mock('@inertiajs/react', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/react')>()),
    setLayoutProps: mocks.setLayoutProps,
    router: { get: vi.fn(), post: vi.fn(), on: vi.fn(() => () => {}) },
    Head: ({ title }: { title?: string }) => <title>{title}</title>,
}));

vi.mock('@/hooks/use-mobile', () => ({ useIsMobile: () => mocks.isMobile }));

// Polling ringkasan sesi dimatikan: tanpa data baru, kartu memakai props halaman (kontrak polling: use-polling.test).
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

beforeAll(() => {
    stubMatchMedia();
});

beforeEach(() => {
    mocks.isMobile = false;
    mocks.setLayoutProps.mockReset();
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
 * Isi halaman `patient/booking/create` dibuktikan di sini, bukan di Browser [D-402]. Harapan dari domains/04-booking/ui.md §2.1, §3.1, §4.1
 * (dua panel, checklist, alert, mode ubah jadwal), design/04-components/02-cards-alerts-badges.md §3 (varian alert), D-118 butir 1/2/4/7/8,
 * teks D-143. Sesi Senin 10 November 2036 pukul 08.00–12.00 WIB dan 16.00–20.00 WIB (tanggal tetap, bukan hari ini).
 */
const BRANCH = { id: 2, name: 'Cabang Utama', timezone: 'Asia/Jakarta' };
const DOCTOR = {
    id: 3,
    display_name: 'drg. Rina Wijaya',
    remaining_capacity: 5,
};

const SELF = {
    id: 1,
    name: 'Siti Aminah',
    medical_record_number: 'RM-2036-00001',
    relationship_to_account: 'self',
    relationship_label: 'Diri sendiri',
};
const CHILD = {
    id: 2,
    name: 'Dodi Aminah',
    medical_record_number: 'RM-2036-00002',
    relationship_to_account: 'child',
    relationship_label: 'Anak',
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

type PageProps = Parameters<typeof BookingCreate>[0];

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
        familyMembers: [SELF, CHILD],
        defaultPatientId: SELF.id,
        activeAppointments: [],
        bookingRules: { self_cancellation_cutoff_minutes: 60 },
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

function choosePatient(name: string) {
    fireEvent.keyDown(document.querySelector('#patient')!, { key: 'Enter' });
    fireEvent.click(screen.getByRole('option', { name: new RegExp(name) }));
}

describe('patient/booking/create (domains/04-booking/ui.md §2.1, §3.1, D-118)', () => {
    it('domains/04-booking/ui.md §2.1, §3.1, BOOK-01/14 [D-118 butir 1/2/7/8]: judul, dua panel, pasien default, ringkasan, checklist, "Daftar" nonaktif beralasan; memilih sesi mengaktifkannya', () => {
        render(<BookingCreate {...props()} />);

        expect(text('title')).toBe('Daftar ke dokter');
        expect(text('h1')).toBe('Daftar ke dokter');
        expect(document.body.textContent).toContain(
            'Pilih pasien, dokter, dan sesi. Pendaftaran dikirim ke petugas untuk disetujui.',
        );

        const picker = '[data-test="booking-picker"]';
        expect(text(`${picker} h2`)).toBe('Pilih sesi');
        expect(text(`${picker} label[for="branch"]`)).toBe('Cabang');
        expect(text(`${picker} #branch`)).toContain('Cabang Utama');
        expect(
            text(`${picker} [role="radiogroup"][aria-label="Pilih dokter"]`),
        ).toContain('drg. Rina Wijaya');
        expect(
            document.querySelector(
                `${picker} [role="radiogroup"][aria-label="Pilih sesi"]`,
            ),
        ).not.toBeNull();
        expect(text('[data-test="session-card-11"]')).toContain(
            '08.00–12.00 WIB',
        );

        const detail = '[data-test="booking-detail"]';
        expect(text(`${detail} h2`)).toBe('Detail pendaftaran');
        expect(text(`${detail} label[for="patient"]`)).toBe('Pasien');
        expect(text(`${detail} #patient`)).toBe(
            'Siti Aminah (Diri sendiri) · RM-2036-00001',
        );
        expect(byTest('booking-summary').textContent).toContain('Dokter');
        expect(byTest('booking-summary').textContent).toContain(
            'drg. Rina Wijaya',
        );
        expect(byTest('booking-summary').textContent).toContain('Cabang Utama');
        expect(byTest('booking-summary-session').textContent).toBe('—');

        const checklist = byTest('booking-checklist').textContent!;
        expect(checklist).toContain('Sebelum mendaftar');
        expect(checklist).toContain('Pasien: Siti Aminah');
        expect(checklist).toContain(
            'Pendaftaran perlu disetujui petugas. Nomor antrean diberikan setelah disetujui',
        );
        expect(checklist).toContain(
            'Pembatalan paling lambat 60 menit sebelum sesi dimulai',
        );

        expect(byTest('booking-submit').textContent).toBe('Daftar');
        expect(submitDisabled()).toBe(true);
        expect(byTest('booking-submit-reason').textContent).toBe(
            'Pilih sesi dulu',
        );
        // Alasan nonaktif terhubung ke tombol (design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis): pembaca layar mendengar alasannya.
        expect(
            document.getElementById(
                byTest('booking-submit').getAttribute('aria-describedby')!,
            )!.textContent,
        ).toBe('Pilih sesi dulu');
        expect(document.body.textContent).not.toContain('Add to waitlist');

        // Memilih sesi: ringkasan mengikuti panel kiri, alasan hilang, tombol aktif.
        fireEvent.click(byTest('session-card-11'));
        expect(byTest('session-card-11').getAttribute('aria-checked')).toBe(
            'true',
        );
        expect(byTest('booking-summary-session').textContent).toBe(
            'Senin, 10 November 2036 · 08.00–12.00 WIB',
        );
        expect(submitDisabled()).toBe(false);
        expect(
            document.querySelector('[data-test="booking-submit-reason"]'),
        ).toBeNull();
    });

    it('BOOK-19, domains/04-booking/ui.md §2.1, §3.1: memilih anggota keluarga mengganti baris pasien di checklist', () => {
        render(<BookingCreate {...props()} />);

        choosePatient('Dodi Aminah');

        expect(text('#patient')).toBe('Dodi Aminah (Anak) · RM-2036-00002');
        expect(byTest('booking-checklist').textContent).toContain(
            'Pasien: Dodi Aminah',
        );
        expect(byTest('booking-checklist').textContent).not.toContain(
            'Siti Aminah',
        );
    });

    it('BOOK-03, domains/04-booking/ui.md §3.1, §4.1 [D-118 butir 2/4]: pasien terpilih sudah terdaftar → kartu bertanda, alert danger, "Daftar" nonaktif; ganti pasien kembali menghapusnya', () => {
        render(
            <BookingCreate
                {...props({
                    activeAppointments: [
                        {
                            id: 90,
                            patient_id: CHILD.id,
                            appointment_session_id: 11,
                            status: 'pending_approval',
                            status_label: 'Menunggu Persetujuan',
                        },
                    ],
                })}
            />,
        );

        fireEvent.click(byTest('session-card-11'));
        expect(submitDisabled()).toBe(false);

        choosePatient('Dodi Aminah');

        expect(byTest('session-card-11').textContent).toContain(
            'Dodi Aminah sudah terdaftar di sesi ini',
        );
        const alert = document.querySelector(
            '[data-test="booking-detail"] [role="alert"]',
        )!;
        expect(alert.textContent).toBe(
            'Dodi Aminah sudah terdaftar di sesi ini (Menunggu Persetujuan)',
        );
        expect(submitDisabled()).toBe(true);
        expect(byTest('booking-submit-reason').textContent).toBe(
            'Pilih sesi lain atau ganti pasien dulu',
        );

        // Ganti pasien kembali → alert hilang, tombol aktif lagi.
        choosePatient('Siti Aminah');
        expect(
            document.querySelector(
                '[data-test="booking-detail"] [role="alert"]',
            ),
        ).toBeNull();
        expect(byTest('session-card-11').textContent).not.toContain(
            'sudah terdaftar',
        );
        expect(submitDisabled()).toBe(false);
    });

    it('domains/04-booking/ui.md §4.1, design/04-components/02-cards-alerts-badges.md §3: kuota tinggal 1 → alert warning (role status) yang tidak memblokir', () => {
        render(
            <BookingCreate
                {...props({
                    sessions: [
                        session(11, ...MORNING, { remaining_capacity: 1 }),
                    ],
                })}
            />,
        );

        fireEvent.click(byTest('session-card-11'));

        expect(text('[data-test="booking-detail"] [role="status"]')).toBe(
            'Kuota tinggal 1. Segera kirim pendaftaran.',
        );
        expect(
            document.querySelector(
                '[data-test="booking-detail"] [role="alert"]',
            ),
        ).toBeNull();
        expect(submitDisabled()).toBe(false);
    });

    it('domains/04-booking/ui.md §2.1, D-118 butir 1 [D-137]: tombol Kembali di header ≥1024px bertuliskan "Kembali" menuju Beranda; di ponsel tidak ada (gaya outline: warna terhitung di Browser K1) ', () => {
        const desktop = render(<BookingCreate {...props()} />);

        expect(byTest('booking-back').textContent).toBe('Kembali');
        expect(byTest('booking-back').getAttribute('href')).toBe('/dashboard');
        desktop.unmount();

        mocks.isMobile = true;
        render(<BookingCreate {...props()} />);
        expect(document.querySelector('[data-test="booking-back"]')).toBeNull();
    });

    it('domains/04-booking/ui.md §2.1, D-131, D-143 butir 2–6: mode ubah jadwal — judul, breadcrumb, kartu "Jadwal saat ini", pasien terkunci, dokter/cabang terisi, alert info + "Aturan sementara", tombol "Ubah jadwal"', () => {
        render(
            <BookingCreate
                {...props({
                    sessions: [
                        session(11, ...MORNING),
                        session(12, ...EVENING),
                    ],
                    activeAppointments: [
                        {
                            id: 30,
                            patient_id: SELF.id,
                            appointment_session_id: 11,
                            status: 'registered',
                            status_label: 'Terdaftar',
                        },
                    ],
                    rescheduleAppointment: rescheduleAppointment({
                        id: 30,
                        reference_number: 'BK-20361110-0030',
                        patient_id: SELF.id,
                        patient_name: 'Siti Aminah',
                        doctor_id: DOCTOR.id,
                        branch_id: BRANCH.id,
                        starts_at: MORNING[0],
                        ends_at: MORNING[1],
                        reschedule_deadline_at: '2036-11-10T00:00:00.000000Z',
                    }),
                })}
            />,
        );

        expect(text('title')).toBe('Ubah jadwal');
        expect(text('h1')).toBe('Ubah jadwal');
        expect(document.body.textContent).toContain(
            'Pilih sesi baru untuk Siti Aminah. Permintaan dikirim ke petugas untuk disetujui.',
        );
        expect(mocks.setLayoutProps).toHaveBeenCalledWith({
            breadcrumbs: [
                {
                    title: 'Pendaftaran BK-20361110-0030',
                    href: expect.objectContaining({ url: '/appointments/30' }),
                },
                {
                    title: 'Ubah jadwal',
                    href: expect.objectContaining({
                        url: '/booking?reschedule_appointment_id=30',
                    }),
                },
            ],
            backHref: expect.objectContaining({ url: '/appointments/30' }),
        });

        const current = byTest('reschedule-current');
        expect(current.querySelector('h2')!.textContent).toBe(
            'Jadwal saat ini',
        );
        for (const part of [
            'Siti Aminah',
            'drg. Rina Wijaya',
            'Cabang Utama',
            'Senin, 10 November 2036 · 08.00–12.00 WIB',
            'BK-20361110-0030',
        ]) {
            expect(current.textContent).toContain(part);
        }

        expect(byTest('booking-patient-locked').textContent).toBe(
            'Siti Aminah (Diri sendiri) · RM-2036-00001',
        );
        expect(document.querySelector('#patient')).toBeNull();
        expect(text('[data-test="booking-picker"] #branch')).toContain(
            'Cabang Utama',
        );
        expect(
            text(
                '[data-test="booking-picker"] [role="radiogroup"][aria-label="Pilih dokter"] [aria-checked="true"]',
            ),
        ).toContain('drg. Rina Wijaya');
        expect(byTest('session-card-11').textContent).toContain(
            'Siti Aminah sudah terdaftar di sesi ini',
        );

        const notice = byTest('reschedule-notice');
        expect(notice.textContent).toContain(
            'Jadwal lama tetap berlaku sampai jadwal baru disetujui petugas. Bila ditolak, jadwal lama tidak berubah.',
        );
        expect(notice.textContent).toContain(
            'Aturan sementara: ubah jadwal paling lambat 60 menit sebelum sesi lama dimulai, yaitu Senin, 10 November 2036 · 07.00 WIB.',
        );
        expect(notice.getAttribute('role')).toBe('status');

        expect(byTest('booking-checklist').textContent).toContain(
            'Pasien: Siti Aminah',
        );
        expect(byTest('booking-submit').textContent).toBe('Ubah jadwal');
        expect(submitDisabled()).toBe(true);
        expect(byTest('booking-submit-reason').textContent).toBe(
            'Pilih sesi dulu',
        );
        expect(byTest('booking-back').getAttribute('href')).toBe(
            '/appointments/30',
        );
    });
});
