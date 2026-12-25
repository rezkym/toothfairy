import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import {
    dropDurationMs,
    dropIntent,
    keyboardStops,
    nextKeyboardState,
    sessionBoxes,
} from '@/components/assistant-calendar/calendar-drag';
import type { DragState } from '@/components/assistant-calendar/calendar-drag';
import {
    makeAppointment,
    makeColumn,
    makePendingAppointment,
    makeSession,
} from '@/test-support/assistant-calendar/calendar-fixtures';

// Harapan: domains/08-assistant-calendar/ui-calendar-grid.md §3.6 (tujuan sah/terlarang, sesi sama = urut ulang, sesi lain = akhir antrean), domains/08-assistant-calendar/backend.md §1
// (`ordered_appointment_ids` lengkap hanya id Terdaftar/Menunggu/Terlambat), D-316 (3)/(f), D-317 (i), design/06-accessibility.md §Kalender asisten
// (atas/bawah = urutan, kiri/kanan = sesi; terlarang dilewati), design/02-design-tokens-ukuran.md §7.5 (`--motion-drop-duration`, reduced motion 0).
afterEach(() => vi.unstubAllGlobals());

const a1 = makeAppointment({ id: 1, queue_number: 1, sort_order: 1 });
const a2 = makeAppointment({ id: 2, queue_number: 2, sort_order: 2 });
const done = makeAppointment({
    id: 3,
    queue_number: 3,
    sort_order: 3,
    status: 'completed',
    status_label: 'Selesai',
    can_reorder: false,
    can_reschedule: false,
    can_drag: false,
});
const a4 = makeAppointment({ id: 4, queue_number: 4, sort_order: 4 });
const source = makeSession({ id: 10, appointments: [a4, done, a2, a1] });
const open = makeSession({ id: 11, start_minute: 780, end_minute: 840 });
const full = makeSession({
    id: 12,
    start_minute: 840,
    end_minute: 900,
    move_target: { available: false, reason: 'Kuota penuh.' },
});
const otherDoctor = makeSession({ id: 20 });
const columns = [
    makeColumn({ sessions: [full, source, open] }),
    makeColumn({ key: 'doctor-8', sessions: [otherDoctor] }),
];

function state(overrides: Partial<DragState> = {}): DragState {
    return {
        appointment: a1,
        source: { columnKey: 'doctor-7', session: source },
        over: { columnKey: 'doctor-7', session: source },
        position: 0,
        keyboard: true,
        ...overrides,
    };
}

describe('sessionBoxes — urutan kotak pita (D-317 (i), D-313 (ii))', () => {
    it('berantrean urut sort_order lalu id, lalu menunggu urut submitted_at lalu id', () => {
        const session = makeSession({
            appointments: [
                makeAppointment({ id: 9, sort_order: 2 }),
                makeAppointment({ id: 8, sort_order: 2 }),
                makeAppointment({ id: 7, sort_order: 1 }),
            ],
            pending_appointments: [
                makePendingAppointment({
                    id: 31,
                    submitted_at: '2026-11-30T02:00:00.000000Z',
                }),
                makePendingAppointment({
                    id: 30,
                    submitted_at: '2026-11-30T02:00:00.000000Z',
                }),
                makePendingAppointment({
                    id: 29,
                    submitted_at: '2026-11-30T03:00:00.000000Z',
                }),
            ],
        });

        expect(sessionBoxes(session).map((box) => box.id)).toEqual([
            7, 8, 9, 30, 31, 29,
        ]);
    });
});

describe('dropIntent — arti lepas (D-316 (2))', () => {
    it('sesi sama, posisi berubah: urut ulang dengan id can_reorder lengkap (Selesai tidak dikirim)', () => {
        expect(dropIntent(state({ position: 2 }))).toEqual({
            kind: 'reorder',
            session_id: 10,
            ordered_appointment_ids: [2, 1, 4],
        });
    });

    it('sesi sama, posisi tidak berubah: tanpa dialog (null)', () => {
        expect(dropIntent(state({ position: 0 }))).toBeNull();
    });

    it('sesi lain yang menerima pindahan: reschedule ke sesi itu', () => {
        expect(
            dropIntent(
                state({
                    over: { columnKey: 'doctor-8', session: otherDoctor },
                }),
            ),
        ).toEqual({ kind: 'reschedule', target_session_id: 20 });
    });

    it('tujuan terlarang (penuh) atau di luar pita: null', () => {
        expect(
            dropIntent(
                state({ over: { columnKey: 'doctor-7', session: full } }),
            ),
        ).toBeNull();
        expect(dropIntent(state({ over: null }))).toBeNull();
    });

    it('Menunggu (can_reschedule false) ke sesi lain: terlarang; di sesinya sendiri boleh', () => {
        const waiting = makeAppointment({
            id: 1,
            sort_order: 1,
            status: 'waiting',
            can_reschedule: false,
        });

        expect(
            dropIntent(
                state({
                    appointment: waiting,
                    over: { columnKey: 'doctor-7', session: open },
                }),
            ),
        ).toBeNull();
        expect(
            dropIntent(state({ appointment: waiting, position: 1 })),
        ).toEqual({
            kind: 'reorder',
            session_id: 10,
            ordered_appointment_ids: [2, 1, 4],
        });
    });

    it('sesi asal tanpa izin urut ulang (can_reorder sesi false): urut ulang terlarang', () => {
        const locked = { ...source, can_reorder: false };

        expect(
            dropIntent(
                state({
                    source: { columnKey: 'doctor-7', session: locked },
                    over: { columnKey: 'doctor-7', session: locked },
                    position: 2,
                }),
            ),
        ).toBeNull();
    });
});

describe('keyboard: atas/bawah = urutan, kiri/kanan = sesi (design/06-accessibility.md §Kalender asisten)', () => {
    it('berhenti kiri/kanan hanya pita asal + tujuan sah, urut kolom lalu jam; terlarang dilewati', () => {
        expect(
            keyboardStops(columns, state()).map(
                (stop) => `${stop.columnKey}:${stop.session.id}`,
            ),
        ).toEqual(['doctor-7:10', 'doctor-7:11', 'doctor-8:20']);
    });

    it('panah bawah/atas mengubah posisi, dibatasi kotak yang tampil', () => {
        const down = nextKeyboardState(state(), 'ArrowDown', columns, 3);

        expect(down?.position).toBe(1);
        expect(
            nextKeyboardState(state({ position: 2 }), 'ArrowDown', columns, 3),
        ).toBeNull();
        expect(nextKeyboardState(state(), 'ArrowUp', columns, 3)).toBeNull();
    });

    it('panah kanan pindah ke pita sah berikutnya; atas/bawah di pita lain tidak berlaku', () => {
        const right = nextKeyboardState(state(), 'ArrowRight', columns, 3);

        expect(right?.over?.session.id).toBe(11);
        expect(
            nextKeyboardState(right as DragState, 'ArrowDown', columns, 3),
        ).toBeNull();

        const further = nextKeyboardState(
            right as DragState,
            'ArrowRight',
            columns,
            3,
        );

        expect(further?.over?.columnKey).toBe('doctor-8');
        expect(
            nextKeyboardState(further as DragState, 'ArrowRight', columns, 3),
        ).toBeNull();
    });

    it('panah kiri dari pita lain kembali ke pita asal dengan posisi awal', () => {
        const back = nextKeyboardState(
            state({
                over: { columnKey: 'doctor-7', session: open },
                position: 2,
            }),
            'ArrowLeft',
            columns,
            3,
        );

        expect(back?.over?.session.id).toBe(10);
        expect(back?.position).toBe(0);
    });
});

describe('dropDurationMs — token --motion-drop-duration (design/02-design-tokens-ukuran.md §7.5)', () => {
    it('membaca token saat jalan; cadangan 200 bila tidak terbaca', () => {
        vi.stubGlobal('matchMedia', () => ({ matches: false }));
        document.documentElement.style.setProperty(
            '--motion-drop-duration',
            '150ms',
        );

        expect(dropDurationMs()).toBe(150);

        document.documentElement.style.removeProperty('--motion-drop-duration');

        expect(dropDurationMs()).toBe(200);
    });

    it('prefers-reduced-motion: 0', () => {
        vi.stubGlobal('matchMedia', () => ({ matches: true }));

        expect(dropDurationMs()).toBe(0);
    });
});
