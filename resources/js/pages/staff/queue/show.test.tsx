import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
    within,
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

import type {
    QueueAppointment,
    QueueSession,
    QueueSessionDelay,
    QueueSessionOption,
} from '@/components/queue/queue-options';
import QueueShow from '@/pages/staff/queue/show';

vi.mock('@inertiajs/react', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/react')>()),
    router: {
        get: vi.fn(),
        post: vi.fn(),
        put: mocks.put,
        delete: mocks.destroy,
        on: (_name: string, callback: (event: Event) => void) => {
            mocks.flash = callback;

            return () => {
                mocks.flash = null;
            };
        },
    },
    usePage: () => ({
        url: '/staff/queue',
        props: { clinicTimezone: 'Asia/Jakarta' },
    }),
    Head: ({ title }: { title?: string }) => <title>{title}</title>,
    Link: ({
        href,
        children,
        ...props
    }: {
        href: string | { url: string };
        children: ReactNode;
    }) => (
        <a href={typeof href === 'string' ? href : href.url} {...props}>
            {children}
        </a>
    ),
}));

// Polling dimatikan: tanpa data baru, halaman memakai props (kontrak polling: use-polling.test, `newerQueueData`). Test jadwal mundur mengisi
// `mocks.polled` untuk meniru respons polling yang lebih baru.
const mocks = vi.hoisted(() => ({
    polled: null as unknown,
    put: vi.fn(),
    destroy: vi.fn(),
    flash: null as ((event: Event) => void) | null,
}));

vi.mock('@/hooks/use-polling', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/hooks/use-polling')>()),
    usePolling: () => ({
        data: mocks.polled,
        isStale: false,
        lastUpdatedAt: null,
        error: null,
        refresh: () => {},
    }),
}));

beforeEach(() => {
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe(): void {}
            unobserve(): void {}
            disconnect(): void {}
        },
    );
    window.HTMLElement.prototype.scrollIntoView = vi.fn();
    window.HTMLElement.prototype.hasPointerCapture = vi.fn(() => false);
});

afterEach(() => {
    cleanup();
    mocks.polled = null;
    vi.unstubAllGlobals();
});

// Isi halaman `staff/queue/show` dibuktikan di sini, bukan di Browser [D-402] (dulu `StaffQueueShowTest`, ID sumber sama).
// Harapan dari domains/05-queue/ui.md §2 (tabel antrean) dan §3, design/04-components/02-cards-alerts-badges.md §5 (kartu angka), design/05-ux-writing.md §15.1 (jam zona cabang), PRD QUEUE-01,
// D-148, D-149 butir 3/4/6. Isi tiap baris (nomor, No. RM, badge, waktu, aksi) dibuktikan `queue-table.test.tsx`; di sini
// penyambungan halaman. Sesi Senin 10 November 2036 pukul 08.00–11.00 WIB (tanggal tetap, bukan hari ini).
const NO_ACTIONS = {
    check_in: false,
    call: false,
    complete: false,
    mark_no_show: false,
    restore: false,
};

const ANOTHER_IN_SERVICE =
    'Pasien nomor 1 masih diperiksa. Selesaikan pemeriksaan itu sebelum memanggil pasien berikutnya.';

const SESSION: QueueSession = {
    id: 5,
    doctor_name: 'drg. Rina Wijaya',
    branch_name: 'Cabang Utama',
    branch_timezone: 'Asia/Jakarta',
    starts_at: '2036-11-10T01:00:00.000000Z',
    ends_at: '2036-11-10T04:00:00.000000Z',
    state: 'open',
    state_label: 'Dibuka',
    queue_version: 1,
    now_serving_number: 1,
    delay: null,
    can_manage_delay: false,
    delay_blocked_reason: null,
    past_hours_unserved_count: null,
};

function appointment(
    id: number,
    status: string,
    statusLabel: string,
    name: string,
    actions: Partial<QueueAppointment['actions']> = {},
): QueueAppointment {
    return {
        id,
        queue_number: id,
        sort_order: id,
        patient_name: name,
        medical_record_number: `RM-2036-0000${id}`,
        status,
        status_label: statusLabel,
        approved_at: null,
        checked_in_at: null,
        visit_url: null,
        actions: { ...NO_ACTIONS, ...actions },
    };
}

const ROWS = [
    appointment(1, 'in_service', 'Sedang Diperiksa', 'Cici Rahma', {
        complete: true,
    }),
    appointment(2, 'waiting', 'Menunggu', 'Budi Santoso'),
    appointment(3, 'registered', 'Terdaftar', 'Ani Lestari', {
        check_in: true,
        mark_no_show: true,
    }),
    appointment(4, 'late', 'Terlambat', 'Dodi Pratama', {
        check_in: true,
        mark_no_show: true,
        restore: true,
    }),
    appointment(5, 'completed', 'Selesai', 'Eka Putri'),
];

type PageProps = Parameters<typeof QueueShow>[0];

function props(overrides: Partial<PageProps> = {}): PageProps {
    return {
        session: SESSION,
        sessions: [] as QueueSessionOption[],
        counts: { registered: 1, waiting: 1, late: 1, completed: 1 },
        appointments: ROWS,
        call_next: { enabled: false, reason: ANOTHER_IN_SERVICE },
        reorder: { enabled: false, appointment_ids: [] },
        delayForm: null,
        filters: { session_id: SESSION.id },
        ...overrides,
    };
}

const byTest = (testId: string) =>
    document.querySelector(`[data-test="${testId}"]`);

describe('staff/queue/show — isi halaman (QUEUE-01, D-148, D-149)', () => {
    it('QUEUE-01, domains/05-queue/ui.md §2 [D-148, D-149]: judul Antrean dan h1 Antrean', () => {
        render(<QueueShow {...props()} />);

        expect(document.querySelector('title')?.textContent).toBe('Antrean');
        expect(document.querySelector('h1')?.textContent).toBe('Antrean');
    });

    it('QUEUE-01, D-149: header sesi menyebut dokter · cabang dan tanggal panjang · rentang jam zona cabang', () => {
        render(<QueueShow {...props()} />);

        expect(byTest('queue-header')?.textContent).toContain(
            'drg. Rina Wijaya · Cabang Utama',
        );
        expect(byTest('queue-session-meta')?.textContent).toBe(
            'Senin, 10 November 2036 · 08.00–11.00 WIB',
        );
    });

    it('QUEUE-01, QUEUE-03, D-149: "Sedang dilayani" menampilkan nomor yang dilayani', () => {
        render(<QueueShow {...props()} />);

        expect(byTest('now-serving')?.textContent).toContain('Sedang dilayani');
        expect(byTest('now-serving-value')?.textContent).toBe('1');
    });

    it('domains/05-queue/ui.md §2, design/04-components/02-cards-alerts-badges.md §5: empat kartu angka berurutan Terdaftar, Menunggu, Terlambat, Selesai dengan nilainya', () => {
        render(
            <QueueShow
                {...props({
                    counts: {
                        registered: 4,
                        waiting: 3,
                        late: 2,
                        completed: 1,
                    },
                })}
            />,
        );

        expect(
            ['registered', 'waiting', 'late', 'completed'].map((key) => [
                byTest(`queue-count-${key}`)?.querySelector('p')?.textContent,
                byTest(`queue-count-${key}-value`)?.textContent,
            ]),
        ).toEqual([
            ['Terdaftar', '4'],
            ['Menunggu', '3'],
            ['Terlambat', '2'],
            ['Selesai', '1'],
        ]);
        expect(
            [...document.querySelectorAll('[data-test^="queue-count-"]')]
                .filter(
                    (card) =>
                        !card.getAttribute('data-test')?.endsWith('-value'),
                )
                .map((card) => card.getAttribute('data-test')),
        ).toEqual([
            'queue-count-registered',
            'queue-count-waiting',
            'queue-count-late',
            'queue-count-completed',
        ]);
    });

    it('domains/05-queue/ui.md §2, D-148: baris tabel berurutan sesuai urutan dari server', () => {
        render(<QueueShow {...props()} />);

        expect(
            [
                ...document.querySelectorAll(
                    '[data-test="queue-table"] tbody tr',
                ),
            ].map((row) => row.getAttribute('data-test')),
        ).toEqual([
            'queue-row-1',
            'queue-row-2',
            'queue-row-3',
            'queue-row-4',
            'queue-row-5',
        ]);
    });

    it('QUEUE-04, DL-36, D-149: "Panggil berikutnya" nonaktif, alasan dari server terlihat dan terhubung lewat aria-describedby', () => {
        render(<QueueShow {...props()} />);

        const button = byTest('queue-call-next') as HTMLButtonElement;

        expect(button.textContent).toBe('Panggil berikutnya');
        expect(button.disabled).toBe(true);
        expect(byTest('queue-call-next-reason')?.textContent).toBe(
            ANOTHER_IN_SERVICE,
        );
        expect(button.getAttribute('aria-describedby')).toBe(
            'queue-call-next-reason',
        );
        expect(document.getElementById('queue-call-next-reason')).toBe(
            byTest('queue-call-next-reason'),
        );
    });

    it('design/04-components/01-buttons-forms.md §1: satu tombol utama per layar — hanya "Panggil berikutnya"; aksi baris bukan utama', () => {
        render(<QueueShow {...props()} />);

        expect(
            [
                ...document.querySelectorAll('button[data-variant="default"]'),
            ].map((button) => button.textContent),
        ).toEqual(['Panggil berikutnya']);
    });

    it('D-148, D-149 butir 4: pemilih sesi tidak ada bila hanya satu sesi', () => {
        render(<QueueShow {...props()} />);

        expect(byTest('queue-session-picker')).toBeNull();
    });
});

describe('staff/queue/show — tanpa sesi hari ini (D-148, D-149 butir 3, D-273, D-285)', () => {
    function renderWithoutSession() {
        return render(
            <QueueShow
                {...props({
                    session: null,
                    counts: {
                        registered: 0,
                        waiting: 0,
                        late: 0,
                        completed: 0,
                    },
                    appointments: [],
                    call_next: { enabled: false, reason: null },
                    filters: { session_id: null },
                })}
            />,
        );
    }

    it('h1 Antrean, kartu angka bernilai 0, tanpa "Sedang dilayani", "Panggil berikutnya", dan pemilih sesi', () => {
        renderWithoutSession();

        expect(document.querySelector('h1')?.textContent).toBe('Antrean');
        expect(byTest('queue-count-registered-value')?.textContent).toBe('0');
        expect(byTest('queue-count-completed-value')?.textContent).toBe('0');
        expect(byTest('now-serving')).toBeNull();
        expect(byTest('queue-call-next')).toBeNull();
        expect(byTest('queue-session-picker')).toBeNull();
    });

    it('kalimat "Tidak ada sesi hari ini." tampil di satu baris isi tabel antrean yang tetap dirender, tanpa tautan', () => {
        renderWithoutSession();

        const sentence = byTest('queue-no-session');

        expect(sentence?.textContent).toBe('Tidak ada sesi hari ini.');
        expect(
            sentence?.closest('[data-test="queue-table"] tbody tr'),
        ).not.toBeNull();
        expect(sentence?.querySelector('a')).toBeNull();
    });
});

// Jadwal mundur di halaman antrean: domains/05-queue/ui.md §2 dan §4, domains/05-queue/backend.md §5 (`delay`, `can_manage_delay`, `delay_blocked_reason`, `delayForm`),
// D-715 (05-queue/spec.md §7: letak tombol, baris tanda, fokus), D-542 (keterangan "Belum ada pasien di sesi ini."), design/04-components/01-buttons-forms.md §1
// (satu tombol utama), design/06-accessibility.md §Fokus keyboard dan §Nama aksesibel, field, dan perubahan dinamis (polling tidak memindah fokus).
const DELAY: QueueSessionDelay = {
    minutes: 40,
    reason: 'doctor_late',
    reason_label: 'Dokter terlambat datang',
    note: null,
    set_by_name: 'Rina Petugas',
    set_at: '2036-11-10T02:40:00.000000Z',
};
const DELAY_FORM = { max_minutes: 180, has_following_sessions: true };
const NO_PATIENTS = 'Belum ada pasien di sesi ini.';

function managed(overrides: Partial<QueueSession> = {}): Partial<PageProps> {
    return {
        session: { ...SESSION, can_manage_delay: true, ...overrides },
        delayForm: DELAY_FORM,
    };
}

describe('staff/queue/show — tombol Jadwal mundur (D-715)', () => {
    it('tampil bila boleh mengelola dan belum ada tanda: outline, tinggi h-11 md:h-10, nama "Jadwal mundur"', () => {
        render(<QueueShow {...props(managed())} />);

        const button = byTest('queue-delay-open') as HTMLButtonElement;

        expect(button.textContent).toBe('Jadwal mundur');
        expect(button.getAttribute('data-variant')).toBe('outline');
        expect(button.className).toContain('h-11');
        expect(button.className).toContain('md:h-10');
        expect(button.disabled).toBe(false);
        expect(byTest('queue-delay-bar')).toBeNull();
    });

    it('tidak tampil tanpa hak mengelola', () => {
        render(<QueueShow {...props()} />);

        expect(byTest('queue-delay-open')).toBeNull();
        expect(byTest('queue-delay-bar')).toBeNull();
    });

    it('"Panggil berikutnya" tetap satu-satunya tombol utama', () => {
        render(<QueueShow {...props(managed())} />);

        expect(
            [
                ...document.querySelectorAll('button[data-variant="default"]'),
            ].map((button) => button.textContent),
        ).toEqual(['Panggil berikutnya']);
    });

    it('nonaktif bila server memberi alasan; alasan tampil di ruang keterangan di bawah keterangan "Panggil berikutnya" dan tertaut lewat aria-describedby', () => {
        render(
            <QueueShow
                {...props(managed({ delay_blocked_reason: NO_PATIENTS }))}
            />,
        );

        const button = byTest('queue-delay-open') as HTMLButtonElement;
        const reason = byTest('queue-delay-blocked-reason');

        expect(button.disabled).toBe(true);
        expect(reason?.textContent).toBe(NO_PATIENTS);
        expect(button.getAttribute('aria-describedby')).toBe(
            'queue-delay-blocked-reason',
        );
        expect(document.getElementById('queue-delay-blocked-reason')).toBe(
            reason,
        );
        // Satu ruang keterangan untuk keduanya: "Panggil berikutnya" lalu jadwal mundur.
        expect(reason?.parentElement).toBe(
            byTest('queue-call-next-reason')?.parentElement,
        );
        expect(
            (
                byTest('queue-call-next-reason') as Element
            ).compareDocumentPosition(reason as Node) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
    });

    it('ruang keterangan setinggi tiga baris, ukuran slot alasan "Panggil berikutnya" yang sudah ada (D-158), supaya tabel tidak bergeser saat polling', () => {
        render(
            <QueueShow
                {...props(managed({ delay_blocked_reason: NO_PATIENTS }))}
            />,
        );

        expect(
            byTest('queue-delay-blocked-reason')?.parentElement?.className,
        ).toContain('min-h-[3lh]');
    });

    it('ponsel: bertumpuk selebar wadah dengan "Panggil berikutnya" di atas (flex-col-reverse); mulai 768px satu baris dengan "Jadwal mundur" di kiri; urutan kode "Jadwal mundur" dulu', () => {
        render(<QueueShow {...props(managed())} />);

        const delay = byTest('queue-delay-open') as HTMLElement;
        const callNext = byTest('queue-call-next') as HTMLElement;

        expect(delay.parentElement).toBe(callNext.parentElement);
        expect(delay.nextElementSibling).toBe(callNext);
        expect(callNext.parentElement?.className).toContain('flex-col-reverse');
        expect(callNext.parentElement?.className).toContain('md:flex-row');
        expect(callNext.className).toContain('w-full');
        expect(callNext.className).toContain('md:w-auto');
        expect(delay.className).toContain('w-full');
        expect(delay.className).toContain('md:w-auto');
    });

    it('tanpa tombol "Jadwal mundur", "Panggil berikutnya" tetap tampil penuh lebar di ponsel seperti sebelumnya', () => {
        render(<QueueShow {...props()} />);

        const callNext = byTest('queue-call-next') as HTMLElement;

        expect(callNext.parentElement?.children).toHaveLength(1);
        expect(callNext.className).toContain('w-full');
        expect(callNext.className).toContain('md:w-auto');
        expect(callNext.className).not.toContain('flex-1');
        expect(callNext.parentElement?.className).toContain('w-full');
    });

    it('tanpa alasan dari server tombol aktif dan tidak ada keterangan jadwal mundur', () => {
        render(<QueueShow {...props(managed())} />);

        expect(
            (byTest('queue-delay-open') as HTMLButtonElement).hasAttribute(
                'aria-describedby',
            ),
        ).toBe(false);
        expect(byTest('queue-delay-blocked-reason')).toBeNull();
    });

    it('tidak tampil tanpa sesi terpilih', () => {
        render(
            <QueueShow
                {...props({
                    session: null,
                    appointments: [],
                    filters: { session_id: null },
                })}
            />,
        );

        expect(byTest('queue-delay-open')).toBeNull();
        expect(byTest('queue-delay-bar')).toBeNull();
    });
});

describe('staff/queue/show — baris tanda (D-715)', () => {
    it('tanda aktif: baris tanda tepat di bawah header dan di atas kartu angka; tombol "Jadwal mundur" diganti "Ubah" dan "Hapus"', () => {
        render(<QueueShow {...props(managed({ delay: DELAY }))} />);

        const bar = byTest('queue-delay-bar') as HTMLElement;
        const header = byTest('queue-header') as HTMLElement;
        const counts = byTest('queue-count-registered') as HTMLElement;

        expect(byTest('queue-delay-open')).toBeNull();
        expect(byTest('queue-delay-edit')).not.toBeNull();
        expect(byTest('queue-delay-remove')).not.toBeNull();
        expect(
            header.compareDocumentPosition(bar) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        expect(
            bar.compareDocumentPosition(counts) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        expect(byTest('queue-delay-badge')?.textContent).toBe(
            'Jadwal mundur sekitar 40 menit',
        );
        expect(byTest('queue-delay-set-by')?.textContent).toBe(
            'Dipasang Rina Petugas, 09.40 WIB',
        );
    });

    it('baris tanda di atas pemilih sesi bila sesi lebih dari satu', () => {
        render(
            <QueueShow
                {...props({
                    ...managed({ delay: DELAY }),
                    sessions: [
                        { ...SESSION, is_running: true },
                        { ...SESSION, id: 6, is_running: false },
                    ],
                })}
            />,
        );

        expect(
            (byTest('queue-delay-bar') as Element).compareDocumentPosition(
                byTest('queue-session-picker') as Node,
            ) & Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
    });

    it('tanpa hak mengelola: baris tanda tampil hanya-baca, tanpa "Ubah" dan "Hapus"', () => {
        render(
            <QueueShow {...props({ session: { ...SESSION, delay: DELAY } })} />,
        );

        expect(byTest('queue-delay-bar')).not.toBeNull();
        expect(byTest('queue-delay-edit')).toBeNull();
        expect(byTest('queue-delay-remove')).toBeNull();
    });

    it('polling membawa tanda dari pengguna lain: baris tanda muncul tanpa muat ulang dan tombol "Jadwal mundur" hilang', () => {
        const view = render(<QueueShow {...props(managed())} />);

        expect(byTest('queue-delay-bar')).toBeNull();

        mocks.polled = {
            session: {
                ...SESSION,
                queue_version: 2,
                can_manage_delay: true,
                delay: DELAY,
            },
            counts: { registered: 1, waiting: 1, late: 1, completed: 1 },
            appointments: ROWS,
            call_next: { enabled: false, reason: ANOTHER_IN_SERVICE },
            reorder: { enabled: false, appointment_ids: [] },
        };
        view.rerender(<QueueShow {...props(managed())} />);

        expect(byTest('queue-delay-bar')).not.toBeNull();
        expect(byTest('queue-delay-open')).toBeNull();
    });

    it('polling tanpa tanda (dihapus pengguna lain): baris tanda hilang tanpa tempat kosong dan tombol kembali', () => {
        const view = render(
            <QueueShow {...props(managed({ delay: DELAY }))} />,
        );

        expect(byTest('queue-delay-bar')).not.toBeNull();

        mocks.polled = {
            session: {
                ...SESSION,
                queue_version: 2,
                can_manage_delay: true,
                delay: null,
            },
            counts: { registered: 1, waiting: 1, late: 1, completed: 1 },
            appointments: ROWS,
            call_next: { enabled: false, reason: ANOTHER_IN_SERVICE },
            reorder: { enabled: false, appointment_ids: [] },
        };
        view.rerender(<QueueShow {...props(managed({ delay: DELAY }))} />);

        expect(byTest('queue-delay-bar')).toBeNull();
        expect(byTest('queue-delay-open')).not.toBeNull();
    });
});

describe('staff/queue/show — dialog jadwal mundur (D-715)', () => {
    it('"Jadwal mundur" membuka dialog pasang dengan isian kosong; "Kembali" menutup dan fokus kembali ke tombol pemicu', async () => {
        render(<QueueShow {...props(managed())} />);

        const trigger = byTest('queue-delay-open') as HTMLElement;

        trigger.focus();
        fireEvent.click(trigger);

        expect(screen.getByText('Pasang jadwal mundur')).not.toBeNull();
        expect(
            (screen.getByLabelText('Mundur (menit)') as HTMLInputElement).value,
        ).toBe('');

        fireEvent.click(screen.getByRole('button', { name: 'Kembali' }));

        await vi.waitFor(() => expect(document.activeElement).toBe(trigger));
    });

    it('"Ubah" membuka dialog dengan isian dari tanda; polling tidak mengganti isian yang sedang dibuka', () => {
        const view = render(
            <QueueShow {...props(managed({ delay: DELAY }))} />,
        );

        fireEvent.click(byTest('queue-delay-edit') as HTMLElement);

        const input = screen.getByLabelText(
            'Mundur (menit)',
        ) as HTMLInputElement;

        expect(screen.getByText('Ubah jadwal mundur')).not.toBeNull();
        expect(input.value).toBe('40');

        fireEvent.change(input, { target: { value: '55' } });
        mocks.polled = {
            session: {
                ...SESSION,
                queue_version: 2,
                can_manage_delay: true,
                delay: { ...DELAY, minutes: 90 },
            },
            counts: { registered: 1, waiting: 1, late: 1, completed: 1 },
            appointments: ROWS,
            call_next: { enabled: false, reason: ANOTHER_IN_SERVICE },
            reorder: { enabled: false, appointment_ids: [] },
        };
        view.rerender(<QueueShow {...props(managed({ delay: DELAY }))} />);

        expect(
            (screen.getByLabelText('Mundur (menit)') as HTMLInputElement).value,
        ).toBe('55');
    });

    it('"Hapus" membuka dialog konfirmasi hapus; "Kembali" menutup dan fokus kembali ke "Hapus"', async () => {
        render(<QueueShow {...props(managed({ delay: DELAY }))} />);

        const trigger = byTest('queue-delay-remove') as HTMLElement;

        trigger.focus();
        fireEvent.click(trigger);

        expect(screen.getByText('Hapus jadwal mundur?')).not.toBeNull();

        fireEvent.click(screen.getByRole('button', { name: 'Kembali' }));

        await vi.waitFor(() => expect(document.activeElement).toBe(trigger));
    });
});

// Hak mengelola ikut polling, tetapi `delayForm` hanya ikut halaman (domains/05-queue/backend.md §5): tombol yang butuh `delayForm` tidak boleh tampil
// bila `delayForm` kosong, supaya menekannya tidak berakhir tanpa hasil (05-code-style.md §6: tanpa kegagalan diam-diam). "Hapus" tidak butuh `delayForm`.
describe('staff/queue/show — hak mengelola datang dari polling, delayForm hanya dari halaman (D-715)', () => {
    function polledWith(overrides: Partial<QueueSession>) {
        mocks.polled = {
            session: { ...SESSION, queue_version: 2, ...overrides },
            counts: { registered: 1, waiting: 1, late: 1, completed: 1 },
            appointments: ROWS,
            call_next: { enabled: false, reason: ANOTHER_IN_SERVICE },
            reorder: { enabled: false, appointment_ids: [] },
        };
    }

    it('hak baru muncul lewat polling saat delayForm kosong: tombol "Jadwal mundur" tidak tampil', () => {
        const view = render(<QueueShow {...props()} />);

        expect(byTest('queue-delay-open')).toBeNull();

        polledWith({ can_manage_delay: true });
        view.rerender(<QueueShow {...props()} />);

        expect(byTest('queue-delay-open')).toBeNull();
    });

    it('tanda aktif, boleh mengelola, delayForm kosong: "Hapus" tampil, "Ubah" tidak', () => {
        render(
            <QueueShow
                {...props({
                    session: {
                        ...SESSION,
                        can_manage_delay: true,
                        delay: DELAY,
                    },
                })}
            />,
        );

        expect(byTest('queue-delay-remove')).not.toBeNull();
        expect(byTest('queue-delay-edit')).toBeNull();
    });
});

// Fokus sesudah dialog jadwal mundur menutup karena sukses (design/06-accessibility.md §Fokus keyboard; D-715, 05-queue/ui.md §3): pasang atau ubah → "Ubah";
// hapus → "Jadwal mundur"; bila tombol itu nonaktif atau tidak ada → judul bagian header. Props baru dari server tiba sebelum onSuccess.
describe('staff/queue/show — fokus sesudah jadwal mundur dipasang atau dihapus (D-715)', () => {
    // `router.put(url, data, options)` dan `router.delete(url, options)`: opsi ada di argumen terakhir.
    const ok = (call: unknown[] | undefined) =>
        (call?.[call.length - 1] as {
            onSuccess: () => void;
            onFinish: () => void;
        }) ?? ({} as never);

    function newerSession(overrides: Partial<QueueSession>) {
        mocks.polled = {
            session: { ...SESSION, queue_version: 2, ...overrides },
            counts: { registered: 1, waiting: 1, late: 1, completed: 1 },
            appointments: ROWS,
            call_next: { enabled: false, reason: ANOTHER_IN_SERVICE },
            reorder: { enabled: false, appointment_ids: [] },
        };
    }

    afterEach(() => {
        mocks.put.mockReset();
        mocks.destroy.mockReset();
    });

    it('sesudah Simpan berhasil fokus ke "Ubah"', async () => {
        const view = render(<QueueShow {...props(managed())} />);

        fireEvent.click(byTest('queue-delay-open') as HTMLElement);
        fireEvent.click(screen.getByRole('button', { name: /Simpan/ }));
        newerSession({ can_manage_delay: true, delay: DELAY });
        view.rerender(<QueueShow {...props(managed())} />);

        const options = ok(mocks.put.mock.calls[0]);

        act(() => {
            options.onSuccess();
            options.onFinish();
        });

        await vi.waitFor(() =>
            expect(document.activeElement).toBe(byTest('queue-delay-edit')),
        );
    });

    it('sesudah Hapus berhasil fokus ke "Jadwal mundur"', async () => {
        const view = render(
            <QueueShow {...props(managed({ delay: DELAY }))} />,
        );

        fireEvent.click(byTest('queue-delay-remove') as HTMLElement);
        fireEvent.click(
            within(screen.getByRole('dialog')).getByRole('button', {
                name: 'Hapus',
            }),
        );
        newerSession({ can_manage_delay: true, delay: null });
        view.rerender(<QueueShow {...props(managed({ delay: DELAY }))} />);

        const options = ok(mocks.destroy.mock.calls[0]);

        act(() => {
            options.onSuccess();
            options.onFinish();
        });

        await vi.waitFor(() =>
            expect(document.activeElement).toBe(byTest('queue-delay-open')),
        );
    });

    it('sesudah Hapus berhasil, tombol "Jadwal mundur" nonaktif: fokus ke judul bagian header', async () => {
        const view = render(
            <QueueShow {...props(managed({ delay: DELAY }))} />,
        );

        fireEvent.click(byTest('queue-delay-remove') as HTMLElement);
        fireEvent.click(
            within(screen.getByRole('dialog')).getByRole('button', {
                name: 'Hapus',
            }),
        );
        newerSession({
            can_manage_delay: true,
            delay: null,
            delay_blocked_reason: NO_PATIENTS,
        });
        view.rerender(<QueueShow {...props(managed({ delay: DELAY }))} />);

        const options = ok(mocks.destroy.mock.calls[0]);

        act(() => {
            options.onSuccess();
            options.onFinish();
        });

        await vi.waitFor(() =>
            expect(document.activeElement).toBe(byTest('queue-header-title')),
        );
        expect((byTest('queue-delay-open') as HTMLButtonElement).disabled).toBe(
            true,
        );
    });
});

// D-718 (domains/05-queue/spec.md §7, domains/05-queue/ui.md §2): pada sesi kosong (tabel tanpa pasien sama sekali dan alasan server `no_patient`) hanya satu
// kalimat yang tampil dan ia menjadi keterangan kedua tombol; sesi yang punya pasien (termasuk yang hanya berisi pasien Selesai) tetap dua kalimat.
const NO_WAITING = 'Belum ada pasien yang menunggu di sesi ini.';
const CANCELLED =
    'Sesi ini sudah dibatalkan. Aksi antrean tidak bisa dilakukan.';
const NO_COUNTS = { registered: 0, waiting: 0, late: 0, completed: 0 };

function emptySession(overrides: Partial<PageProps> = {}): PageProps {
    return props({
        ...managed({ delay_blocked_reason: NO_PATIENTS }),
        appointments: [],
        counts: NO_COUNTS,
        call_next: { enabled: false, reason: NO_WAITING },
        ...overrides,
    });
}

describe('staff/queue/show — keterangan tombol pada sesi kosong (D-718)', () => {
    it('sesi kosong: tepat satu kalimat "Belum ada pasien di sesi ini." dan kalimat "yang menunggu" tidak tampil', () => {
        render(<QueueShow {...emptySession()} />);

        expect(byTest('queue-delay-blocked-reason')?.textContent).toBe(
            NO_PATIENTS,
        );
        expect(byTest('queue-call-next-reason')).toBeNull();
        expect(document.body.textContent).not.toContain(NO_WAITING);
        expect(document.body.textContent?.split(NO_PATIENTS).length).toBe(2);
    });

    it('sesi kosong: kedua tombol nonaktif dan memakai aria-describedby yang sama menuju id yang ada di DOM', () => {
        render(<QueueShow {...emptySession()} />);

        const delay = byTest('queue-delay-open') as HTMLButtonElement;
        const callNext = byTest('queue-call-next') as HTMLButtonElement;
        const id = delay.getAttribute('aria-describedby');

        expect(delay.disabled).toBe(true);
        expect(callNext.disabled).toBe(true);
        expect(id).toBe('queue-delay-blocked-reason');
        expect(callNext.getAttribute('aria-describedby')).toBe(id);
        expect(document.getElementById(id as string)?.textContent).toBe(
            NO_PATIENTS,
        );
    });

    it('sesi kosong tanpa hak mengelola jadwal mundur: keterangan "Panggil berikutnya" tidak berubah', () => {
        render(
            <QueueShow
                {...emptySession({ session: SESSION, delayForm: null })}
            />,
        );

        expect(byTest('queue-delay-open')).toBeNull();
        expect(byTest('queue-call-next-reason')?.textContent).toBe(NO_WAITING);
        expect(
            byTest('queue-call-next')?.getAttribute('aria-describedby'),
        ).toBe('queue-call-next-reason');
    });

    it('sesi berpasien tanpa yang menunggu (satu pasien Terdaftar): "Panggil berikutnya" berketerangan "yang menunggu" dan "Jadwal mundur" aktif', () => {
        render(
            <QueueShow
                {...props({
                    ...managed(),
                    appointments: [
                        appointment(
                            1,
                            'registered',
                            'Terdaftar',
                            'Ani Lestari',
                            {
                                check_in: true,
                            },
                        ),
                    ],
                    counts: { ...NO_COUNTS, registered: 1 },
                    call_next: { enabled: false, reason: NO_WAITING },
                })}
            />,
        );

        expect(byTest('queue-call-next-reason')?.textContent).toBe(NO_WAITING);
        expect(
            byTest('queue-call-next')?.getAttribute('aria-describedby'),
        ).toBe('queue-call-next-reason');
        expect((byTest('queue-delay-open') as HTMLButtonElement).disabled).toBe(
            false,
        );
        expect(byTest('queue-delay-blocked-reason')).toBeNull();
    });

    it('sesi yang hanya berisi pasien Selesai bukan sesi kosong: dua kalimat tetap, masing-masing untuk tombolnya', () => {
        render(
            <QueueShow
                {...emptySession({
                    appointments: [
                        appointment(1, 'completed', 'Selesai', 'Eka Putri'),
                    ],
                    counts: { ...NO_COUNTS, completed: 1 },
                })}
            />,
        );

        expect(byTest('queue-call-next-reason')?.textContent).toBe(NO_WAITING);
        expect(byTest('queue-delay-blocked-reason')?.textContent).toBe(
            NO_PATIENTS,
        );
        expect(
            byTest('queue-call-next')?.getAttribute('aria-describedby'),
        ).toBe('queue-call-next-reason');
        expect(
            byTest('queue-delay-open')?.getAttribute('aria-describedby'),
        ).toBe('queue-delay-blocked-reason');
    });

    it('sesi kosong dengan alasan lain (mis. Dibatalkan): dua kalimat tetap seperti sebelumnya', () => {
        render(
            <QueueShow
                {...emptySession({
                    ...managed({ delay_blocked_reason: CANCELLED }),
                })}
            />,
        );

        expect(byTest('queue-call-next-reason')?.textContent).toBe(NO_WAITING);
        expect(byTest('queue-delay-blocked-reason')?.textContent).toBe(
            CANCELLED,
        );
    });

    it('ruang keterangan tetap setinggi tiga baris pada sesi kosong (tabel tidak bergeser)', () => {
        render(<QueueShow {...emptySession()} />);

        expect(
            byTest('queue-delay-blocked-reason')?.parentElement?.className,
        ).toContain('min-h-[3lh]');
    });
});

// Tanda "Melewati jam praktik" (domains/05-queue/ui.md §2, D-523, D-781, D-782): baris tersendiri tepat di atas kartu angka, di bawah pemilih sesi, terpisah dari
// baris jadwal mundur; datang dari server (props dan polling), tanpa tempat kosong bila tidak ada.
const PAST_HOURS = 'Melewati jam praktik, 3 pasien belum dilayani';

function polledWithPastHours(count: number | null, version: number) {
    mocks.polled = {
        session: {
            ...SESSION,
            queue_version: version,
            past_hours_unserved_count: count,
        },
        counts: { registered: 1, waiting: 1, late: 1, completed: 1 },
        appointments: ROWS,
        call_next: { enabled: false, reason: ANOTHER_IN_SERVICE },
        reorder: { enabled: false, appointment_ids: [] },
    };
}

describe('staff/queue/show — tanda melewati jam praktik (D-782)', () => {
    it('bernilai 3: satu baris tepat sebelum kartu angka dan sesudah pemilih sesi', () => {
        render(
            <QueueShow
                {...props({
                    session: { ...SESSION, past_hours_unserved_count: 3 },
                    sessions: [
                        { ...SESSION, is_running: true },
                        { ...SESSION, id: 6, is_running: false },
                    ],
                })}
            />,
        );

        const bar = byTest('queue-past-hours-bar') as HTMLElement;
        const picker = byTest('queue-session-picker') as HTMLElement;
        const counts = byTest('queue-count-registered') as HTMLElement;

        expect(bar.textContent).toBe(PAST_HOURS);
        expect(
            picker.compareDocumentPosition(bar) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        expect(
            bar.compareDocumentPosition(counts) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        // Tepat sebelum kotak kartu angka: tidak ada elemen lain di antaranya.
        expect(bar.nextElementSibling).toBe(counts.parentElement);
    });

    it('bersama jadwal mundur: dua baris terpisah; baris jadwal mundur tetap di atas pemilih sesi', () => {
        render(
            <QueueShow
                {...props({
                    ...managed({
                        delay: DELAY,
                        past_hours_unserved_count: 3,
                    }),
                    sessions: [
                        { ...SESSION, is_running: true },
                        { ...SESSION, id: 6, is_running: false },
                    ],
                })}
            />,
        );

        const delayBar = byTest('queue-delay-bar') as HTMLElement;
        const pastBar = byTest('queue-past-hours-bar') as HTMLElement;
        const picker = byTest('queue-session-picker') as HTMLElement;

        expect(delayBar).not.toBe(pastBar);
        expect(delayBar.contains(pastBar)).toBe(false);
        expect(pastBar.contains(delayBar)).toBe(false);
        expect(
            delayBar.compareDocumentPosition(picker) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        expect(
            picker.compareDocumentPosition(pastBar) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        expect(delayBar.textContent).not.toContain('Melewati jam praktik');
        expect(pastBar.textContent).not.toContain('Jadwal mundur');
    });

    it('bernilai null: tidak ada elemen tanda (penjaga)', () => {
        render(<QueueShow {...props()} />);

        expect(byTest('queue-past-hours-bar')).toBeNull();
        expect(document.body.textContent).not.toContain('Melewati jam praktik');
    });

    it('polling: tanda muncul dengan versi sama dengan props, turun 3 → 1, lalu hilang saat versi naik, tanpa props baru', () => {
        const view = render(<QueueShow {...props()} />);

        expect(byTest('queue-past-hours-bar')).toBeNull();

        polledWithPastHours(3, 1);
        view.rerender(<QueueShow {...props()} />);
        expect(byTest('queue-past-hours-bar')?.textContent).toBe(PAST_HOURS);

        polledWithPastHours(1, 2);
        view.rerender(<QueueShow {...props()} />);
        expect(byTest('queue-past-hours-bar')?.textContent).toBe(
            'Melewati jam praktik, 1 pasien belum dilayani',
        );

        polledWithPastHours(null, 3);
        view.rerender(<QueueShow {...props()} />);
        expect(byTest('queue-past-hours-bar')).toBeNull();
    });

    it('tanpa sesi: tidak ada baris tanda (penjaga)', () => {
        render(
            <QueueShow
                {...props({
                    session: null,
                    appointments: [],
                    filters: { session_id: null },
                })}
            />,
        );

        expect(byTest('queue-past-hours-bar')).toBeNull();
    });
});

// Pop-up "Kirim pemberitahuan" sesudah jadwal mundur disimpan: domains/09-notifications/ui.md §3.3 dan spec.md §4.11, domains/05-queue/ui.md §3 (fokus sesudah
// pop-up menutup), D-715 dan D-938. Flash `delayWhatsapp` datang lewat event `flash` router pada respons simpan (domains/05-queue/backend.md §5): sekali per simpanan.
describe('staff/queue/show — pop-up pemberitahuan jadwal mundur (D-938)', () => {
    type SaveOptions = { onSuccess: () => void; onFinish: () => void };
    const FLASH = {
        delayWhatsapp: {
            session_id: 5,
            history_ids: [11, 12],
            recipient_count: 4,
        },
    };
    const TITLE = 'Kirim pemberitahuan ke 4 pasien yang belum dilayani?';

    afterEach(() => {
        mocks.put.mockReset();
    });

    function save(flash: Record<string, unknown>) {
        const view = render(<QueueShow {...props(managed())} />);

        fireEvent.click(byTest('queue-delay-open') as HTMLElement);
        fireEvent.click(screen.getByRole('button', { name: /Simpan/ }));

        const options = mocks.put.mock.calls[0].at(-1) as SaveOptions;

        mocks.polled = {
            session: {
                ...SESSION,
                queue_version: 2,
                can_manage_delay: true,
                delay: DELAY,
            },
            counts: { registered: 1, waiting: 1, late: 1, completed: 1 },
            appointments: ROWS,
            call_next: { enabled: false, reason: ANOTHER_IN_SERVICE },
            reorder: { enabled: false, appointment_ids: [] },
        };
        view.rerender(<QueueShow {...props(managed())} />);
        // Flash datang pada respons simpan (event `flash` router), sebelum `onSuccess` menutup dialog.
        act(() => {
            mocks.flash?.(
                new CustomEvent('inertia:flash', { detail: { flash } }),
            );
            options.onSuccess();
            options.onFinish();
        });

        return view;
    }

    it('flash delayWhatsapp: pop-up terbuka sesudah dialog jadwal mundur menutup, dengan N dari flash', async () => {
        save(FLASH);

        await vi.waitFor(() =>
            expect(byTest('session-delay-whatsapp-title')?.textContent).toBe(
                TITLE,
            ),
        );
        expect(byTest('session-delay-error')).toBeNull();
        await vi.waitFor(() =>
            expect(document.activeElement).toBe(
                byTest('session-delay-whatsapp-title'),
            ),
        );
    });

    it('tanpa flash: tidak ada pop-up dan fokus ke "Ubah" seperti sekarang', async () => {
        save({});

        await vi.waitFor(() =>
            expect(document.activeElement).toBe(byTest('queue-delay-edit')),
        );
        expect(byTest('session-delay-whatsapp-dialog')).toBeNull();
    });

    it('polling tidak menutup pop-up dan tidak mengubah N; sesudah ditutup, polling berikutnya tidak membukanya lagi', async () => {
        const view = save(FLASH);

        await vi.waitFor(() =>
            expect(byTest('session-delay-whatsapp-title')).not.toBeNull(),
        );

        mocks.polled = {
            session: {
                ...SESSION,
                queue_version: 3,
                can_manage_delay: true,
                delay: { ...DELAY, minutes: 60 },
            },
            counts: { registered: 1, waiting: 1, late: 1, completed: 1 },
            appointments: ROWS,
            call_next: { enabled: false, reason: ANOTHER_IN_SERVICE },
            reorder: { enabled: false, appointment_ids: [] },
        };
        view.rerender(<QueueShow {...props(managed())} />);

        expect(byTest('session-delay-whatsapp-title')?.textContent).toBe(TITLE);

        fireEvent.click(byTest('session-delay-whatsapp-skip') as HTMLElement);

        await vi.waitFor(() =>
            expect(byTest('session-delay-whatsapp-dialog')).toBeNull(),
        );
        await vi.waitFor(() =>
            expect(document.activeElement).toBe(byTest('queue-delay-edit')),
        );

        mocks.polled = {
            ...(mocks.polled as object),
            session: {
                ...SESSION,
                queue_version: 4,
                can_manage_delay: true,
                delay: DELAY,
            },
        };
        view.rerender(<QueueShow {...props(managed())} />);

        expect(byTest('session-delay-whatsapp-dialog')).toBeNull();
    });
});
