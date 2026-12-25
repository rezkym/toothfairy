import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
    waitFor,
} from '@testing-library/react';
import userEvent from '@testing-library/user-event';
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
} from '@/test-support/assistant-calendar/calendar-fixtures';
import { CalendarGrid } from '@/components/assistant-calendar/calendar-grid';
import type { AssistantCalendar } from '@/types/assistant-calendar';

// Harapan: domains/08-assistant-calendar/ui-calendar-grid.md §3.6 (drag: Spasi ambil, panah atas/bawah urutan, kiri/kanan sesi, Enter lepas → dialog, Esc/Tab batal,
// Enter pada kotak diam = buka panel; hanya `can_drag`), design/06-accessibility.md §Kalender asisten (wajib test: Spasi tidak membuka panel, Enter tidak
// memulai drag, Tab membatalkan) dan domains/08-assistant-calendar/ui.md §4 (teks pengumuman), domains/08-assistant-calendar/ui.md §5 (polling dijeda selama drag).
// Timer palsu (R2b W1): penyangga tombol awal (F4) dan pendengar sensor `@dnd-kit` memakai `setTimeout(0)`; test memajukan
// timer secara pasti alih-alih menunggu jeda nyata.
beforeEach(() => {
    vi.useFakeTimers();
    vi.stubGlobal('matchMedia', () => ({
        matches: false,
        addEventListener: () => {},
        removeEventListener: () => {},
    }));
});

afterEach(() => {
    // Lepas tombol yang masih tertahan dan pendengar dokumen sensor sebelum test berikutnya.
    if (vi.isFakeTimers()) {
        act(() => {
            vi.runOnlyPendingTimers();
        });
    }

    cleanup();
    vi.useRealTimers();
    vi.unstubAllGlobals();
});

/** Lebih panjang dari animasi kembali hantu (`--motion-drop-duration` 200ms, design/02-design-tokens-ukuran.md §7.5). */
const DROP_ANIMATION_MS = 250;

/** Jalankan semua timer 0ms yang tertunda (sensor siap, penyangga tombol awal dikirim ulang). */
function settleTimers(): void {
    act(() => {
        vi.advanceTimersByTime(1);
    });
}

const calendar: AssistantCalendar = makeCalendar({
    columns: [
        makeColumn({
            sessions: [
                makeSession({
                    appointments: [
                        makeAppointment({
                            id: 1,
                            queue_number: 1,
                            patient_name: 'Ani',
                        }),
                        makeAppointment({
                            id: 2,
                            queue_number: 2,
                            patient_name: 'Budi',
                        }),
                        makeAppointment({
                            id: 3,
                            queue_number: 3,
                            patient_name: 'Citra',
                            status: 'completed',
                            status_label: 'Selesai',
                            can_drag: false,
                            can_reorder: false,
                            can_reschedule: false,
                        }),
                    ],
                }),
            ],
        }),
        makeColumn({
            key: 'doctor-8',
            doctor: { id: 8, display_name: 'drg. Sari' },
            sessions: [makeSession({ id: 11, doctor_name: 'drg. Sari' })],
        }),
    ],
});

function renderGrid() {
    const handlers = {
        onOpenAppointment: vi.fn(),
        onMoveRequest: vi.fn(),
        onDraggingChange: vi.fn(),
    };

    render(
        <CalendarGrid
            calendar={calendar}
            view="day"
            openAppointmentId={null}
            newAppointmentIds={new Set()}
            onOpenWalkIn={vi.fn()}
            onOpenSessionList={vi.fn()}
            onReject={vi.fn()}
            onApprove={vi.fn()}
            movingAppointmentId={null}
            pendingFocusId={null}
            onPendingFocus={vi.fn()}
            {...handlers}
        />,
    );

    return handlers;
}

const card = (id: number) =>
    document.querySelector<HTMLElement>(
        `[data-test="calendar-card-${id}"]`,
    ) as HTMLElement;

/** Sensor keyboard `@dnd-kit` memasang pendengar dokumen setelah `setTimeout(0)`; penyangga tombol awal lepas sesudahnya. */
function pickUp(id: number): void {
    card(id).focus();
    fireEvent.keyDown(card(id), { key: ' ', code: 'Space' });
    settleTimers();
}

function press(code: string, key = code): void {
    act(() => {
        fireEvent.keyDown(document.activeElement ?? document, { code, key });
    });
}

const liveText = () =>
    [...document.querySelectorAll('[aria-live]')]
        .map((region) => region.textContent)
        .join(' ');

describe('drag keyboard (domains/08-assistant-calendar/ui-calendar-grid.md §3.6, design/06-accessibility.md §Kalender asisten)', () => {
    it('Spasi pada kotak (user-event) tidak membuka panel; Spasi mengambil dan menjeda polling', async () => {
        // user-event memakai timer nyata; penantian berikut berbasis kondisi (R2b W1), bukan jeda tetap.
        vi.useRealTimers();
        const { onOpenAppointment, onDraggingChange } = renderGrid();
        const user = userEvent.setup();

        card(1).focus();
        await user.keyboard(' ');

        expect(onOpenAppointment).not.toHaveBeenCalled();
        expect(onDraggingChange).toHaveBeenCalledWith(true);
        expect(liveText()).toContain(
            'Diambil. Ani, sesi 09.00–12.00 WIB, urutan ke-1.',
        );
        expect(card(1).getAttribute('aria-describedby')).toBeTruthy();
        expect(document.body.textContent).toContain(
            'Tekan Spasi untuk mengambil.',
        );

        // Lepas pendengar dokumen sensor sebelum test berikutnya: Esc lalu tunggu drag benar-benar batal.
        press('Escape');
        await waitFor(() =>
            expect(onDraggingChange).toHaveBeenLastCalledWith(false),
        );
    });

    it('Enter pada kotak diam membuka panel dan tidak memulai drag', async () => {
        vi.useRealTimers();
        const { onOpenAppointment, onDraggingChange } = renderGrid();
        const user = userEvent.setup();

        card(1).focus();
        await user.keyboard('{Enter}');

        expect(onOpenAppointment).toHaveBeenCalledWith(1, card(1));
        expect(onDraggingChange).not.toHaveBeenCalled();
    });

    it('kotak tanpa can_drag (Selesai) tidak punya sensor: Spasi tidak memulai drag', async () => {
        const { onDraggingChange } = renderGrid();

        pickUp(3);

        expect(onDraggingChange).not.toHaveBeenCalled();
        expect(card(3).getAttribute('aria-describedby')).toBeNull();
    });

    it('Spasi → panah bawah → Enter: dialog urut ulang dengan urutan baru lengkap (tanpa kotak Selesai)', async () => {
        const { onMoveRequest } = renderGrid();

        pickUp(1);
        press('ArrowDown');

        expect(screen.getByText('Urutan ke-2')).toBeTruthy();
        expect(
            document.querySelector('[data-test="calendar-insert-line"]'),
        ).not.toBeNull();

        press('Enter');

        expect(onMoveRequest).toHaveBeenCalledWith(
            expect.objectContaining({
                appointment: expect.objectContaining({ id: 1 }),
                session: expect.objectContaining({ id: 10 }),
                intent: {
                    kind: 'reorder',
                    session_id: 10,
                    ordered_appointment_ids: [2, 1],
                },
                trigger: card(1),
            }),
        );
    });

    it('Spasi → panah kanan → Spasi: pindah ke sesi dokter lain (akhir antrean); pita tujuan menyala', async () => {
        const { onMoveRequest } = renderGrid();

        pickUp(2);
        press('ArrowRight');

        const target = document.querySelector<HTMLElement>(
            '[data-test="calendar-session-11"]',
        );

        expect(target?.className).toContain('ring-primary');
        expect(target?.className).toContain('bg-primary-soft');
        expect(
            screen.getByText('Pindah ke 09.00–12.00 WIB (sisa 2)'),
        ).toBeTruthy();

        press('Space', ' ');

        expect(onMoveRequest).toHaveBeenCalledWith(
            expect.objectContaining({
                intent: { kind: 'reschedule', target_session_id: 11 },
            }),
        );
    });

    it('Esc membatalkan: tanpa dialog, polling dilanjutkan, pengumuman batal, fokus tetap di kotak', async () => {
        const { onMoveRequest, onDraggingChange } = renderGrid();

        pickUp(1);
        press('ArrowDown');
        press('Escape');

        expect(onMoveRequest).not.toHaveBeenCalled();
        expect(onDraggingChange).toHaveBeenLastCalledWith(false);
        expect(liveText()).toContain(
            'Batal. Ani kembali ke sesi 09.00–12.00 WIB.',
        );
        expect(document.activeElement).toBe(card(1));
    });

    it('Tab saat mengambil membatalkan lalu fokus berpindah ke elemen berikutnya', async () => {
        const { onMoveRequest, onDraggingChange } = renderGrid();

        pickUp(1);
        press('Tab');

        expect(onMoveRequest).not.toHaveBeenCalled();
        expect(onDraggingChange).toHaveBeenLastCalledWith(false);
        expect(document.activeElement).not.toBe(card(1));
    });

    it('lepas tanpa mengubah posisi: tanpa dialog', async () => {
        const { onMoveRequest } = renderGrid();

        pickUp(1);
        press('Enter');

        expect(onMoveRequest).not.toHaveBeenCalled();
    });

    // BR2 F4: tombol yang dikirim tepat setelah Spasi (sebelum sensor `@dnd-kit` memasang pendengar dokumen lewat
    // setTimeout(0)) tidak boleh hilang.
    it('F4: panah bawah yang ditekan seketika setelah Spasi tetap mengubah urutan', async () => {
        const { onMoveRequest } = renderGrid();

        card(1).focus();
        fireEvent.keyDown(card(1), { key: ' ', code: 'Space' });
        fireEvent.keyDown(card(1), { key: 'ArrowDown', code: 'ArrowDown' });
        settleTimers();

        expect(screen.getByText('Urutan ke-2')).toBeTruthy();

        press('Enter');

        expect(onMoveRequest).toHaveBeenCalledWith(
            expect.objectContaining({
                intent: {
                    kind: 'reorder',
                    session_id: 10,
                    ordered_appointment_ids: [2, 1],
                },
            }),
        );
    });

    it('F4: Tab yang ditekan seketika setelah Spasi tetap membatalkan', async () => {
        const { onMoveRequest, onDraggingChange } = renderGrid();

        card(1).focus();
        fireEvent.keyDown(card(1), { key: ' ', code: 'Space' });
        fireEvent.keyDown(card(1), { key: 'Tab', code: 'Tab' });
        settleTimers();
        // Hantu kembali ke asal dengan animasi `--motion-drop-duration` (cadangan 200ms di jsdom): majukan melewatinya.
        // Selesainya animasi `DragOverlay` lewat promise: `act` asinkron mengosongkan microtask.
        await act(async () => {
            await vi.advanceTimersByTimeAsync(DROP_ANIMATION_MS);
        });

        expect(
            document.querySelector('[data-test="calendar-drag-ghost"]'),
        ).toBeNull();
        expect(onDraggingChange).toHaveBeenLastCalledWith(false);
        expect(onMoveRequest).not.toHaveBeenCalled();
    });

    // R2b S1: pengerasan penyangga tombol awal.
    it('S1: tombol dengan pengubah (Ctrl+Panah) tidak ditahan lalu dikirim ulang sebagai panah biasa', () => {
        renderGrid();

        card(1).focus();
        fireEvent.keyDown(card(1), { key: ' ', code: 'Space' });
        fireEvent.keyDown(card(1), {
            key: 'ArrowDown',
            code: 'ArrowDown',
            ctrlKey: true,
        });
        settleTimers();

        expect(screen.queryByText('Urutan ke-2')).toBeNull();
        expect(screen.getByText('Urutan ke-1')).toBeTruthy();
    });

    it('S1: tombol yang tertahan dibuang bila drag sudah batal sebelum dikirim ulang (tanpa drag baru)', () => {
        const { onDraggingChange } = renderGrid();

        card(1).focus();
        fireEvent.keyDown(card(1), { key: ' ', code: 'Space' });
        fireEvent.keyDown(card(1), { key: ' ', code: 'Space' });
        // Sensor `@dnd-kit` membatalkan drag saat jendela berubah ukuran (pendengar dipasang seketika).
        act(() => {
            window.dispatchEvent(new Event('resize'));
        });
        settleTimers();

        expect(onDraggingChange.mock.calls).toEqual([[true], [false]]);
    });

    it('S1: tombol di luar tombol drag (mis. huruf) tidak ditahan', () => {
        renderGrid();

        card(1).focus();
        fireEvent.keyDown(card(1), { key: ' ', code: 'Space' });

        const letter = new KeyboardEvent('keydown', {
            key: 'a',
            code: 'KeyA',
            bubbles: true,
            cancelable: true,
        });

        card(1).dispatchEvent(letter);

        expect(letter.defaultPrevented).toBe(false);
        settleTimers();
    });
});
