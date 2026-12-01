import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import type { ComponentProps, ReactNode } from 'react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import {
    makeAppointment,
    makeCalendar,
    makeColumn,
    makeSession,
} from '@/components/assistant-calendar/calendar-fixtures';
import AssistantDashboard from '@/pages/staff/assistant-dashboard';
import type {
    AssistantDashboardProps,
    CalendarPanelsProps,
} from '@/types/assistant-calendar';

const { get, reload } = vi.hoisted(() => ({ get: vi.fn(), reload: vi.fn() }));
const panelProps = vi.hoisted(() => ({
    current: null as CalendarPanelsProps | null,
}));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    // Link asli menerima definisi rute Wayfinder (`{ url }`) maupun string.
    Link: ({
        href,
        children,
        ...props
    }: Omit<ComponentProps<'a'>, 'href'> & {
        href: string | { url: string };
    }) => (
        <a href={typeof href === 'string' ? href : href.url} {...props}>
            {children}
        </a>
    ),
    router: { get, reload },
    usePage: () => ({ url: '/staff/dashboard' }),
}));

// Panel asli (milik worker P, tes sendiri di `panels/`): di sini diganti pengganti yang menampilkan state dan
// memperlihatkan callback `CalendarPanelsProps` agar kontraknya bisa dites.
vi.mock('@/components/assistant-calendar/panels/calendar-panels', () => ({
    CalendarPanels: (props: CalendarPanelsProps): ReactNode => {
        panelProps.current = props;

        return props.state.stack.length === 0 ? null : (
            <div data-test="fake-panels">
                {props.state.stack.map((entry) => entry.type).join(',')}
            </div>
        );
    },
}));

// Harapan: design/04 §14.1 (susunan halaman: h1 ≥1024px, alert BOOK-17 bila >0, toolbar, bingkai), §14.10 (keadaan kosong),
// §16.3 (fokus kembali ke pemicu), 03 §2.2 (props halaman; polling dijeda saat menyimpan, `onChanged` memuat ulang),
// D-312 U5 (kartu baru disorot), D-307 (tanpa kartu angka/daftar sesi lama).
const scrollIntoView = vi.fn();

beforeEach(() => {
    scrollIntoView.mockReset();
    HTMLElement.prototype.scrollIntoView = scrollIntoView;
    get.mockReset();
    reload.mockReset();
    panelProps.current = null;
});

afterEach(() => {
    cleanup();
    vi.useRealTimers();
});

const APPOINTMENTS = [
    makeAppointment({ id: 1, queue_number: 1, patient_name: 'Ani' }),
    makeAppointment({ id: 2, queue_number: 2, patient_name: 'Citra' }),
];

function props(
    overrides: Partial<AssistantDashboardProps> = {},
): AssistantDashboardProps {
    return {
        pendingApprovalsReminderCount: 0,
        calendarFilters: {
            date: '2026-11-30',
            view: 'day',
            doctor_id: null,
        },
        calendarDoctors: [{ id: 7, display_name: 'drg. Rina', branches: [] }],
        familyRelationships: [],
        bookingRules: { self_cancellation_cutoff_minutes: 120 },
        calendar: makeCalendar({
            appointment_count: 2,
            columns: [
                makeColumn({
                    sessions: [makeSession({ appointments: APPOINTMENTS })],
                    patient_count: 2,
                }),
            ],
        }),
        ...overrides,
    };
}

const card = (id: number): HTMLElement =>
    document.querySelector<HTMLElement>(
        `[data-test="calendar-card-${id}"]`,
    ) as HTMLElement;

describe('assistant-dashboard — susunan halaman (design/04 §14.1)', () => {
    it('h1 "Dashboard" hanya ≥1024px, toolbar dan bingkai kalender; tanpa kartu angka lama (D-307)', () => {
        render(<AssistantDashboard {...props()} />);

        const h1 = screen.getByRole('heading', { level: 1, name: 'Dashboard' });

        expect(h1.className).toContain('hidden');
        expect(h1.className).toContain('lg:block');
        expect(screen.getByText('janji temu')).toBeTruthy();
        expect(
            document.querySelector('[data-test="calendar-frame"]'),
        ).not.toBeNull();
        expect(
            document.querySelector('[data-test="dashboard-count-waiting"]'),
        ).toBeNull();
    });

    it('alert BOOK-17 "N pendaftaran menunggu untuk sesi hari ini" + "Tinjau" hanya bila N > 0', () => {
        const { rerender } = render(<AssistantDashboard {...props()} />);

        expect(
            screen.queryByText(/pendaftaran menunggu untuk sesi hari ini/),
        ).toBeNull();

        rerender(
            <AssistantDashboard
                {...props({ pendingApprovalsReminderCount: 3 })}
            />,
        );

        expect(
            screen.getByText('3 pendaftaran menunggu untuk sesi hari ini'),
        ).toBeTruthy();
        expect(
            screen.getByRole('link', { name: 'Tinjau' }).getAttribute('href'),
        ).toBe('/staff/approvals');
    });

    it('tanpa dokter dalam scope: satu kalimat, tanpa kalender', () => {
        render(
            <AssistantDashboard
                {...props({
                    calendarDoctors: [],
                    calendar: makeCalendar({ columns: [] }),
                })}
            />,
        );

        expect(
            screen.getByText('Belum ada dokter yang Anda tangani.'),
        ).toBeTruthy();
        expect(
            document.querySelector('[data-test="calendar-frame"]'),
        ).toBeNull();
    });

    it('ada dokter tetapi tidak ada sesi: kolom tetap ada dan teks "Tidak ada sesi pada tanggal ini."', () => {
        render(
            <AssistantDashboard
                {...props({
                    calendar: makeCalendar({ columns: [makeColumn()] }),
                })}
            />,
        );

        expect(
            screen.getByText('Tidak ada sesi pada tanggal ini.'),
        ).toBeTruthy();
        expect(
            document.querySelector('[data-test="calendar-frame"]'),
        ).not.toBeNull();
    });
});

describe('assistant-dashboard — panel dan fokus (design/04 §16.3)', () => {
    it('klik kartu membuka panel detail dengan state { detail, trigger kartu }; kartu ber-aria-expanded', () => {
        render(<AssistantDashboard {...props()} />);

        fireEvent.click(card(2));

        expect(panelProps.current?.state.stack).toEqual([
            { type: 'detail', appointment_id: 2 },
        ]);
        expect(panelProps.current?.state.trigger).toBe(card(2));
        // R1 #7: prop `timezone` dihapus dari kontrak (tidak dipakai CalendarPanels).
        expect(panelProps.current).not.toHaveProperty('timezone');
        expect(card(2).getAttribute('aria-expanded')).toBe('true');
        expect(card(1).getAttribute('aria-expanded')).toBe('false');
    });

    it('menutup seluruh tumpukan mengembalikan fokus ke kartu pemicu', async () => {
        render(<AssistantDashboard {...props()} />);

        fireEvent.click(card(2));
        act(() => panelProps.current?.onClose());
        await act(async () => {});

        expect(panelProps.current?.state.stack).toEqual([]);
        expect(document.activeElement).toBe(card(2));
    });

    it('ruang kosong membuka panel walk-in dengan sesi; menutup mengembalikan fokus ke ruang kosong', async () => {
        render(<AssistantDashboard {...props()} />);

        const free = screen.getByRole('button', {
            name: /Daftarkan pasien walk-in/,
        });

        fireEvent.click(free);

        expect(panelProps.current?.state.stack[0]).toMatchObject({
            type: 'walk-in',
            session: { id: 10 },
        });

        act(() => panelProps.current?.onClose());
        await act(async () => {});

        expect(document.activeElement).toBe(free);
    });

    it('panel mengganti tumpukan lewat onStateChange (wizard di atas detail) dan tetap menandai kartu', () => {
        render(<AssistantDashboard {...props()} />);

        fireEvent.click(card(1));

        const base = panelProps.current?.state;

        act(() =>
            panelProps.current?.onStateChange({
                stack: [
                    ...(base?.stack ?? []),
                    { type: 'wizard', appointment_id: 1 },
                ],
                trigger: base?.trigger ?? null,
            }),
        );

        expect(screen.getByText('detail,wizard')).toBeTruthy();
        expect(card(1).getAttribute('aria-expanded')).toBe('true');
    });

    it('props panel: familyRelationships dari halaman', () => {
        render(
            <AssistantDashboard
                {...props({
                    familyRelationships: [{ value: 'child', label: 'Anak' }],
                })}
            />,
        );

        expect(panelProps.current?.familyRelationships).toEqual([
            { value: 'child', label: 'Anak' },
        ]);
    });
});

describe('assistant-dashboard — reload dan penyimpanan (S3)', () => {
    it('onChanged memuat ulang props kalender', () => {
        render(<AssistantDashboard {...props()} />);

        act(() => panelProps.current?.onChanged());

        expect(reload).toHaveBeenCalledTimes(1);
        expect(reload.mock.calls[0][0]).toMatchObject({
            only: ['calendar', 'pendingApprovalsReminderCount'],
        });
    });

    it('polling 10 detik dijeda selama onSavingChange(true) dan lanjut setelah false', () => {
        vi.useFakeTimers();
        render(<AssistantDashboard {...props()} />);

        act(() => panelProps.current?.onSavingChange(true));
        act(() => {
            vi.advanceTimersByTime(30_000);
        });

        expect(reload).not.toHaveBeenCalled();

        act(() => panelProps.current?.onSavingChange(false));
        act(() => {
            vi.advanceTimersByTime(10_000);
        });

        expect(reload).toHaveBeenCalledTimes(1);
    });
});

describe('assistant-dashboard — bookingRules (kontrak P-Q1)', () => {
    it('self_cancellation_cutoff_minutes diteruskan ke panel sebagai cancellationCutoffMinutes', () => {
        render(
            <AssistantDashboard
                {...props({
                    bookingRules: { self_cancellation_cutoff_minutes: 45 },
                })}
            />,
        );

        expect(panelProps.current?.cancellationCutoffMinutes).toBe(45);
    });
});

describe('assistant-dashboard — tumpukan panel hanya lewat aksi berurutan (P-LAPORAN §7 no. 1)', () => {
    it('render awal tanpa panel terbuka; membuka kartu menghasilkan tepat satu panel', () => {
        render(<AssistantDashboard {...props()} />);

        expect(panelProps.current?.state.stack).toEqual([]);

        fireEvent.click(card(1));

        expect(panelProps.current?.state.stack).toHaveLength(1);
    });
});

describe('assistant-dashboard — sorot "Baru" hanya dari panel (keputusan orchestrator K #9)', () => {
    const withThird = (): AssistantDashboardProps =>
        props({
            calendar: makeCalendar({
                appointment_count: 3,
                columns: [
                    makeColumn({
                        sessions: [
                            makeSession({
                                appointments: [
                                    ...APPOINTMENTS,
                                    makeAppointment({
                                        id: 3,
                                        queue_number: 3,
                                        patient_name: 'Dewi',
                                    }),
                                ],
                            }),
                        ],
                    }),
                ],
            }),
        });

    it('pendaftaran yang muncul dari reload/polling tanpa id dari panel tidak disorot', () => {
        const { rerender } = render(<AssistantDashboard {...props()} />);

        rerender(<AssistantDashboard {...withThird()} />);

        expect(screen.queryByText('Baru')).toBeNull();
    });

    it('onChanged(id) dari panel (walk-in) menyorot kartu itu saja dan memuat ulang kalender', () => {
        const { rerender } = render(<AssistantDashboard {...props()} />);

        act(() => panelProps.current?.onChanged(3));

        expect(reload).toHaveBeenCalledTimes(1);

        rerender(<AssistantDashboard {...withThird()} />);

        expect(screen.getAllByText('Baru')).toHaveLength(1);
        expect(card(3).textContent).toContain('Baru');
        expect(card(1).textContent).not.toContain('Baru');
    });

    it('onChanged() tanpa id memuat ulang tanpa sorot', () => {
        render(<AssistantDashboard {...props()} />);

        act(() => panelProps.current?.onChanged());

        expect(reload).toHaveBeenCalledTimes(1);
        expect(screen.queryByText('Baru')).toBeNull();
    });

    it('sorot hilang setelah 30 detik', () => {
        vi.useFakeTimers();
        const { rerender } = render(<AssistantDashboard {...props()} />);

        act(() => panelProps.current?.onChanged(3));
        rerender(<AssistantDashboard {...withThird()} />);

        expect(screen.getAllByText('Baru')).toHaveLength(1);

        act(() => {
            vi.advanceTimersByTime(30_000);
        });

        expect(screen.queryByText('Baru')).toBeNull();
    });
});

describe('assistant-dashboard — walk-in sukses: fokus ke kartu baru (N2, pengecualian 04 §16.3)', () => {
    const withThird = (): AssistantDashboardProps =>
        props({
            calendar: makeCalendar({
                appointment_count: 3,
                columns: [
                    makeColumn({
                        sessions: [
                            makeSession({
                                appointments: [
                                    ...APPOINTMENTS,
                                    makeAppointment({
                                        id: 3,
                                        queue_number: 3,
                                        patient_name: 'Dewi',
                                    }),
                                ],
                            }),
                        ],
                    }),
                ],
            }),
        });
    const freeSpace = () =>
        screen.getByRole('button', { name: /Daftarkan pasien walk-in/ });

    it('onChanged(id) saat panel terbuka: pemicu diganti ke kartu baru begitu muncul; menutup panel memfokuskan kartu itu dan menggulirnya ke area tampak blok', async () => {
        const { rerender } = render(<AssistantDashboard {...props()} />);

        fireEvent.click(freeSpace());
        act(() => panelProps.current?.onChanged(3));

        // Kartu belum ada: pemicu tetap ruang kosong.
        expect(panelProps.current?.state.trigger).toBe(freeSpace());

        rerender(<AssistantDashboard {...withThird()} />);

        expect(panelProps.current?.state.trigger).toBe(card(3));
        expect(scrollIntoView).toHaveBeenCalledWith({ block: 'nearest' });

        act(() => panelProps.current?.onClose());
        await act(async () => {});

        expect(document.activeElement).toBe(card(3));
        expect(document.activeElement).not.toBe(freeSpace());
    });

    it('panel sudah tertutup saat kartu baru muncul: kartu langsung difokus dan digulir', async () => {
        const { rerender } = render(<AssistantDashboard {...props()} />);

        fireEvent.click(freeSpace());
        act(() => panelProps.current?.onChanged(3));
        act(() => panelProps.current?.onClose());
        await act(async () => {});
        rerender(<AssistantDashboard {...withThird()} />);

        expect(document.activeElement).toBe(card(3));
        expect(scrollIntoView).toHaveBeenCalledWith({ block: 'nearest' });
    });

    it('onChanged() tanpa id (aksi status, simpan catatan): fokus tetap kembali ke pemicu semula, tanpa gulir', async () => {
        render(<AssistantDashboard {...props()} />);

        const free = freeSpace();

        fireEvent.click(free);
        act(() => panelProps.current?.onChanged());
        act(() => panelProps.current?.onClose());
        await act(async () => {});

        expect(document.activeElement).toBe(free);
        expect(scrollIntoView).not.toHaveBeenCalled();
    });

    it('id yang tidak pernah muncul: tidak ada galat dan pemicu tidak berubah', async () => {
        const { rerender } = render(<AssistantDashboard {...props()} />);
        const free = freeSpace();

        fireEvent.click(free);
        act(() => panelProps.current?.onChanged(99));
        rerender(<AssistantDashboard {...props()} />);

        expect(panelProps.current?.state.trigger).toBe(free);
    });
});
