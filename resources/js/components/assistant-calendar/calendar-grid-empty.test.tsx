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
// sesinya kosong tetap tampil. Rancangan pelaksanaan disetujui orchestrator (`msg_4276bed5aeee`): lajur dihitung dari semua
// sesi; pita tujuan tetap samar selama dialog Pindahkan terbuka. design/04 §14.4, §14.11; design/07 §5a.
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
        renderGrid(
            makeCalendar({
                columns: [makeColumn({ sessions: [empty()] })],
            }),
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

    it('Spasi mengambil: sesi kosong sah muncul samar (putus-putus --border, latar --card, label jam · 0/5, tanpa "Daftarkan"); yang tidak sah tetap tersembunyi', () => {
        renderGrid(twoDoctors());

        expect(band(11)).toBeNull();

        pickUp(1);

        const target = band(11) as HTMLElement;

        expect(target).not.toBeNull();
        expect(target.className).toContain('border-dashed');
        expect(target.className).toContain('border-border');
        expect(target.className).toContain('bg-card');
        expect(target.className).not.toContain('bg-primary-soft');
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

    it('pita dan kotak yang tampil tidak bergeser atau berubah lebar saat sesi kosong beririsan muncul dan hilang', () => {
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
            cards: [card(1).className, card(2).className],
        });

        renderGrid(calendar);

        const atRest = layout();

        // Lajur dihitung dari semua sesi (termasuk yang kosong): sesi tampil sudah setengah lebar saat diam.
        expect(atRest.band).toContain('w-1/2');
        expect(atRest.band).toContain('left-0');
        expect(band(13)).toBeNull();

        pickUp(1);

        expect(band(13)?.className).toContain('w-1/2');
        expect(band(13)?.className).toContain('left-1/2');
        expect(layout()).toEqual({
            ...atRest,
            cards: [expect.any(String), atRest.cards[1]],
        });

        press('Escape');

        expect(band(13)).toBeNull();
        expect(layout().band).toBe(atRest.band);
    });
});
