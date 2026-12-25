import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
    within,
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
    makePendingAppointment,
    makeSession,
} from '@/test-support/assistant-calendar/calendar-fixtures';
import {
    needsAttention,
    needsAttentionAppointments,
    needsAttentionRow,
} from '@/test-support/dashboard/needs-attention-fixtures';
import { resetRecipientsHook } from '@/test-support/whatsapp/whatsapp-test-fixtures';
import AssistantDashboard from '@/pages/staff/assistant-dashboard';
import type {
    AssistantDashboardProps,
    CalendarPanelsProps,
    CalendarWalkInBooking,
    MoveAppointmentDialogProps,
    MoveResult,
} from '@/types/assistant-calendar';

/** Prop tambahan lokal `CalendarPanels` (token muat ulang detail, R2b S4). */
function panelExtra(): { detailReloadToken?: number } {
    return (panelProps.current ?? {}) as { detailReloadToken?: number };
}

/** Hasil pindah sesi dari dialog (respons 201 `{booking}`); hanya id pengganti yang dibaca halaman. */
function rescheduled(id: number): MoveResult {
    return {
        kind: 'reschedule',
        booking: {
            appointment: { id },
            queue: [],
            temporary_account_message: null,
        } as unknown as CalendarWalkInBooking,
    };
}

const { get, reload, post } = vi.hoisted(() => ({
    get: vi.fn(),
    reload: vi.fn(),
    post: vi.fn(),
}));
const panelProps = vi.hoisted(() => ({
    current: null as CalendarPanelsProps | null,
    mounts: 0,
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
    router: { get, reload, post },
    usePage: () => ({ url: '/staff/dashboard' }),
}));

// Dialog Pindahkan asli (P2) tetap dirender; props terakhirnya dicatat agar test bisa memanggil `onMoved` (sukses dari server).
const moveDialogProps = vi.hoisted(() => ({
    current: null as MoveAppointmentDialogProps | null,
}));

vi.mock(
    '@/components/assistant-calendar/panels/move-appointment-dialog',
    async (importOriginal) => {
        const actual =
            await importOriginal<
                typeof import('@/components/assistant-calendar/panels/move-appointment-dialog')
            >();

        return {
            MoveAppointmentDialog: (props: MoveAppointmentDialogProps) => {
                moveDialogProps.current = props;

                return <actual.MoveAppointmentDialog {...props} />;
            },
        };
    },
);

// Panel asli (milik worker P, tes sendiri di `panels/`): di sini diganti pengganti yang menampilkan state dan
// memperlihatkan callback `CalendarPanelsProps` agar kontraknya bisa dites.
vi.mock(
    '@/hooks/use-whatsapp-recipients',
    async () =>
        (await import('@/test-support/whatsapp/whatsapp-test-fixtures'))
            .recipientsHookMock,
);

vi.mock('@/components/assistant-calendar/panels/calendar-panels', async () => {
    const { useEffect } = await import('react');

    return {
        CalendarPanels: (props: CalendarPanelsProps): ReactNode => {
            panelProps.current = props;
            // Hitung pemasangan: memuat ulang detail = panel dipasang ulang (B8).
            useEffect(() => {
                panelProps.mounts++;
            }, []);

            return props.state.stack.length === 0 ? null : (
                <div data-test="fake-panels">
                    {props.state.stack.map((entry) => entry.type).join(',')}
                </div>
            );
        },
    };
});

// Harapan: domains/08-assistant-calendar/ui.md §2.1 (h1 sr-only, tanpa banner BOOK-17, toolbar, kesegaran, bingkai; D-315, D-319), domains/08-assistant-calendar/ui.md §5
// (keadaan kosong), domains/08-assistant-calendar/ui.md §6.2 (ponsel satu dokter), domains/08-assistant-calendar/ui-panels.md §3.9, domains/08-assistant-calendar/ui-calendar-grid.md §3.7 (chip → panel daftar sesi; dialog Pindahkan dirender halaman),
// domains/08-assistant-calendar/ui.md §3.8 (fokus kembali ke pemicu), domains/08-assistant-calendar/backend.md §5 dan domains/08-assistant-calendar/ui.md §5 (props halaman; polling dijeda saat menyimpan, drag, dialog Pindahkan, dialog
// tolak; `onChanged` memuat ulang), D-312 U5 (kartu baru disorot), D-307 (tanpa kartu angka/daftar sesi lama).
const scrollIntoView = vi.fn();
let phone = false;

beforeEach(() => {
    phone = false;
    vi.stubGlobal('matchMedia', () => ({
        matches: phone,
        addEventListener: () => {},
        removeEventListener: () => {},
    }));
    post.mockReset();
    scrollIntoView.mockReset();
    HTMLElement.prototype.scrollIntoView = scrollIntoView;
    get.mockReset();
    reload.mockReset();
    panelProps.current = null;
    panelProps.mounts = 0;
});

afterEach(() => {
    cleanup();
    resetRecipientsHook();
    vi.useRealTimers();
    vi.unstubAllGlobals();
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

describe('assistant-dashboard — susunan halaman (domains/08-assistant-calendar/ui.md §2.1)', () => {
    it('h1 "Dashboard" sr-only di semua lebar (D-319 (5)), toolbar dan bingkai kalender; tanpa kartu angka lama (D-307)', () => {
        render(<AssistantDashboard {...props()} />);

        const h1 = screen.getByRole('heading', { level: 1, name: 'Dashboard' });

        expect(h1.className).toContain('sr-only');
        expect(h1.className).not.toContain('lg:block');
        expect(screen.getByText('janji temu')).toBeTruthy();
        expect(
            document.querySelector('[data-test="calendar-frame"]'),
        ).not.toBeNull();
        expect(
            document.querySelector('[data-test="dashboard-count-waiting"]'),
        ).toBeNull();
    });

    it('tanpa banner BOOK-17 (D-315): pengingat menjadi tombol "N menunggu" di toolbar, hanya bila N > 0', () => {
        const { rerender } = render(<AssistantDashboard {...props()} />);

        expect(
            screen.queryByRole('link', { name: /menunggu persetujuan/ }),
        ).toBeNull();

        rerender(
            <AssistantDashboard
                {...props({ pendingApprovalsReminderCount: 3 })}
            />,
        );

        expect(
            document.querySelector('[data-test="dashboard-pending-alert"]'),
        ).toBeNull();
        expect(document.querySelector('[data-slot="alert"]')).toBeNull();
        expect(
            screen.queryByText(/pendaftaran menunggu untuk sesi hari ini/),
        ).toBeNull();
        expect(screen.queryByRole('link', { name: 'Tinjau' })).toBeNull();
        expect(
            screen
                .getByRole('link', {
                    name: '3 pendaftaran menunggu persetujuan, buka Persetujuan',
                })
                .getAttribute('href'),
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

describe('assistant-dashboard — panel dan fokus (domains/08-assistant-calendar/ui.md §3.8)', () => {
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
            // PK-26, D-529 (domains/08-assistant-calendar/ui.md §5): reload parsial juga memuat `needsAttention`.
            only: [
                'calendar',
                'pendingApprovalsReminderCount',
                'needsAttention',
            ],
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

// Sumber: spec tukang 3b §3.3 (dialog setujui di kalender; polling dijeda selama dialog terbuka atau menyimpan), D-847.
describe('assistant-dashboard — dialog setujui dari kotak menunggu (D-847)', () => {
    it('polling dijeda selama dialog setujui terbuka dan lanjut setelah ditutup; fokus kembali ke tombol pemicu', async () => {
        vi.useFakeTimers();
        render(
            <AssistantDashboard
                {...props({
                    calendar: makeCalendar({
                        columns: [
                            makeColumn({
                                sessions: [
                                    makeSession({
                                        pending_appointments: [
                                            makePendingAppointment({
                                                id: 50,
                                                patient_name: 'Siti',
                                            }),
                                        ],
                                    }),
                                ],
                            }),
                        ],
                    }),
                })}
            />,
        );

        const trigger = screen.getByRole('button', { name: 'Setujui Siti' });
        fireEvent.click(trigger);
        act(() => {
            vi.advanceTimersByTime(30_000);
        });

        expect(reload).not.toHaveBeenCalled();

        fireEvent.click(
            within(
                screen.getByRole('dialog', {
                    name: 'Setujui pendaftaran Siti?',
                }),
            ).getByRole('button', { name: 'Kembali' }),
        );
        act(() => {
            vi.advanceTimersByTime(10_000);
        });

        expect(reload).toHaveBeenCalledTimes(1);
        expect(document.activeElement).toBe(trigger);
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

describe('assistant-dashboard — walk-in sukses: fokus ke kartu baru (N2, pengecualian domains/08-assistant-calendar/ui.md §3.8)', () => {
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

describe('assistant-dashboard — v2: daftar sesi, dialog Pindahkan, tolak, ponsel (D-313, D-315, D-316, D-319)', () => {
    const many = (): AssistantDashboardProps =>
        props({
            calendar: makeCalendar({
                columns: [
                    makeColumn({
                        sessions: [
                            makeSession({
                                start_minute: 540,
                                end_minute: 600,
                                appointments: [1, 2, 3].map((id) =>
                                    makeAppointment({ id, queue_number: id }),
                                ),
                            }),
                        ],
                    }),
                ],
            }),
        });

    it('chip "+N pasien" membuka entri session-list di tumpukan panel dengan chip sebagai pemicu', () => {
        render(<AssistantDashboard {...many()} />);

        const chip = screen.getByRole('button', {
            name: /^Lihat 2 pasien lain/,
        });

        fireEvent.click(chip);

        expect(panelProps.current?.state.stack).toEqual([
            { type: 'session-list', session_id: 10, column_key: 'doctor-7' },
        ]);
        expect(panelProps.current?.state.trigger).toBe(chip);
    });

    it('panel menerima props kalender terbaru dan onMoveRequest; "Pindahkan…" membuka dialog (source button) dan menjeda polling', () => {
        vi.useFakeTimers();
        const page = props();

        render(<AssistantDashboard {...page} />);

        expect(panelProps.current?.calendar).toBe(page.calendar);

        act(() => panelProps.current?.onMoveRequest?.(2, card(2)));

        // domains/08-assistant-calendar/ui-calendar-grid.md §3.7: dari tombol sebelum memilih, judul "Pindahkan {nama}"; "Kembali" fokus awal.
        const dialog = screen.getByRole('dialog', { name: 'Pindahkan Citra' });

        expect(dialog.getAttribute('data-test')).toBe(
            'move-appointment-dialog',
        );
        expect(document.activeElement).toBe(
            screen.getByRole('button', { name: 'Kembali' }),
        );
        expect(
            (
                screen.getByRole('button', {
                    name: 'Pindahkan',
                }) as HTMLButtonElement
            ).disabled,
        ).toBe(true);

        act(() => {
            vi.advanceTimersByTime(30_000);
        });

        expect(reload).not.toHaveBeenCalled();

        fireEvent.click(screen.getByRole('button', { name: 'Kembali' }));

        expect(screen.queryByRole('dialog')).toBeNull();

        act(() => {
            vi.advanceTimersByTime(10_000);
        });

        expect(reload).toHaveBeenCalledTimes(1);
    });

    it('dialog dari tombol: targetSessions = sesi tampilan lain unik per id; otherDateHref ke ubah jadwal lama', () => {
        const other = makeSession({
            id: 11,
            doctor_name: 'drg. Sari',
        });

        render(
            <AssistantDashboard
                {...props({
                    calendar: makeCalendar({
                        columns: [
                            makeColumn({
                                sessions: [
                                    makeSession({ appointments: APPOINTMENTS }),
                                ],
                            }),
                            makeColumn({ key: 'doctor-8', sessions: [other] }),
                            makeColumn({ key: 'doctor-9', sessions: [other] }),
                        ],
                    }),
                })}
            />,
        );

        act(() => panelProps.current?.onMoveRequest?.(1, card(1)));

        // Sesi 11 tampil di dua kolom, tetapi hanya satu baris tujuan (unik per id); sesi asal tidak ditawarkan.
        const rows = screen
            .getAllByRole('radio')
            .map((radio) => radio.closest('label')?.textContent ?? '');

        expect(rows.filter((text) => text.includes('drg. Sari'))).toHaveLength(
            1,
        );
        expect(rows.filter((text) => text.includes('drg. Rina'))).toHaveLength(
            0,
        );
        expect(
            screen
                .getByRole('link', { name: 'Pilih tanggal lain' })
                .getAttribute('href'),
        ).toBe('/staff/walk-in/create?reschedule_appointment_id=1');
    });

    it('lepas drag keyboard di posisi baru membuka dialog source drag dengan intent urut ulang', async () => {
        // Timer palsu dimajukan pasti (R2b W1): sensor dan penyangga tombol awal memakai setTimeout(0).
        vi.useFakeTimers();
        render(<AssistantDashboard {...props()} />);

        card(1).focus();
        fireEvent.keyDown(card(1), { key: ' ', code: 'Space' });
        act(() => {
            vi.advanceTimersByTime(1);
        });
        act(() => {
            fireEvent.keyDown(card(1), { key: 'ArrowDown', code: 'ArrowDown' });
        });
        act(() => {
            fireEvent.keyDown(card(1), { key: 'Enter', code: 'Enter' });
        });

        // Lepas drag mengisi niat: judul urut ulang, kalimat akibat, dan posisi baru "Setelah nomor 2 · Citra".
        expect(
            screen.getByRole('dialog', { name: 'Ubah urutan Ani?' }),
        ).toBeTruthy();
        expect(
            screen.getByText(
                'Urutan antrean sesi ini berubah. Nomor antrean tidak berubah.',
            ),
        ).toBeTruthy();
        expect(
            screen.getByRole('combobox', { name: 'Posisi di antrean' })
                .textContent,
        ).toBe('Setelah nomor 2 · Citra');
        // Kotak asal tetap bayangan selama dialog terbuka.
        expect(card(1).className).toContain('border-dashed');

        fireEvent.click(screen.getByRole('button', { name: 'Kembali' }));

        expect(card(1).className).not.toContain('border-dashed');
    });

    // D-328: sesi kosong tidak tampil; saat drag tujuan sah muncul samar, lepas → dialog pindah sesi yang sama; dialog
    // "Pindahkan…" tetap menawarkan sesi kosong (data server tetap memuat semua sesi).
    describe('D-328 — sesi kosong', () => {
        const withEmpty = (): AssistantDashboardProps =>
            props({
                calendar: makeCalendar({
                    columns: [
                        makeColumn({
                            sessions: [
                                makeSession({ appointments: APPOINTMENTS }),
                            ],
                        }),
                        makeColumn({
                            key: 'doctor-8',
                            doctor: { id: 8, display_name: 'drg. Sari' },
                            sessions: [
                                makeSession({
                                    id: 11,
                                    doctor_name: 'drg. Sari',
                                    filled_capacity: 0,
                                    remaining_capacity: 5,
                                }),
                            ],
                        }),
                    ],
                }),
            });
        const emptyBand = () =>
            document.querySelector('[data-test="calendar-session-11"]');

        it('lepas drag keyboard di sesi kosong membuka dialog pindah sesi; pita tujuan samar selama dialog, hilang setelah Kembali', () => {
            vi.useFakeTimers();
            render(<AssistantDashboard {...withEmpty()} />);

            expect(emptyBand()).toBeNull();

            card(1).focus();
            fireEvent.keyDown(card(1), { key: ' ', code: 'Space' });
            act(() => {
                vi.advanceTimersByTime(1);
            });

            expect(emptyBand()).not.toBeNull();

            act(() => {
                fireEvent.keyDown(card(1), {
                    key: 'ArrowRight',
                    code: 'ArrowRight',
                });
            });
            act(() => {
                fireEvent.keyDown(card(1), { key: 'Enter', code: 'Enter' });
            });

            expect(
                screen.getByRole('dialog', {
                    name: /^Pindahkan Ani ke sesi 09\.00–12\.00/,
                }),
            ).toBeTruthy();
            expect(emptyBand()?.className).toContain('border-dashed');

            fireEvent.click(screen.getByRole('button', { name: 'Kembali' }));

            expect(screen.queryByRole('dialog')).toBeNull();
            expect(emptyBand()).toBeNull();
        });

        it('dialog dari tombol "Pindahkan…" tetap menawarkan sesi kosong walau pitanya tidak tampil', () => {
            render(<AssistantDashboard {...withEmpty()} />);

            expect(emptyBand()).toBeNull();

            act(() => panelProps.current?.onMoveRequest?.(1, card(1)));

            const rows = screen
                .getAllByRole('radio')
                .map((radio) => radio.closest('label')?.textContent ?? '');

            expect(
                rows.filter((text) => text.includes('drg. Sari')),
            ).toHaveLength(1);
        });
    });

    it('Tolak cepat membuka RejectDialog (dipakai ulang) dengan nama pasien', () => {
        render(
            <AssistantDashboard
                {...props({
                    calendar: makeCalendar({
                        columns: [
                            makeColumn({
                                sessions: [
                                    makeSession({
                                        pending_appointments: [
                                            makePendingAppointment({
                                                patient_name: 'Siti',
                                            }),
                                        ],
                                    }),
                                ],
                            }),
                        ],
                    }),
                })}
            />,
        );

        fireEvent.click(screen.getByRole('button', { name: 'Tolak Siti' }));

        expect(
            document.querySelector('[data-test="reject-dialog"]')?.textContent,
        ).toContain('Tolak pendaftaran Siti?');
    });

    it('Setujui cepat: dialog setujui (D-847) lalu POST approve berisi pilihan Kirim, preserveScroll', () => {
        render(
            <AssistantDashboard
                {...props({
                    calendar: makeCalendar({
                        columns: [
                            makeColumn({
                                sessions: [
                                    makeSession({
                                        pending_appointments: [
                                            makePendingAppointment({
                                                id: 50,
                                                patient_name: 'Siti',
                                            }),
                                        ],
                                    }),
                                ],
                            }),
                        ],
                    }),
                })}
            />,
        );

        fireEvent.click(screen.getByRole('button', { name: 'Setujui Siti' }));
        expect(post).not.toHaveBeenCalled();
        fireEvent.click(
            within(
                screen.getByRole('dialog', {
                    name: 'Setujui pendaftaran Siti?',
                }),
            ).getByRole('button', { name: 'Setujui' }),
        );

        expect(post).toHaveBeenCalledWith(
            '/staff/appointments/50/approve',
            { whatsapp_send: true },
            expect.objectContaining({ preserveScroll: true }),
        );
    });

    it('ponsel Hari tanpa dokter terpilih: hanya kolom dokter pertama yang tampil', () => {
        phone = true;
        render(
            <AssistantDashboard
                {...props({
                    calendarDoctors: [
                        { id: 7, display_name: 'drg. Rina', branches: [] },
                        { id: 8, display_name: 'drg. Sari', branches: [] },
                    ],
                    calendar: makeCalendar({
                        columns: [
                            makeColumn(),
                            makeColumn({
                                key: 'doctor-8',
                                doctor: { id: 8, display_name: 'drg. Sari' },
                            }),
                        ],
                    }),
                })}
            />,
        );

        expect(
            document.querySelector('[data-test="calendar-column-doctor-7"]'),
        ).not.toBeNull();
        expect(
            document.querySelector('[data-test="calendar-column-doctor-8"]'),
        ).toBeNull();
    });

    // R2/V5 B1: setelah kotak dilepas di tujuan sah, polling harus berjalan lagi begitu dialog ditutup atau berhasil.
    async function dropWithKeyboard(): Promise<void> {
        card(1).focus();
        fireEvent.keyDown(card(1), { key: ' ', code: 'Space' });
        act(() => {
            vi.advanceTimersByTime(1);
        });
        act(() => {
            fireEvent.keyDown(card(1), { key: 'ArrowDown', code: 'ArrowDown' });
        });
        act(() => {
            fireEvent.keyDown(card(1), { key: 'Enter', code: 'Enter' });
        });
    }

    it('B1: polling berjalan lagi setelah drag dilepas lalu dialog ditutup', async () => {
        vi.useFakeTimers();
        render(<AssistantDashboard {...props()} />);

        await dropWithKeyboard();

        expect(screen.getByRole('dialog')).toBeTruthy();

        act(() => {
            vi.advanceTimersByTime(30_000);
        });

        expect(reload).not.toHaveBeenCalled();

        fireEvent.click(screen.getByRole('button', { name: 'Kembali' }));
        act(() => {
            vi.advanceTimersByTime(10_000);
        });

        expect(reload).toHaveBeenCalledTimes(1);
    });

    it('B1: polling berjalan lagi setelah drag dilepas lalu pindah berhasil (onMoved)', async () => {
        vi.useFakeTimers();
        // Reload Inertia tiruan selesai seketika (seperti server menjawab), agar putaran berikutnya tidak menunggu.
        reload.mockImplementation(
            (options: { onSuccess?: () => void; onFinish?: () => void }) => {
                options.onSuccess?.();
                options.onFinish?.();
            },
        );
        render(<AssistantDashboard {...props()} />);

        await dropWithKeyboard();

        expect(screen.getByRole('dialog')).toBeTruthy();

        act(() => {
            moveDialogProps.current?.onMoved(undefined, { kind: 'reorder' });
        });
        // `onMoved` memuat ulang sekali; polling periodik lalu berjalan lagi.
        expect(reload).toHaveBeenCalledTimes(1);

        act(() => {
            vi.advanceTimersByTime(10_000);
        });

        expect(reload).toHaveBeenCalledTimes(2);
    });

    it('B1: polling berjalan lagi setelah drag dibatalkan dengan Esc', async () => {
        vi.useFakeTimers();
        render(<AssistantDashboard {...props()} />);

        card(1).focus();
        fireEvent.keyDown(card(1), { key: ' ', code: 'Space' });
        act(() => {
            vi.advanceTimersByTime(1);
        });
        act(() => {
            fireEvent.keyDown(card(1), { key: 'Escape', code: 'Escape' });
        });
        act(() => {
            vi.advanceTimersByTime(10_000);
        });

        expect(reload).toHaveBeenCalledTimes(1);
    });

    // R2/V5 B8 (keputusan orchestrator): panel detail tidak boleh menampilkan data basi setelah "Pindahkan" berhasil.
    it('B8: pindah sesi berhasil mengganti entri detail di tumpukan dengan id pendaftaran pengganti (detail dimuat ulang)', () => {
        render(<AssistantDashboard {...props()} />);

        fireEvent.click(card(1));
        act(() =>
            panelProps.current?.onStateChange({
                stack: [
                    { type: 'detail', appointment_id: 1 },
                    { type: 'history', appointment_id: 1 },
                ],
                trigger: card(1),
            }),
        );
        act(() => panelProps.current?.onMoveRequest(1, card(1)));
        act(() => moveDialogProps.current?.onMoved(77, rescheduled(77)));

        expect(panelProps.current?.state.stack).toEqual([
            { type: 'detail', appointment_id: 77 },
            { type: 'history', appointment_id: 77 },
        ]);
        expect(screen.queryByRole('dialog')).toBeNull();
    });

    it('B8: pindah sesi dari panel daftar sesi: entri session-list tetap, detail diganti', () => {
        render(<AssistantDashboard {...props()} />);

        act(() =>
            panelProps.current?.onStateChange({
                stack: [
                    {
                        type: 'session-list',
                        session_id: 10,
                        column_key: 'doctor-7',
                    },
                    { type: 'detail', appointment_id: 2 },
                ],
                trigger: card(2),
            }),
        );
        act(() => panelProps.current?.onMoveRequest(2, card(2)));
        act(() => moveDialogProps.current?.onMoved(88, rescheduled(88)));

        expect(panelProps.current?.state.stack).toEqual([
            { type: 'session-list', session_id: 10, column_key: 'doctor-7' },
            { type: 'detail', appointment_id: 88 },
        ]);
    });

    it('B8: urut ulang berhasil memuat ulang detail lewat token, tanpa memasang ulang panel (R2b S4)', () => {
        render(<AssistantDashboard {...props()} />);

        fireEvent.click(card(1));

        const mountsBefore = panelProps.mounts;
        const tokenBefore = panelExtra().detailReloadToken;

        act(() => panelProps.current?.onMoveRequest(1, card(1)));
        act(() =>
            moveDialogProps.current?.onMoved(undefined, { kind: 'reorder' }),
        );

        expect(panelExtra().detailReloadToken).toBe((tokenBefore ?? 0) + 1);
        expect(panelProps.mounts).toBe(mountsBefore);
        expect(panelProps.current?.state.stack).toEqual([
            { type: 'detail', appointment_id: 1 },
        ]);
    });

    it('B8: tanpa panel terbuka (dari drag) tidak ada panel yang dipasang ulang', () => {
        render(<AssistantDashboard {...props()} />);

        const mountsBefore = panelProps.mounts;
        const tokenBefore = panelExtra().detailReloadToken;

        act(() => panelProps.current?.onMoveRequest(1, card(1)));
        act(() =>
            moveDialogProps.current?.onMoved(undefined, { kind: 'reorder' }),
        );

        expect(panelProps.mounts).toBe(mountsBefore);
        expect(panelExtra().detailReloadToken).toBe(tokenBefore);
        expect(panelProps.current?.state.stack).toEqual([]);
    });

    // BR2 F1 (domains/08-assistant-calendar/ui-calendar-grid.md §3.6 "Sukses" dan §3.7 "Sukses", design/06-accessibility.md §Fokus keyboard (kriteria WCAG 2.4.3)): setelah urut ulang berhasil, kotak yang dipindah disorot
    // "Baru" dan menerima fokus.
    it('F1: urut ulang berhasil dari drag menyorot kotak "Baru" dan memfokuskannya', async () => {
        vi.useFakeTimers();
        render(<AssistantDashboard {...props()} />);

        await dropWithKeyboard();
        act(() =>
            moveDialogProps.current?.onMoved(undefined, { kind: 'reorder' }),
        );
        await act(async () => {
            vi.advanceTimersByTime(1);
        });

        expect(card(1).textContent).toContain('Baru');
        expect(document.activeElement).toBe(card(1));
        expect(screen.queryByRole('dialog')).toBeNull();
    });
});

// PK-26, D-529: tombol toolbar "{N} perlu ditangani" dan entri panel (project_doc/domains/08-assistant-calendar/ui.md §2.2, §2.11; ui-panels.md).
describe('assistant-dashboard — perlu ditangani (PK-26, D-529)', () => {
    const attentionButton = () =>
        document.querySelector<HTMLElement>(
            '[data-test="calendar-attention-button"]',
        );

    it('PK-26: tanpa prop needsAttention atau total 0 tidak ada tombol', () => {
        const { rerender } = render(<AssistantDashboard {...props()} />);

        expect(attentionButton()).toBeNull();

        rerender(
            <AssistantDashboard
                {...props({ needsAttention: needsAttention(0) })}
            />,
        );

        expect(attentionButton()).toBeNull();
    });

    it('PK-26: tombol menampilkan total (bukan hanya 5 baris) di sebelah tombol "N menunggu", urutan DOM = tampilan', () => {
        render(
            <AssistantDashboard
                {...props({
                    pendingApprovalsReminderCount: 2,
                    needsAttention: needsAttention(5, 8),
                })}
            />,
        );

        const button = attentionButton() as HTMLElement;
        const pending = document.querySelector(
            '[data-test="calendar-pending-button"]',
        ) as HTMLElement;

        expect(button.textContent).toBe('8 perlu ditangani');
        expect(button.getAttribute('aria-label')).toBe(
            '8 hal perlu ditangani, buka daftar',
        );
        expect(
            pending.compareDocumentPosition(button) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
    });

    it('PK-26: klik tombol membuka entri needs-attention dengan tombol sebagai pemicu fokus-kembali; panel menerima props terbaru', () => {
        render(
            <AssistantDashboard
                {...props({ needsAttention: needsAttention(2) })}
            />,
        );

        const button = attentionButton() as HTMLElement;

        fireEvent.click(button);

        expect(panelProps.current?.state.stack).toEqual([
            { type: 'needs-attention' },
        ]);
        expect(panelProps.current?.state.trigger).toBe(button);
        expect(panelProps.current?.needsAttention?.sessions?.rows).toHaveLength(
            2,
        );
    });

    it('PK-26: "Buka tanggal" mengunjungi kalender pada tanggal sesi dan dokter itu lalu menutup panel', () => {
        render(
            <AssistantDashboard
                {...props({ needsAttention: needsAttention(1) })}
            />,
        );
        fireEvent.click(attentionButton() as HTMLElement);

        act(() => {
            panelProps.current?.onOpenAttentionDate?.(needsAttentionRow(1));
        });

        expect(get).toHaveBeenCalledTimes(1);
        const url = new URL(get.mock.calls[0][0] as string, 'http://x');

        expect(url.pathname).toBe('/staff/dashboard');
        expect(Object.fromEntries(url.searchParams)).toEqual({
            date: '2036-11-12',
            doctor_id: '7',
        });
        expect(get.mock.calls[0][2]).toMatchObject({
            preserveScroll: true,
            replace: true,
        });
        expect(panelProps.current?.state.stack).toEqual([]);
    });

    it('PK-26: tombol tidak menggeser pita sesi: toolbar tidak menambah baris di luar baris yang sudah ada', () => {
        const { rerender } = render(<AssistantDashboard {...props()} />);
        const before = document.querySelectorAll(
            '[data-test="calendar-toolbar"] > div',
        ).length;

        rerender(
            <AssistantDashboard
                {...props({ needsAttention: needsAttention(1) })}
            />,
        );

        expect(
            document.querySelectorAll('[data-test="calendar-toolbar"] > div')
                .length,
        ).toBe(before);
    });
});

// Harapan: project_doc/domains/08-assistant-calendar/ui.md §2.2 (jumlah tombol toolbar "N perlu ditangani" = jumlah kedua jenis; tanpa
// prop atau entri RELOAD_ONLY baru) dan 04-booking/ui.md §2.7 butir 1a (PK-38, D-698).
describe('assistant-dashboard — perlu ditangani jenis 2 (PK-38, D-698)', () => {
    const attentionButton = () =>
        document.querySelector<HTMLElement>(
            '[data-test="calendar-attention-button"]',
        );

    it('PK-38, D-698: tombol menampilkan jumlah total kedua jenis', () => {
        render(
            <AssistantDashboard
                {...props({
                    needsAttention: {
                        ...needsAttention(2, 3),
                        ...needsAttentionAppointments(1, 4),
                    },
                })}
            />,
        );

        expect(attentionButton()?.textContent).toBe('7 perlu ditangani');
    });

    it('PK-38, D-698: hanya jenis 2 (tanpa kunci sessions) tetap memunculkan tombol, bukan galat', () => {
        render(
            <AssistantDashboard
                {...props({ needsAttention: needsAttentionAppointments(2) })}
            />,
        );

        expect(attentionButton()?.textContent).toBe('2 perlu ditangani');
    });

    it('PK-38, D-698: kedua jenis kosong menyembunyikan tombol', () => {
        render(
            <AssistantDashboard
                {...props({
                    needsAttention: {
                        ...needsAttention(0),
                        ...needsAttentionAppointments(0),
                    },
                })}
            />,
        );

        expect(attentionButton()).toBeNull();
    });
});
