import { act, cleanup, fireEvent, render } from '@testing-library/react';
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
} from '@/components/assistant-calendar/calendar-fixtures';
import { CalendarGrid } from '@/components/assistant-calendar/calendar-grid';
import type {
    AssistantCalendar,
    CalendarSession,
    CalendarView,
} from '@/types/assistant-calendar';

// Harapan: keputusan user D-328 (2 Des 2026): sesi kosong (tanpa satu kotak pun: janji temu tampil + pending) tidak tampil;
// saat drag, sesi kosong yang tujuan sah (`isValidTarget`) muncul samar sebagai pita tujuan lalu hilang lagi saat batal; sesi
// berisi pending saja atau pasien berstatus akhir tetap tampil; pita yang sudah tampil tidak bergeser/berubah lebar; celah
// "Tidak tersedia" tidak menganggap sesi kosong sebagai celah (sesi tetap sesi, hanya tidak digambar); kolom yang semua
// sesinya kosong tetap tampil. Rancangan pelaksanaan disetujui orchestrator (`msg_4276bed5aeee`): pita tujuan tetap samar
// selama dialog Pindahkan terbuka. D-329 (keputusan orchestrator turunan D-328, R3-REVIEW): garis pita samar putus-putus
// `--input` 1px di semua sisi; lajur saat diam hanya dari sesi yang tampil (pita berisi lebar penuh), saat drag dari semua
// pita yang dirender; pada pindah sesi sukses pita tujuan tetap ditahan sampai kalender baru tiba (tanpa kedip), batal =
// lepas seketika. design/04 §14.4, §14.11; design/07 §5a.
let phone = false;

beforeEach(() => {
    phone = false;
    vi.useFakeTimers();
    vi.stubGlobal('matchMedia', () => ({
        matches: phone,
        addEventListener: () => {},
        removeEventListener: () => {},
    }));
});

afterEach(() => {
    if (vi.isFakeTimers()) {
        act(() => {
            vi.runOnlyPendingTimers();
        });
    }

    cleanup();
    vi.useRealTimers();
    vi.unstubAllGlobals();
});

type GridProps = Parameters<typeof CalendarGrid>[0];

function gridProps(
    calendar: AssistantCalendar,
    overrides: Partial<GridProps> = {},
): GridProps {
    return {
        calendar,
        view: 'day' satisfies CalendarView,
        openAppointmentId: null,
        newAppointmentIds: new Set(),
        onOpenAppointment: vi.fn(),
        onOpenWalkIn: vi.fn(),
        onOpenSessionList: vi.fn(),
        onReject: vi.fn(),
        onChanged: vi.fn(),
        onMoveRequest: vi.fn(),
        onDraggingChange: vi.fn(),
        movingAppointmentId: null,
        pendingFocusId: null,
        onPendingFocus: vi.fn(),
        ...overrides,
    };
}

function renderGrid(
    calendar: AssistantCalendar,
    overrides: Partial<GridProps> = {},
) {
    const props = gridProps(calendar, overrides);
    const view = render(<CalendarGrid {...props} />);

    return { props, rerender: view.rerender };
}

const band = (id: number): HTMLElement | null =>
    document.querySelector<HTMLElement>(`[data-test="calendar-session-${id}"]`);
const card = (id: number): HTMLElement =>
    document.querySelector<HTMLElement>(
        `[data-test="calendar-card-${id}"]`,
    ) as HTMLElement;
const slot = (element: HTMLElement, name: '--slot-top' | '--slot-height') =>
    element.style.getPropertyValue(name);

/** Spasi pada kotak + majukan timer sensor dan penyangga tombol awal (pola `calendar-grid-drag.test.tsx`). */
function pickUp(id: number): void {
    card(id).focus();
    fireEvent.keyDown(card(id), { key: ' ', code: 'Space' });
    act(() => {
        vi.advanceTimersByTime(1);
    });
}

function press(code: string, key = code): void {
    act(() => {
        fireEvent.keyDown(document.activeElement ?? document, { code, key });
    });
}

const filled = (overrides: Partial<CalendarSession> = {}): CalendarSession =>
    makeSession({
        appointments: [
            makeAppointment({ id: 1, queue_number: 1, patient_name: 'Ani' }),
            makeAppointment({ id: 2, queue_number: 2, patient_name: 'Budi' }),
        ],
        ...overrides,
    });

/** Sesi kosong (tanpa janji temu dan pending), walk-in tersedia: dulu memuat area "Daftarkan". */
const empty = (overrides: Partial<CalendarSession> = {}): CalendarSession =>
    makeSession({
        filled_capacity: 0,
        remaining_capacity: 5,
        appointments: [],
        pending_appointments: [],
        ...overrides,
    });

describe('D-328 — sesi kosong tidak tampil saat diam', () => {
    const calendar = makeCalendar({
        columns: [
            makeColumn({
                sessions: [
                    filled(),
                    empty({ id: 20, start_minute: 780, end_minute: 900 }),
                ],
            }),
        ],
    });

    it('Hari desktop: pita sesi kosong tidak dirender (tanpa pita, label, "Daftarkan", chip); sesi berisi tetap', () => {
        renderGrid(calendar);

        expect(band(10)).not.toBeNull();
        expect(band(20)).toBeNull();
        expect(
            document.querySelector('[data-test="calendar-session-label-20"]'),
        ).toBeNull();
        expect(
            document.querySelector('[data-test="calendar-session-chip-20"]'),
        ).toBeNull();
        // Jalur walk-in ("Daftarkan" atau chip) hanya ada di pita yang tampil.
        const walkIn = [
            ...document.querySelectorAll<HTMLElement>(
                '[data-test="calendar-free-space"], [data-test^="calendar-session-chip-"]',
            ),
        ];

        expect(walkIn.length).toBeGreaterThan(0);
        expect(
            walkIn.every(
                (element) =>
                    element.closest('[data-test^="calendar-session-"]') ===
                    band(10),
            ),
        ).toBe(true);
    });

    it('ponsel: sesi kosong juga tidak dirender', () => {
        phone = true;
        renderGrid(calendar);

        expect(band(10)).not.toBeNull();
        expect(band(20)).toBeNull();
    });

    it('Minggu: sesi kosong tidak dirender di kolom harinya', () => {
        renderGrid(
            makeCalendar({
                columns: [
                    makeColumn({ key: '2026-11-30', sessions: [filled()] }),
                    makeColumn({
                        key: '2026-12-01',
                        date: '2026-12-01',
                        sessions: [empty({ id: 21, local_date: '2026-12-01' })],
                    }),
                ],
            }),
            { view: 'week' },
        );

        expect(band(10)).not.toBeNull();
        expect(band(21)).toBeNull();
    });

    it('sesi kosong yang sudah lewat juga tidak dirender', () => {
        renderGrid(
            makeCalendar({
                columns: [
                    makeColumn({
                        sessions: [
                            filled(),
                            empty({
                                id: 22,
                                start_minute: 780,
                                end_minute: 840,
                                state: 'closed',
                                state_label: 'Selesai',
                                is_finished: true,
                                walk_in: {
                                    available: false,
                                    reason: 'Sesi sudah selesai.',
                                },
                                move_target: {
                                    available: false,
                                    reason: 'Sesi sudah selesai.',
                                },
                            }),
                        ],
                    }),
                ],
            }),
        );

        expect(band(22)).toBeNull();
        expect(document.body.textContent).not.toContain('Sesi sudah selesai.');
    });

    it('sesi yang hanya berisi pendaftaran menunggu tetap tampil', () => {
        renderGrid(
            makeCalendar({
                columns: [
                    makeColumn({
                        sessions: [
                            empty({
                                id: 23,
                                pending_appointments: [
                                    makePendingAppointment({ id: 50 }),
                                ],
                            }),
                        ],
                    }),
                ],
            }),
        );

        expect(band(23)).not.toBeNull();
        expect(card(50)).not.toBeNull();
    });

    it('sesi berisi pasien berstatus akhir (Selesai, Tidak hadir) tetap tampil', () => {
        renderGrid(
            makeCalendar({
                columns: [
                    makeColumn({
                        sessions: [
                            empty({
                                id: 24,
                                appointments: [
                                    makeAppointment({
                                        id: 5,
                                        status: 'completed',
                                        status_label: 'Selesai',
                                        can_drag: false,
                                        can_reorder: false,
                                        can_reschedule: false,
                                    }),
                                    makeAppointment({
                                        id: 6,
                                        queue_number: 2,
                                        status: 'no_show',
                                        status_label: 'Tidak Hadir',
                                        can_drag: false,
                                        can_reorder: false,
                                        can_reschedule: false,
                                    }),
                                ],
                            }),
                        ],
                    }),
                ],
            }),
        );

        expect(band(24)).not.toBeNull();
        expect(card(5)).not.toBeNull();
        expect(card(6)).not.toBeNull();
    });

    it('area sesi kosong berlatar biasa: celah "Tidak tersedia" hanya di luar semua sesi, tanpa "Tidak ada sesi"', () => {
        // Sumbu 08–17; sesi kosong 09–12 → celah 08–09 dan 12–17 saja (sesi tetap sesi, hanya tidak digambar).
        // D-378 (c): Hari kini menghitung sumbu dari sesi kolom (09–12 di fixture ini); sumbu server 08–17 dipakai Minggu, jadi
        // celah/posisi relatif sumbu server diuji di Minggu (logika celah dan posisi sama di kedua tampilan).
        renderGrid(
            makeCalendar({
                columns: [makeColumn({ sessions: [empty()] })],
            }),
            { view: 'week' },
        );

        const gaps = [
            ...document.querySelectorAll<HTMLElement>(
                '[data-test="calendar-gap-unavailable"]',
            ),
        ].map((gap) => [slot(gap, '--slot-top'), slot(gap, '--slot-height')]);

        expect(gaps).toEqual([
            [
                'calc(0 * var(--calendar-hour-height) / 60)',
                'calc(60 * var(--calendar-hour-height) / 60)',
            ],
            [
                'calc(240 * var(--calendar-hour-height) / 60)',
                'calc(300 * var(--calendar-hour-height) / 60)',
            ],
        ]);
        expect(
            document.querySelector('[data-test="calendar-gap-no-session"]'),
        ).toBeNull();
        expect(
            document.querySelector('[data-test="calendar-gap-leave"]'),
        ).toBeNull();
    });

    it('kolom dokter yang semua sesinya kosong tetap tampil (header + kolom) tanpa teks baru', () => {
        renderGrid(
            makeCalendar({
                columns: [
                    makeColumn({ sessions: [filled()] }),
                    makeColumn({
                        key: 'doctor-8',
                        doctor: { id: 8, display_name: 'drg. Sari' },
                        sessions: [
                            empty({
                                id: 11,
                                doctor_id: 8,
                                doctor_name: 'drg. Sari',
                            }),
                        ],
                    }),
                ],
            }),
        );

        const column = document.querySelector<HTMLElement>(
            '[data-test="calendar-column-doctor-8"]',
        );

        expect(
            document.querySelector(
                '[data-test="calendar-column-header-doctor-8"]',
            ),
        ).not.toBeNull();
        expect(column).not.toBeNull();
        expect(band(11)).toBeNull();
        // Isi kolom hanya garis jam dan chip celah yang sudah ada ("Tidak tersedia").
        expect(column?.textContent?.replaceAll('Tidak tersedia', '')).toBe('');
    });

    it('roving tabindex: satu perhentian Tab, panah kanan melewati kolom yang semua sesinya kosong', () => {
        renderGrid(
            makeCalendar({
                columns: [
                    makeColumn({ sessions: [filled()] }),
                    makeColumn({
                        key: 'doctor-8',
                        doctor: { id: 8, display_name: 'drg. Sari' },
                        sessions: [empty({ id: 11, doctor_id: 8 })],
                    }),
                    makeColumn({
                        key: 'doctor-9',
                        doctor: { id: 9, display_name: 'drg. Tono' },
                        sessions: [
                            makeSession({
                                id: 12,
                                doctor_id: 9,
                                appointments: [
                                    makeAppointment({
                                        id: 9,
                                        patient_name: 'Citra',
                                    }),
                                ],
                            }),
                        ],
                    }),
                ],
            }),
        );

        const frame = document.querySelector<HTMLElement>(
            '[data-test="calendar-frame"]',
        ) as HTMLElement;
        const tabbable = [
            ...frame.querySelectorAll<HTMLElement>('button, [tabindex]'),
        ].filter((element) => element.tabIndex >= 0);

        // Kotak aktif + chip "Daftarkan" pita yang tampil saja; sesi kosong tidak menambah perhentian.
        expect(
            tabbable.filter((element) =>
                element.dataset.test?.startsWith('calendar-card-'),
            ),
        ).toEqual([card(1)]);
        expect(
            tabbable.some((element) =>
                element.closest('[data-test="calendar-session-11"]'),
            ),
        ).toBe(false);

        card(1).focus();
        fireEvent.keyDown(card(1), { key: 'ArrowRight' });

        expect(document.activeElement).toBe(card(9));
        expect(card(9).tabIndex).toBe(0);
        expect(card(1).tabIndex).toBe(-1);
    });
});

describe('D-328 — sesi kosong muncul samar saat drag', () => {
    const twoDoctors = (emptyOverrides: Partial<CalendarSession> = {}) =>
        makeCalendar({
            columns: [
                makeColumn({ sessions: [filled()] }),
                makeColumn({
                    key: 'doctor-8',
                    doctor: { id: 8, display_name: 'drg. Sari' },
                    sessions: [
                        empty({
                            id: 11,
                            doctor_id: 8,
                            doctor_name: 'drg. Sari',
                            start_minute: 780,
                            end_minute: 840,
                            starts_at: '2026-11-30T06:00:00.000000Z',
                            ends_at: '2026-11-30T07:00:00.000000Z',
                            ...emptyOverrides,
                        }),
                        empty({
                            id: 12,
                            doctor_id: 8,
                            doctor_name: 'drg. Sari',
                            start_minute: 900,
                            end_minute: 960,
                            starts_at: '2026-11-30T08:00:00.000000Z',
                            ends_at: '2026-11-30T09:00:00.000000Z',
                            move_target: {
                                available: false,
                                reason: 'Sesi sudah ditutup.',
                            },
                        }),
                    ],
                }),
            ],
        });

    // D-360/D-368: sesi kosong saat drag = slot putus-putus 1px --input tanpa latar (sama gaya slot hover).
    it('Spasi mengambil: sesi kosong sah muncul samar (putus-putus --input 1px semua sisi, tanpa latar, label jam · 0/5, tanpa "Daftarkan"); yang tidak sah tetap tersembunyi', () => {
        renderGrid(twoDoctors());

        expect(band(11)).toBeNull();

        pickUp(1);

        const target = band(11) as HTMLElement;

        expect(target).not.toBeNull();
        expect(target.className).toContain('border-dashed');
        // D-329: garis `--input` 1px di semua sisi (tanpa garis kiri 2px pita biasa, tanpa `--border`).
        expect(target.className.split(' ')).toContain('border');
        expect(target.className).toContain('border-input');
        expect(target.className).not.toContain('border-l-2');
        expect(target.className).not.toContain('border-border');
        expect(target.className).not.toMatch(/(?:^|\s)bg-/);
        expect(target.className).toContain('rounded-sm');
        expect(target.className).not.toContain('opacity');
        expect(
            document.querySelector('[data-test="calendar-session-label-11"]')
                ?.textContent,
        ).toBe('13.00–14.00 · 0/5');
        expect(target.querySelector('button')).toBeNull();
        expect(target.getAttribute('aria-label')).toContain(
            'Sesi 13.00–14.00 WIB, drg. Sari',
        );
        // Tujuan tidak sah (sesi ditutup) tidak dimunculkan.
        expect(band(12)).toBeNull();
    });

    it('panah kanan sampai ke sesi kosong (cincin + --primary-soft, teks hantu), Enter = permintaan pindah ke sesi itu', () => {
        const { props } = renderGrid(twoDoctors());

        pickUp(1);
        press('ArrowRight');

        const target = band(11) as HTMLElement;

        expect(target.className).toContain('ring-2');
        expect(target.className).toContain('ring-primary');
        expect(target.className).toContain('bg-primary-soft');
        expect(target.className).not.toContain('bg-card');
        // Pengumuman gerak `@dnd-kit` butuh ukuran nyata (jsdom 0×0), jadi diuji di Browser; di sini teks hantu dari keadaan drag.
        expect(document.body.textContent).toContain(
            'Pindah ke 13.00–14.00 WIB (sisa 5)',
        );

        press('Enter');

        expect(props.onMoveRequest).toHaveBeenCalledWith(
            expect.objectContaining({
                appointment: expect.objectContaining({ id: 1 }),
                intent: { kind: 'reschedule', target_session_id: 11 },
            }),
        );
    });

    it('Esc membatalkan: sesi kosong hilang lagi', () => {
        renderGrid(twoDoctors());

        pickUp(1);
        press('ArrowRight');
        press('Escape');

        expect(band(11)).toBeNull();
    });

    it('lepas di sesi kosong: pita tujuan tetap samar selama dialog Pindahkan terbuka, hilang saat dialog ditutup', () => {
        const calendar = twoDoctors();
        const { props, rerender } = renderGrid(calendar);

        pickUp(1);
        press('ArrowRight');
        press('Enter');

        rerender(<CalendarGrid {...props} movingAppointmentId={1} />);

        expect(band(11)).not.toBeNull();
        expect(band(11)?.className).toContain('border-dashed');
        expect(band(11)?.className).not.toContain('ring-primary');
        expect(band(12)).toBeNull();

        rerender(<CalendarGrid {...props} movingAppointmentId={null} />);

        expect(band(11)).toBeNull();
    });

    it('pindah sesi sukses: pita tujuan tetap ditahan setelah dialog tertutup sampai kalender baru tiba (tanpa kedip) [D-329]', () => {
        const calendar = twoDoctors();
        const { props, rerender } = renderGrid(calendar);

        pickUp(1);
        press('ArrowRight');
        press('Enter');

        rerender(<CalendarGrid {...props} movingAppointmentId={1} />);

        // Sukses (halaman): dialog ditutup dan kotak pengganti 99 menunggu reload (`pendingFocusId`) pada render yang sama.
        rerender(
            <CalendarGrid
                {...props}
                movingAppointmentId={null}
                pendingFocusId={99}
            />,
        );

        expect(band(11)).not.toBeNull();
        expect(band(11)?.className).toContain('border-dashed');

        // Kalender baru tiba: sesi 11 berisi pengganti → pita biasa (bukan samar), tanpa pernah hilang.
        const reloaded = makeCalendar({
            columns: [
                calendar.columns[0],
                {
                    ...calendar.columns[1],
                    sessions: calendar.columns[1].sessions.map((session) =>
                        session.id === 11
                            ? {
                                  ...session,
                                  filled_capacity: 1,
                                  remaining_capacity: 4,
                                  appointments: [
                                      makeAppointment({
                                          id: 99,
                                          patient_name: 'Ani',
                                      }),
                                  ],
                              }
                            : session,
                    ),
                },
            ],
        });

        rerender(
            <CalendarGrid
                {...props}
                calendar={reloaded}
                movingAppointmentId={null}
                pendingFocusId={99}
            />,
        );

        expect(band(11)).not.toBeNull();
        expect(band(11)?.className).not.toContain('border-dashed');
        expect(card(99)).not.toBeNull();
        expect(band(12)).toBeNull();
    });

    it('pindah sesi sukses lalu sesi tujuan tetap kosong setelah kalender baru (fokus selesai): pita tidak lagi ditahan [D-329]', () => {
        const calendar = twoDoctors();
        const { props, rerender } = renderGrid(calendar);

        pickUp(1);
        press('ArrowRight');
        press('Enter');
        rerender(<CalendarGrid {...props} movingAppointmentId={1} />);
        rerender(
            <CalendarGrid
                {...props}
                movingAppointmentId={null}
                pendingFocusId={99}
            />,
        );

        expect(band(11)).not.toBeNull();

        rerender(
            <CalendarGrid
                {...props}
                movingAppointmentId={null}
                pendingFocusId={null}
            />,
        );

        expect(band(11)).toBeNull();
    });

    it('kotak tanpa can_reschedule (Menunggu): sesi kosong lain tidak sah, tetap tersembunyi', () => {
        renderGrid(
            makeCalendar({
                columns: [
                    makeColumn({
                        sessions: [
                            makeSession({
                                appointments: [
                                    makeAppointment({
                                        id: 1,
                                        status: 'waiting',
                                        status_label: 'Menunggu',
                                        can_reschedule: false,
                                    }),
                                    makeAppointment({ id: 2, queue_number: 2 }),
                                ],
                            }),
                        ],
                    }),
                    makeColumn({
                        key: 'doctor-8',
                        doctor: { id: 8, display_name: 'drg. Sari' },
                        sessions: [empty({ id: 11, doctor_id: 8 })],
                    }),
                ],
            }),
        );

        pickUp(1);

        expect(band(11)).toBeNull();
    });

    it('lajur [D-329]: diam = pita berisi lebar penuh walau ada sesi kosong beririsan; drag = berbagi lajur dengan pita samar; batal = lebar penuh lagi', () => {
        const calendar = makeCalendar({
            columns: [
                makeColumn({
                    sessions: [
                        filled({ start_minute: 540, end_minute: 720 }),
                        empty({ id: 13, start_minute: 600, end_minute: 780 }),
                    ],
                }),
            ],
        });
        const layout = () => ({
            band: band(10)?.className,
            top: slot(band(10) as HTMLElement, '--slot-top'),
            height: slot(band(10) as HTMLElement, '--slot-height'),
        });

        renderGrid(calendar);

        const atRest = layout();

        // Lajur saat diam hanya dari sesi yang tampil: sesi kosong tersembunyi tidak menyita separuh kolom.
        expect(atRest.band).toContain('w-full');
        expect(atRest.band).toContain('left-0');
        expect(atRest.band).not.toContain('w-1/2');
        expect(band(13)).toBeNull();

        pickUp(1);

        // Saat drag lajur dari semua pita yang dirender (termasuk pita samar): keduanya berbagi kolom.
        expect(band(10)?.className).toContain('w-1/2');
        expect(band(10)?.className).toContain('left-0');
        expect(band(13)?.className).toContain('w-1/2');
        expect(band(13)?.className).toContain('left-1/2');
        expect(slot(band(10) as HTMLElement, '--slot-top')).toBe(atRest.top);
        expect(slot(band(10) as HTMLElement, '--slot-height')).toBe(
            atRest.height,
        );

        press('Escape');

        expect(band(13)).toBeNull();
        expect(layout()).toEqual(atRest);
    });
});
