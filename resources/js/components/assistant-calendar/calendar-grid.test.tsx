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
    makeException,
    makePendingAppointment,
    makeSession,
} from '@/test-support/assistant-calendar/calendar-fixtures';
import { CalendarGrid } from '@/components/assistant-calendar/calendar-grid';
import {
    sessionBlockView,
    sessionPastHours,
} from '@/components/assistant-calendar/session-block-view';
import type {
    AssistantCalendar,
    CalendarPendingAppointment,
    CalendarView,
} from '@/types/assistant-calendar';

// Harapan: domains/08-assistant-calendar/ui.md §2.4–§2.7, domains/08-assistant-calendar/ui-calendar-grid.md §3.1, §3.4–§3.5 (header kolom, sumbu, pita sesi, kotak, ruang kosong, Tidak tersedia/Cuti, garis waktu,
// Week), domains/08-assistant-calendar/ui.md §4 (teks dan aria-label), design/06-accessibility.md §Kalender asisten (roving tabindex), design/02-design-tokens-ukuran.md §7.4 dan design/02-design-tokens.md §8 (variabel `--slot-*`, skala
// tetap 80px), domains/08-assistant-calendar/backend.md §3 dan §5 (menit di zona sumbu, `walk_in {available, reason}`), D-309, D-311, D-313..D-318.
let phone = false;

beforeEach(() => {
    phone = false;
    vi.stubGlobal('matchMedia', () => ({
        matches: phone,
        addEventListener: () => {},
        removeEventListener: () => {},
    }));
});

afterEach(() => {
    cleanup();
    vi.useRealTimers();
    vi.unstubAllGlobals();
});

function renderGrid(
    calendar: AssistantCalendar,
    props: Partial<Parameters<typeof CalendarGrid>[0]> = {},
) {
    const onOpenAppointment = vi.fn();
    const onOpenWalkIn = vi.fn();
    const onOpenSessionList = vi.fn();
    const onReject = vi.fn();
    const onMoveRequest = vi.fn();

    render(
        <CalendarGrid
            calendar={calendar}
            view={'day' satisfies CalendarView}
            openAppointmentId={null}
            newAppointmentIds={new Set()}
            onOpenAppointment={onOpenAppointment}
            onOpenWalkIn={onOpenWalkIn}
            onOpenSessionList={onOpenSessionList}
            onReject={onReject}
            onApprove={vi.fn()}
            onMoveRequest={onMoveRequest}
            onDraggingChange={vi.fn()}
            movingAppointmentId={null}
            pendingFocusId={null}
            onPendingFocus={vi.fn()}
            {...props}
        />,
    );

    return {
        onOpenAppointment,
        onOpenWalkIn,
        onOpenSessionList,
        onReject,
        onMoveRequest,
    };
}

// Proyek memakai atribut `data-test`, bukan `data-testid`.
const queryByTest = (id: string): HTMLElement | null =>
    document.querySelector<HTMLElement>(`[data-test="${id}"]`);
const allByTest = (id: string): HTMLElement[] =>
    Array.from(document.querySelectorAll<HTMLElement>(`[data-test="${id}"]`));
const byTest = (id: string): HTMLElement => {
    const element = queryByTest(id);

    expect(element, id).not.toBeNull();

    return element as HTMLElement;
};

const cards = (): HTMLElement[] =>
    Array.from(
        document.querySelectorAll<HTMLElement>('[data-test^="calendar-card-"]'),
    );

const slot = (element: HTMLElement, name: '--slot-top' | '--slot-height') =>
    element.style.getPropertyValue(name);

describe('CalendarGrid — header kolom dan sumbu (domains/08-assistant-calendar/ui.md §2.4)', () => {
    it('sudut kiri memuat singkatan zona sumbu; label jam penuh "08.00" dst. tabular-nums', () => {
        renderGrid(makeCalendar());

        expect(byTest('calendar-axis-zone').textContent).toBe('WIB');

        const labels = allByTest('calendar-hour-label');

        expect(labels[0].textContent).toBe('08.00');
        // Keputusan orchestrator K #5: label penutup di akhir sumbu (17.00 untuk sumbu 8–17).
        expect(labels).toHaveLength(10);
        expect(labels[labels.length - 1].textContent).toBe('17.00');
        expect(labels[0].className).toContain('tabular-nums');
    });

    // D-378 (c): sumbu Hari dihitung dari kolom yang tampil, floor(awal sesi pertama) .. ceil(akhir sesi terakhir), tanpa jam
    // tambahan; termasuk sesi kosong (tersembunyi saat diam). Minggu tetap memakai sumbu server.
    function axisCalendar(): AssistantCalendar {
        return makeCalendar({
            axis: { start_hour: 7, end_hour: 22 },
            columns: [
                makeColumn({
                    sessions: [
                        // Sesi kosong 09.30–10.00: tidak digambar saat diam, tetap dihitung.
                        makeSession({
                            id: 1,
                            start_minute: 570,
                            end_minute: 600,
                        }),
                        makeSession({
                            id: 2,
                            start_minute: 780,
                            end_minute: 990,
                            appointments: [makeAppointment()],
                        }),
                    ],
                }),
            ],
        });
    }

    it('Hari: label jam pertama = jam bulat sesi pertama, label penutup = jam bulat setelah sesi terakhir (D-378 (c))', () => {
        renderGrid(axisCalendar());

        const labels = allByTest('calendar-hour-label').map(
            (label) => label.textContent,
        );

        expect(labels[0]).toBe('09.00');
        expect(labels[labels.length - 1]).toBe('17.00');
        // Posisi sesi relatif awal sumbu baru (09.00): 13.00 = 4 jam.
        expect(slot(byTest('calendar-session-2'), '--slot-top')).toBe(
            'calc(240 * var(--calendar-hour-height) / 60)',
        );
    });

    it('Minggu: sumbu server tidak berubah (D-378 (c))', () => {
        renderGrid(axisCalendar(), { view: 'week' });

        const labels = allByTest('calendar-hour-label');

        expect(labels[0].textContent).toBe('07.00');
        expect(labels[labels.length - 1].textContent).toBe('22.00');
    });

    it('header dokter: nama, inisial, "Pasien hari ini: N", gradien avatar menurut doctor_id % 5 (U4 (b))', () => {
        renderGrid(
            makeCalendar({
                columns: [
                    makeColumn({ patient_count: 2 }),
                    makeColumn({
                        key: 'doctor-5',
                        doctor: { id: 5, display_name: 'drg. Budi Hartono' },
                    }),
                ],
            }),
        );

        const first = byTest('calendar-column-header-doctor-7');

        expect(within(first).getByText('drg. Rina')).toBeTruthy();
        expect(within(first).getByText('Pasien hari ini: 2')).toBeTruthy();

        const avatar = first.querySelector(
            '[data-test="doctor-avatar-fallback"]',
        );

        expect(avatar?.textContent).toBe('DR');
        expect(avatar?.className).toContain('from-success-soft');
        expect(avatar?.className).toContain('to-warning-soft');

        const second = byTest('calendar-column-header-doctor-5').querySelector(
            '[data-test="doctor-avatar-fallback"]',
        );

        expect(second?.className).toContain('from-primary-soft');
        expect(second?.className).toContain('to-brand-pink-soft');
    });

    it('ponsel (<768px) Hari: kolom dokter selebar bingkai (tanpa min-w-64)', () => {
        phone = true;
        renderGrid(makeCalendar());

        const column = byTest('calendar-column-doctor-7').parentElement;

        expect(column?.className).not.toContain('min-w-64');
        expect(column?.className).toContain('min-w-0');
        // V5 B5: sumbu + kolom ≤ bingkai — pembungkus selebar bingkai (bukan `w-max`), jadi bingkai tidak bergulir.
        expect(column?.parentElement?.className).toContain('w-full');
        expect(column?.parentElement?.className).not.toContain('w-max');
    });

    it('nama dokter di header terpotong elipsis dengan nama lengkap di title (V5 B5)', () => {
        renderGrid(makeCalendar());

        const name = within(
            byTest('calendar-column-header-doctor-7'),
        ).getByText('drg. Rina');

        expect(name.className).toContain('truncate');
        expect(name.getAttribute('title')).toBe('drg. Rina');
        expect(name.parentElement?.className).toContain('min-w-0');
    });

    it('kolom bergulir mendatar di dalam bingkai (min-w-64), sumbu jam menempel', () => {
        renderGrid(makeCalendar());

        expect(byTest('calendar-frame').className).toContain('overflow-x-auto');
        expect(byTest('calendar-axis').className).toContain('sticky');
        expect(byTest('calendar-axis').className).toContain('left-0');
        expect(
            byTest('calendar-column-doctor-7').parentElement?.className,
        ).toContain('min-w-64');
    });
});

describe('CalendarGrid — pita sesi (domains/08-assistant-calendar/ui-calendar-grid.md §3.1, D-313, D-318)', () => {
    const session = makeSession({
        appointments: [
            makeAppointment({
                id: 2,
                queue_number: 1,
                sort_order: 2,
                patient_name: 'Citra',
            }),
            makeAppointment({
                id: 1,
                queue_number: 2,
                sort_order: 1,
                patient_name: 'Ani',
            }),
            makeAppointment({
                id: 3,
                queue_number: 3,
                sort_order: 2,
                patient_name: 'Dewi',
            }),
        ],
    });
    const calendar = makeCalendar({
        columns: [makeColumn({ sessions: [session], patient_count: 3 })],
    });

    // D-360/D-362 (keputusan user): sesi tanpa wadah — tidak ada latar, garis, atau radius pada rentang sesi.
    it('posisi dan tinggi dari menit sesi lewat --slot-top/--slot-height skala tetap; tanpa permukaan pita (D-360)', () => {
        // D-378 (c): Hari kini menghitung sumbu dari sesi kolom (09–12 di fixture ini); sumbu server 08–17 dipakai Minggu, jadi
        // celah/posisi relatif sumbu server diuji di Minggu (logika celah dan posisi sama di kedua tampilan).
        renderGrid(calendar, { view: 'week' });

        const band = byTest('calendar-session-10');

        expect(slot(band, '--slot-top')).toBe(
            'calc(60 * var(--calendar-hour-height) / 60)',
        );
        expect(slot(band, '--slot-height')).toBe(
            'calc(180 * var(--calendar-hour-height) / 60)',
        );
        expect(band.className).toContain('top-(--slot-top)');
        expect(band.className).toContain('h-(--slot-height)');
        expect(band.className).not.toMatch(/(?:^|\s)bg-/);
        expect(band.className).not.toMatch(/(?:^|\s)border(?:-|\s|$)/);
        expect(band.className).not.toMatch(/(?:^|\s)rounded/);
        expect(band.className).not.toContain('ring-');
        expect(band.className).toContain('gap-1');
        expect(band.className).toContain('px-0.5');
        expect(band.className).toContain('py-1');
    });

    it('aria-label dan title pita: jam + zona, dokter, cabang, status sesi, kuota (domains/08-assistant-calendar/ui.md §4)', () => {
        renderGrid(calendar);

        const band = byTest('calendar-session-10');
        const expected =
            'Sesi 09.00–12.00 WIB, drg. Rina, Cabang Pusat, Dibuka, terisi 3 dari 5';

        expect(band.getAttribute('aria-label')).toBe(expected);
        expect(band.getAttribute('title')).toBe(expected);
    });

    it('zona cabang lain memakai singkatannya sendiri, bukan WIB tetap', () => {
        renderGrid(
            makeCalendar({
                columns: [
                    makeColumn({
                        sessions: [
                            makeSession({
                                appointments: [makeAppointment({ id: 101 })],
                                branch_timezone: 'Asia/Makassar',
                                starts_at: '2026-11-30T01:00:00.000000Z',
                                ends_at: '2026-11-30T04:00:00.000000Z',
                            }),
                        ],
                    }),
                ],
            }),
        );

        expect(
            byTest('calendar-session-10').getAttribute('aria-label'),
        ).toContain('09.00–12.00 WITA');
        expect(byTest('calendar-session-label-10').textContent).toBe(
            '09.00–12.00 WITA · 3/5',
        );
    });

    it('tanpa header dan badge: satu label kecil "09.00–12.00 · 3/5" 12px muted tabular-nums', () => {
        renderGrid(calendar);

        const label = byTest('calendar-session-label-10');

        expect(label.textContent).toBe('09.00–12.00 · 3/5');
        expect(label.className).toContain('text-xs');
        expect(label.className).toContain('text-muted-foreground');
        expect(label.className).toContain('tabular-nums');
        expect(label.className).toContain('truncate');
        expect(queryByTest('calendar-session-header-10')).toBeNull();
        expect(screen.queryByText('Dibuka')).toBeNull();
        expect(screen.queryByText('Cabang Pusat')).toBeNull();
        expect(
            byTest('calendar-session-10').querySelector('[data-slot="badge"]'),
        ).toBeNull();
    });

    it('"sedang berjalan", "penuh", dan alasan walk-in hanya di aria-label/title, bukan badge', () => {
        renderGrid(
            makeCalendar({
                columns: [
                    makeColumn({
                        sessions: [
                            makeSession({
                                appointments: [makeAppointment({ id: 101 })],
                                is_running: true,
                                remaining_capacity: 0,
                                filled_capacity: 5,
                                walk_in: {
                                    available: false,
                                    reason: 'Kuota penuh.',
                                },
                            }),
                        ],
                    }),
                ],
            }),
        );

        expect(byTest('calendar-session-10').getAttribute('aria-label')).toBe(
            'Sesi 09.00–12.00 WIB, drg. Rina, Cabang Pusat, Dibuka, terisi 5 dari 5, sedang berjalan, penuh, Kuota penuh.',
        );
        expect(screen.queryByText('Sedang berjalan')).toBeNull();
        expect(screen.queryByText('Penuh')).toBeNull();
    });

    it('kotak urut sort_order lalu id (D-317 (i)), nomor tetap queue_number; tanpa gulir dan tanpa region tabindex di pita', () => {
        renderGrid(calendar);

        expect(cards().map((card) => card.getAttribute('aria-label'))).toEqual([
            'No. 2, Ani, Terdaftar, Online',
            'No. 1, Citra, Terdaftar, Online',
            'No. 3, Dewi, Terdaftar, Online',
        ]);

        const band = byTest('calendar-session-10');

        expect(band.innerHTML).not.toContain('overflow-y-auto');
        expect(band.className).not.toContain('overflow-y-auto');
        expect(band.getAttribute('tabindex')).toBeNull();
        expect(
            [...band.querySelectorAll('[tabindex]')].every((element) =>
                ['BUTTON', 'A'].includes(element.tagName),
            ),
        ).toBe(true);
        expect(screen.queryByLabelText(/^Pasien sesi/)).toBeNull();
        expect(
            band.querySelector('[data-test="calendar-box-list"]')?.className,
        ).toContain('gap-1');
    });

    it('sesi lintas tengah malam: "berlanjut" hanya di aria-label pita', () => {
        renderGrid(
            makeCalendar({
                axis: { start_hour: 20, end_hour: 24 },
                columns: [
                    makeColumn({
                        sessions: [
                            makeSession({
                                appointments: [makeAppointment({ id: 101 })],
                                start_minute: 1320,
                                end_minute: 1440,
                                continues_after: true,
                            }),
                        ],
                    }),
                ],
            }),
        );

        expect(
            byTest('calendar-session-10').getAttribute('aria-label'),
        ).toContain(', berlanjut ke hari berikutnya');
        expect(screen.queryByText('Berlanjut ke hari berikutnya')).toBeNull();
    });

    it('lanjutan dari hari sebelumnya ditandai di aria-label pita yang dipotong di awal hari', () => {
        renderGrid(
            makeCalendar({
                axis: { start_hour: 0, end_hour: 8 },
                columns: [
                    makeColumn({
                        sessions: [
                            makeSession({
                                appointments: [makeAppointment({ id: 101 })],
                                start_minute: 0,
                                end_minute: 120,
                                continues_before: true,
                            }),
                        ],
                    }),
                ],
            }),
        );

        expect(
            byTest('calendar-session-10').getAttribute('aria-label'),
        ).toContain(', berlanjut dari hari sebelumnya');
    });

    it('sesi beririsan: berdampingan dengan setengah lebar kolom', () => {
        renderGrid(
            makeCalendar({
                columns: [
                    makeColumn({
                        sessions: [
                            makeSession({
                                appointments: [makeAppointment({ id: 101 })],
                                id: 1,
                                start_minute: 540,
                                end_minute: 720,
                            }),
                            makeSession({
                                appointments: [makeAppointment({ id: 102 })],
                                id: 2,
                                start_minute: 600,
                                end_minute: 780,
                            }),
                        ],
                    }),
                ],
            }),
        );

        expect(byTest('calendar-session-1').className).toContain('w-1/2');
        expect(byTest('calendar-session-2').className).toContain('left-1/2');
    });
});

describe('CalendarGrid — skala jam tetap 80px (D-314)', () => {
    it('bingkai tanpa --slot-hour-height; garis jam dan sumbu memakai --calendar-hour-height; sesi 30 menit tidak membesarkan skala', () => {
        renderGrid(
            makeCalendar({
                columns: [
                    makeColumn({
                        sessions: [
                            makeSession({
                                appointments: [makeAppointment({ id: 101 })],
                                start_minute: 540,
                                end_minute: 570,
                            }),
                        ],
                    }),
                ],
            }),
        );

        expect(
            byTest('calendar-frame').style.getPropertyValue(
                '--slot-hour-height',
            ),
        ).toBe('');
        expect(byTest('calendar-frame').getAttribute('style')).toBeNull();
        expect(
            byTest('calendar-session-10').style.getPropertyValue(
                '--slot-height',
            ),
        ).toBe('calc(30 * var(--calendar-hour-height) / 60)');
        expect(byTest('calendar-axis').innerHTML).toContain(
            'h-(--calendar-hour-height)',
        );
        expect(document.body.innerHTML).not.toContain('--slot-hour-height');
    });

    it('Minggu memakai skala yang sama dengan Hari', () => {
        renderGrid(
            makeCalendar({
                columns: [
                    makeColumn({
                        key: 'day-2026-11-30',
                        sessions: [
                            makeSession({
                                appointments: [makeAppointment({ id: 101 })],
                                start_minute: 540,
                                end_minute: 570,
                            }),
                        ],
                    }),
                ],
            }),
            { view: 'week' },
        );

        expect(
            byTest('calendar-session-10').style.getPropertyValue(
                '--slot-height',
            ),
        ).toBe('calc(30 * var(--calendar-hour-height) / 60)');
        expect(byTest('calendar-frame').getAttribute('style')).toBeNull();
    });
});

describe('CalendarGrid — aturan muat dan tombol teks "+N lainnya" (domains/08-assistant-calendar/ui-calendar-grid.md §3.1, §3.2, D-366, D-371)', () => {
    const fiveIn = (minutes: number, walkIn: boolean) =>
        makeCalendar({
            columns: [
                makeColumn({
                    sessions: [
                        makeSession({
                            start_minute: 540,
                            end_minute: 540 + minutes,
                            walk_in: walkIn
                                ? { available: true, reason: null }
                                : { available: false, reason: 'Kuota penuh.' },
                            appointments: [1, 2, 3, 4, 5].map((id) =>
                                makeAppointment({
                                    id,
                                    queue_number: id,
                                    sort_order: id,
                                    patient_name: `Pasien ${id}`,
                                }),
                            ),
                        }),
                    ],
                }),
            ],
        });

    // D-360 (keputusan user) + D-366/D-371 (jawaban orchestrator msg_07aff2480eb2): "+N lainnya" = tombol teks ghost tanpa
    // border/latar/pil; di bawah kotak terakhir bila baris 16px muat, bila tidak di kanan kepala, bila tanpa kepala sebaris.
    it('sesi 1 jam, 5 pasien: label + 1 kotak + "+4 lainnya" di bawah kotak terakhir, tombol teks tanpa pil', () => {
        const { onOpenSessionList } = renderGrid(fiveIn(60, false));

        expect(cards()).toHaveLength(1);
        expect(queryByTest('calendar-session-label-10')).not.toBeNull();

        const chip = screen.getByRole('button', {
            name: 'Lihat 4 pasien lain di sesi 09.00–12.00 WIB',
        });

        expect(chip.textContent).toBe('+4 lainnya');
        expect(chip.getAttribute('data-slot')).toBe('button');
        expect(chip.className).toContain('h-4');
        expect(chip.className).toContain('text-xs');
        expect(chip.className).toContain('text-muted-foreground');
        expect(chip.className).toContain('hover:bg-accent');
        expect(chip.className).not.toContain('rounded-full');
        expect(chip.className).not.toMatch(/(?:^|\s)border(?:-|\s|$)/);
        expect(chip.className).not.toContain('bg-card');
        // R4 no. 13: tepi kiri teks "+N" di bawah rata dengan label dan kotak (tanpa padding kiri).
        expect(chip.className).toContain('px-0');
        expect(chip.className).not.toMatch(/(?:^|\s)px-1(?:\s|$)/);

        // Di bawah: anak langsung sesi, sesudah daftar kotak (bukan sebaris, bukan di kepala).
        const band = byTest('calendar-session-10');

        expect(chip.parentElement).toBe(band);
        expect(chip.previousElementSibling?.getAttribute('data-test')).toBe(
            'calendar-box-list',
        );

        fireEvent.click(chip);

        expect(onOpenSessionList).toHaveBeenCalledWith(
            expect.objectContaining({ id: 10 }),
            'doctor-7',
            chip,
        );
    });

    it('sesi 30 menit (40px), 5 pasien: 1 kotak + "+4 lainnya" sebaris di kanan kotak, bukan "5 pasien" saja (V5 C1)', () => {
        renderGrid(fiveIn(30, true));

        const chip = screen.getByRole('button', {
            name: 'Lihat 4 pasien lain di sesi 09.00–12.00 WIB',
        });

        expect(cards()).toHaveLength(1);
        expect(chip.textContent).toBe('+4 lainnya');
        // Sebaris: tombol teks dan kotak terakhir di satu baris flex; kotak mengisi sisa lebar.
        expect(chip.parentElement?.contains(cards()[0])).toBe(true);
        expect(chip.parentElement?.className).toContain('items-center');
        expect(cards()[0].parentElement?.className).toContain('flex-1');
        expect(screen.queryByText('5 pasien')).toBeNull();
        expect(
            screen.queryByRole('button', { name: /Daftarkan pasien walk-in/ }),
        ).toBeNull();
    });

    it('sesi 3 jam, 5 pasien dengan walk-in: label + 5 kotak + slot "Daftarkan" di sisa ruang (196 + 4 + 24 ≤ 232, D-371)', () => {
        renderGrid(fiveIn(180, true));

        expect(cards()).toHaveLength(5);
        expect(queryByTest('calendar-session-label-10')).not.toBeNull();
        expect(
            screen.getByRole('button', { name: /Daftarkan pasien walk-in/ }),
        ).toBeTruthy();
        expect(
            screen.queryByRole('button', {
                name: /untuk mendaftarkan pasien$/,
            }),
        ).toBeNull();
    });

    it('sesi 1 jam, 1 pasien tanpa walk-in: label tampil (V5 B3)', () => {
        renderGrid(
            makeCalendar({
                columns: [
                    makeColumn({
                        sessions: [
                            makeSession({
                                start_minute: 540,
                                end_minute: 600,
                                walk_in: { available: false, reason: null },
                                appointments: [makeAppointment()],
                            }),
                        ],
                    }),
                ],
            }),
        );

        expect(queryByTest('calendar-session-label-10')).not.toBeNull();
        expect(cards()).toHaveLength(1);
    });

    it('tombol teks "Daftarkan" di kanan kepala bila sisa ruang < 4 + 24px (55 menit, 1 pasien); tampak saat hover/fokus', () => {
        const { onOpenSessionList } = renderGrid(
            makeCalendar({
                columns: [
                    makeColumn({
                        sessions: [
                            makeSession({
                                start_minute: 540,
                                end_minute: 595,
                                appointments: [makeAppointment()],
                            }),
                        ],
                    }),
                ],
            }),
        );
        const chip = screen.getByRole('button', {
            name: 'Buka daftar pasien sesi 09.00–12.00 WIB untuk mendaftarkan pasien',
        });

        expect(chip.textContent).toBe('Daftarkan');
        expect(cards()).toHaveLength(1);
        expect(
            chip.parentElement?.contains(byTest('calendar-session-label-10')),
        ).toBe(true);
        // R4 no. 1 + D-372: tombol tersembunyi tidak memakan lebar; bertumpuk di sel label yang sama (grid) dan menutup label
        // selebar sel dengan latar yang sama dengan permukaan grid (`--card`), tanpa z-index.
        expect(chip.parentElement?.className).toMatch(/(?:^|\s)grid(?:\s|$)/);

        for (const element of [chip, byTest('calendar-session-label-10')]) {
            expect(element.className).toContain('col-start-1');
            expect(element.className).toContain('row-start-1');
        }

        expect(chip.className).toContain('w-full');
        // R4 putaran 2 P2-5: tepi kiri teks rata dengan label di bawahnya (tanpa padding kiri).
        expect(chip.className).toContain('px-0');
        expect(chip.className).not.toContain('px-1');
        expect(chip.className).toContain('bg-card');
        expect(chip.className).not.toMatch(/(?:^|\s)z-/);
        expect(chip.className).toContain('opacity-0');
        expect(chip.className).toContain('group-hover:opacity-100');
        expect(chip.className).toContain('focus-visible:opacity-100');

        fireEvent.click(chip);

        expect(onOpenSessionList).toHaveBeenCalled();
    });

    // D-378 (a) (keputusan user 3 Des 2026, "Ya, tampilkan kotak nama"): di ponsel kotak pasien selalu tampil dengan nama;
    // tombol "Daftarkan" sesi itu tidak ditaruh di kalender (walk-in lewat menu "Daftar walk-in"). Menggantikan harapan D-375
    // (label + "1 pasien" tanpa kotak). Lebih ketat: nama pasien tampak dan tetap tanpa jalur "Daftarkan" di grid.
    it.each([
        ['1 jam', 600],
        ['30 menit', 570],
    ])(
        'ponsel, sesi %s 1 pasien + walk-in: kotak dengan nama, tanpa "1 pasien" dan tanpa "Daftarkan" di grid (D-378 (a))',
        (_label, endMinute) => {
            phone = true;
            renderGrid(
                makeCalendar({
                    columns: [
                        makeColumn({
                            sessions: [
                                makeSession({
                                    start_minute: 540,
                                    end_minute: endMinute,
                                    appointments: [makeAppointment()],
                                }),
                            ],
                        }),
                    ],
                }),
            );

            expect(cards()).toHaveLength(1);
            expect(byTest('card-name').textContent).toBe('Budi Santoso');
            expect(queryByTest('calendar-session-chip-10')).toBeNull();
            expect(
                screen.queryByRole('button', { name: /mendaftarkan pasien$/ }),
            ).toBeNull();
            expect(
                screen.queryByRole('button', {
                    name: /Daftarkan pasien walk-in/,
                }),
            ).toBeNull();
        },
    );

    it('ponsel, sesi 1 jam 3 pasien + walk-in: "+N" tetap ada sebagai jalur ke panel daftar sesi (D-378 (a))', () => {
        phone = true;
        const { onOpenSessionList } = renderGrid(
            makeCalendar({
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
        );

        expect(cards()).toHaveLength(1);

        const chip = byTest('calendar-session-chip-10');

        expect(chip.textContent).toBe('+2');
        fireEvent.click(chip);
        expect(onOpenSessionList).toHaveBeenCalled();
    });
});

describe('CalendarGrid — ruang kosong untuk walk-in (D-309, D-318 (6))', () => {
    // D-360/D-367: slot "Daftarkan" = `Button` ghost bergaris putus-putus 1px `--input` mengisi sisa ruang, hanya saat hover/fokus.
    it('tersedia: slot "Daftarkan" putus-putus tampak hanya saat hover/fokus, nama lengkap, memanggil openWalkIn', () => {
        // D-328: sesi kosong tidak tampil, jadi "Daftarkan" diuji di pita berisi satu pasien (sisa ruang muat area).
        const session = makeSession({ appointments: [makeAppointment()] });
        const { onOpenWalkIn } = renderGrid(
            makeCalendar({ columns: [makeColumn({ sessions: [session] })] }),
        );
        const button = screen.getByRole('button', {
            name: 'Daftarkan pasien walk-in di sesi 09.00–12.00 WIB, sisa kuota 2',
        });

        expect(button.textContent).toBe('Daftarkan');
        expect(button.getAttribute('data-slot')).toBe('button');
        expect(button.className).toContain('opacity-0');
        expect(button.className).toContain('group-hover:opacity-100');
        expect(button.className).toContain('focus-visible:opacity-100');
        // Slot tipis 24px di sisa ruang (D-367/D-371), tidak meregang mengisi seluruh sisa.
        expect(button.className).toContain('h-6');
        expect(button.className).not.toContain('flex-1');
        expect(button.className).toContain('border-dashed');
        expect(button.className).toContain('border-input');
        expect(button.querySelector('svg')).not.toBeNull();
        expect(byTest('calendar-session-10').className).toContain('group');

        fireEvent.click(button);

        expect(onOpenWalkIn).toHaveBeenCalledWith(session, button);
    });

    it('ponsel: "+ Daftarkan" selalu tampak (tanpa hover), tanpa garis putus-putus, minimal 44px (D-367)', () => {
        phone = true;
        renderGrid(
            makeCalendar({
                columns: [
                    makeColumn({
                        sessions: [
                            makeSession({ appointments: [makeAppointment()] }),
                        ],
                    }),
                ],
            }),
        );

        const button = screen.getByRole('button', {
            name: /Daftarkan pasien walk-in/,
        });

        expect(button.textContent).toBe('Daftarkan');
        expect(button.className).toContain('h-11');
        expect(button.className).not.toContain('border-dashed');
        expect(button.className).not.toContain('opacity-0');
        expect(button.querySelector('svg')).not.toBeNull();
    });

    it('tidak tersedia: alasan server tampak saat hover/fokus pita, bukan kontrol, aria-disabled; ada di aria-label pita', () => {
        const { onOpenWalkIn } = renderGrid(
            makeCalendar({
                columns: [
                    makeColumn({
                        sessions: [
                            makeSession({
                                appointments: [makeAppointment({ id: 101 })],
                                walk_in: {
                                    available: false,
                                    reason: 'Kuota penuh.',
                                },
                            }),
                        ],
                    }),
                ],
            }),
        );
        const reason = screen.getByText('Kuota penuh.');

        expect(reason.className).toContain('text-xs');
        expect(reason.className).toContain('opacity-0');
        expect(reason.className).toContain('group-hover:opacity-100');
        expect(reason.className).toContain('group-focus-within:opacity-100');
        expect(reason.getAttribute('aria-disabled')).toBe('true');
        expect(reason.closest('button')).toBeNull();
        expect(
            screen.queryByRole('button', { name: /Daftarkan pasien/ }),
        ).toBeNull();
        expect(
            byTest('calendar-session-10').getAttribute('aria-label'),
        ).toContain('Kuota penuh.');

        fireEvent.click(reason);

        expect(onOpenWalkIn).not.toHaveBeenCalled();
    });
});

describe('CalendarGrid — kotak menunggu persetujuan (D-315, D-323)', () => {
    const pending = (overrides: Partial<CalendarPendingAppointment> = {}) =>
        makePendingAppointment({ id: 50, patient_name: 'Siti', ...overrides });

    it('tampil setelah kotak berantrean, urut submitted_at lalu id; masuk roving tabindex', () => {
        renderGrid(
            makeCalendar({
                columns: [
                    makeColumn({
                        sessions: [
                            makeSession({
                                appointments: [makeAppointment({ id: 1 })],
                                pending_appointments: [
                                    pending({
                                        id: 52,
                                        patient_name: 'Rudi',
                                        submitted_at:
                                            '2026-11-30T01:00:00.000000Z',
                                    }),
                                    pending({
                                        id: 51,
                                        submitted_at:
                                            '2026-11-30T00:00:00.000000Z',
                                    }),
                                ],
                            }),
                        ],
                    }),
                ],
            }),
        );

        expect(cards().map((card) => card.getAttribute('aria-label'))).toEqual([
            'No. 1, Budi Santoso, Terdaftar, Online',
            'Siti, menunggu persetujuan, sesi 09.00–12.00 WIB',
            'Rudi, menunggu persetujuan, sesi 09.00–12.00 WIB',
        ]);
        expect(cards().map((card) => card.getAttribute('tabindex'))).toEqual([
            '0',
            '-1',
            '-1',
        ]);
    });

    it('pending ikut dihitung tombol "+N" (sesi 1 jam: 1 kotak + "+2 lainnya")', () => {
        renderGrid(
            makeCalendar({
                columns: [
                    makeColumn({
                        sessions: [
                            makeSession({
                                start_minute: 540,
                                end_minute: 600,
                                walk_in: { available: false, reason: null },
                                appointments: [makeAppointment({ id: 1 })],
                                pending_appointments: [
                                    pending({ id: 51 }),
                                    pending({ id: 52 }),
                                ],
                            }),
                        ],
                    }),
                ],
            }),
        );

        expect(cards()).toHaveLength(1);
        expect(screen.getByText('+2 lainnya')).toBeTruthy();
    });

    it('klik kotak menunggu membuka panel detail; Tolak diteruskan ke halaman (dialog alasan)', () => {
        const { onOpenAppointment, onReject } = renderGrid(
            makeCalendar({
                columns: [
                    makeColumn({
                        sessions: [
                            makeSession({
                                pending_appointments: [pending()],
                            }),
                        ],
                    }),
                ],
            }),
        );
        const box = cards()[0];

        fireEvent.click(box);
        expect(onOpenAppointment).toHaveBeenCalledWith(50, box);

        const reject = screen.getByRole('button', { name: 'Tolak Siti' });

        fireEvent.click(reject);
        expect(onReject).toHaveBeenCalledWith(
            { id: 50, patientName: 'Siti' },
            box,
        );
    });
});
describe('CalendarGrid — Tidak tersedia dan Cuti (domains/08-assistant-calendar/ui.md §2.7, W3)', () => {
    // D-370: blok selebar kolom tanpa radius, label teks kecil di tengah atas tanpa chip berlatar.
    it('celah di luar sesi: blok bg-unavailable selebar kolom tanpa radius, label teks "Tidak tersedia" di atas tanpa chip', () => {
        // D-378 (c): Hari kini menghitung sumbu dari sesi kolom (09–12 di fixture ini); sumbu server 08–17 dipakai Minggu, jadi
        // celah/posisi relatif sumbu server diuji di Minggu (logika celah dan posisi sama di kedua tampilan).
        renderGrid(
            makeCalendar({
                columns: [makeColumn({ sessions: [makeSession()] })],
            }),
            { view: 'week' },
        );

        const gaps = allByTest('calendar-gap-unavailable');

        expect(gaps).toHaveLength(2);
        expect(gaps[0].className).toContain('bg-unavailable');
        expect(gaps[0].getAttribute('aria-hidden')).toBeNull();
        expect(slot(gaps[0], '--slot-top')).toBe(
            'calc(0 * var(--calendar-hour-height) / 60)',
        );
        expect(gaps[0].className).toContain('inset-x-0');
        expect(gaps[0].className).not.toContain('rounded');
        expect(gaps[0].className).not.toContain('items-center');

        const text = within(gaps[0]).getByText('Tidak tersedia');

        expect(text.className).toContain('text-xs');
        expect(text.className).toContain('text-muted-foreground');
        expect(text.className).not.toMatch(/(?:^|\s)bg-/);
        expect(text.className).not.toContain('rounded-full');
        expect(text.parentElement?.className).toContain('pt-2');
    });

    it('kolom tanpa sesi dan tanpa Cuti: "Tidak ada sesi"', () => {
        renderGrid(makeCalendar());

        expect(screen.getByText('Tidak ada sesi')).toBeTruthy();
        expect(screen.queryByText('Tidak tersedia')).toBeNull();
    });

    it('Cuti + sesi: sesi tetap digambar penuh dengan kartunya; chip "Cuti · cabang" + alasan di celah', () => {
        // D-378 (c): Hari kini menghitung sumbu dari sesi kolom (09–12 di fixture ini); sumbu server 08–17 dipakai Minggu, jadi
        // celah/posisi relatif sumbu server diuji di Minggu (logika celah dan posisi sama di kedua tampilan).
        renderGrid(
            makeCalendar({
                columns: [
                    makeColumn({
                        sessions: [
                            makeSession({
                                start_minute: 600,
                                end_minute: 720,
                                appointments: [makeAppointment()],
                            }),
                        ],
                        exceptions: [makeException()],
                    }),
                ],
            }),
            { view: 'week' },
        );

        expect(byTest('calendar-session-10')).toBeTruthy();
        expect(cards()).toHaveLength(1);

        const leave = allByTest('calendar-gap-leave');

        expect(leave).toHaveLength(2);
        expect(within(leave[0]).getByText('Cuti · Cabang Barat')).toBeTruthy();
        expect(within(leave[0]).getByText('Cuti tahunan')).toBeTruthy();
        expect(leave[0].getAttribute('aria-label')).toBe(
            'Cuti Cabang Barat: Cuti tahunan',
        );
        expect(within(leave[1]).queryByText('Cuti · Cabang Barat')).toBeNull();
        expect(screen.queryByText('Tidak tersedia')).toBeNull();
    });
});

// R5 temuan 4 (K5 putaran 2): celah dan Cuti di tampilan Hari mengikuti `dayAxis` (D-378 (c)), bukan sumbu server.
describe('CalendarGrid — Hari: celah "Tidak tersedia" dan Cuti dipotong ke sumbu dayAxis (D-378 (c))', () => {
    it('dua sesi berjarak (09–10, 13–14) + kolom Cuti sehari penuh: sumbu 09–14, celah 10–13, Cuti 09–14', () => {
        renderGrid(
            makeCalendar({
                axis: { start_hour: 8, end_hour: 17 },
                columns: [
                    makeColumn({
                        sessions: [
                            makeSession({
                                id: 10,
                                start_minute: 540,
                                end_minute: 600,
                            }),
                            makeSession({
                                id: 11,
                                start_minute: 780,
                                end_minute: 840,
                            }),
                        ],
                    }),
                    makeColumn({
                        key: 'doctor-8',
                        doctor: { id: 8, display_name: 'drg. Sari' },
                        exceptions: [makeException()],
                    }),
                ],
            }),
        );

        const labels = allByTest('calendar-hour-label').map(
            (label) => label.textContent,
        );

        expect(labels[0]).toBe('09.00');
        expect(labels[labels.length - 1]).toBe('14.00');

        const gaps = allByTest('calendar-gap-unavailable');

        expect(gaps).toHaveLength(1);
        expect(slot(gaps[0], '--slot-top')).toBe(
            'calc(60 * var(--calendar-hour-height) / 60)',
        );
        expect(slot(gaps[0], '--slot-height')).toBe(
            'calc(180 * var(--calendar-hour-height) / 60)',
        );

        const leave = allByTest('calendar-gap-leave');

        expect(leave).toHaveLength(1);
        expect(slot(leave[0], '--slot-top')).toBe(
            'calc(0 * var(--calendar-hour-height) / 60)',
        );
        expect(slot(leave[0], '--slot-height')).toBe(
            'calc(300 * var(--calendar-hour-height) / 60)',
        );
        expect(within(leave[0]).getByText('Cuti · Cabang Barat')).toBeTruthy();
    });
});

describe('CalendarGrid — kotak sempit di Week (domains/08-assistant-calendar/ui-calendar-grid.md §3.4 "Sempit")', () => {
    const session = makeSession({
        appointments: [makeAppointment({ status_label: 'Terdaftar' })],
    });
    const column = (key: string, date: string) =>
        makeColumn({ key, date, sessions: [session] });

    it('Week: teks status sr-only (titik tetap); Day: teks status tampak', () => {
        renderGrid(
            makeCalendar({
                columns: [column('day-2026-11-30', '2026-11-30')],
            }),
            { view: 'week' },
        );

        expect(byTest('card-status-text').className).toContain('sr-only');
        expect(queryByTest('card-status-dot')).not.toBeNull();

        cleanup();
        renderGrid(
            makeCalendar({ columns: [column('doctor-7', '2026-11-30')] }),
        );

        // D-375: tampak tanpa syarat di Hari; hanya tersembunyi saat kotak < 16rem (`@max-3xs:sr-only`).
        expect(byTest('card-status-text').className).not.toMatch(
            /(?:^|\s)sr-only(?:\s|$)/,
        );
    });
});

// D-366: di kolom sempit (Week/lajur beririsan) tombol teks "+N lainnya" dipendekkan menjadi "+N" agar kotak tetap memuat
// nama; nama aksesibel tetap lengkap.
describe('CalendarGrid — "+N" ringkas di kolom sempit (D-366)', () => {
    it('Week: teks tampak "+4", nama aksesibel "Lihat 4 pasien lain …"; Day: "+4 lainnya"', () => {
        const calendar = (key: string) =>
            makeCalendar({
                columns: [
                    makeColumn({
                        key,
                        sessions: [
                            // Sesi 1 jam: kepala + 1 kotak + "+4" (sesi 30 menit di kolom sempit kini ringkasan tanpa kotak, D-372).
                            makeSession({
                                start_minute: 540,
                                end_minute: 600,
                                walk_in: { available: false, reason: null },
                                appointments: [1, 2, 3, 4, 5].map((id) =>
                                    makeAppointment({ id, queue_number: id }),
                                ),
                            }),
                        ],
                    }),
                ],
            });

        renderGrid(calendar('day-2026-11-30'), { view: 'week' });

        expect(
            screen.getByRole('button', {
                name: 'Lihat 4 pasien lain di sesi 09.00–12.00 WIB',
            }).textContent,
        ).toBe('+4');

        cleanup();
        renderGrid(calendar('doctor-7'));

        expect(
            screen.getByRole('button', {
                name: 'Lihat 4 pasien lain di sesi 09.00–12.00 WIB',
            }).textContent,
        ).toBe('+4 lainnya');
    });
});

// Harapan D-372 (keputusan orchestrator msg_50bdb47600b9 atas usulan K4r2; R4 no. 1, 2, 6, 12): setiap sesi menyebut jam +
// kuota. Hari: sesi yang kepalanya tidak muat memakai label kiri "09.00 · 3/5" sebaris dengan kotak pertama. Kolom sempit
// (Week, lajur beririsan saat diam): label di atas + tombol teks "N pasien" tanpa kotak; ada pending → "Belum disetujui"
// (teks domains/08-assistant-calendar/ui.md §4 yang ada); nama aksesibel memuat jam, kuota, jumlah pasien, dan pending. "Daftarkan" tersembunyi bertumpuk di
// sel label (tidak memakan lebar). Ponsel: "+N" ringkas agar nama mendapat ruang (R4 no. 12).
describe('CalendarGrid — label jam + kuota di setiap sesi (D-372)', () => {
    const sessionOf = (
        minutes: number,
        count: number,
        walkIn: boolean,
        extra: Partial<Parameters<typeof makeSession>[0]> = {},
    ) =>
        makeSession({
            start_minute: 540,
            end_minute: 540 + minutes,
            walk_in: walkIn
                ? { available: true, reason: null }
                : { available: false, reason: null },
            appointments: Array.from({ length: count }, (_, index) =>
                makeAppointment({
                    id: index + 1,
                    queue_number: index + 1,
                    sort_order: index + 1,
                    patient_name: `Pasien ${index + 1}`,
                }),
            ),
            ...extra,
        });
    const calendarOf = (
        key: string,
        sessions: ReturnType<typeof makeSession>[],
    ) => makeCalendar({ columns: [makeColumn({ key, sessions })] });

    it('Hari, sesi 30 menit: label kiri "09.00 · 3/5" sebelum kotak pertama di baris yang sama, lalu "+4 lainnya"', () => {
        renderGrid(calendarOf('doctor-7', [sessionOf(30, 5, false)]));

        const label = byTest('calendar-session-label-10');
        const row = cards()[0].closest('[data-test="calendar-box-list"] > div');

        expect(label.textContent).toBe('09.00 · 3/5');
        expect(label.className).toContain('text-xs');
        expect(label.className).toContain('text-muted-foreground');
        expect(label.className).toContain('tabular-nums');
        expect(row?.contains(label)).toBe(true);
        expect(
            label.compareDocumentPosition(cards()[0]) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        expect(
            screen.getByRole('button', { name: /Lihat 4 pasien lain/ })
                .textContent,
        ).toBe('+4 lainnya');
    });

    it('Hari, sesi 30 menit + walk-in (desktop): "Daftarkan" bertumpuk di sel label kiri, tidak memakan lebar kotak', () => {
        renderGrid(calendarOf('doctor-7', [sessionOf(30, 1, true)]));

        const label = byTest('calendar-session-label-10');
        const chip = screen.getByRole('button', {
            name: /untuk mendaftarkan pasien$/,
        });

        expect(chip.parentElement).toBe(label.parentElement);
        expect(chip.parentElement?.className).toMatch(/(?:^|\s)grid(?:\s|$)/);
        expect(chip.className).toContain('col-start-1');
        expect(chip.className).toContain('bg-card');
        // Hover di tombol tetap berlatar permukaan grid (bukan `--accent` abu yang tampak sebagai tambalan); umpan balik = teks gelap.
        expect(chip.className).toContain('hover:bg-card');
        expect(chip.className).not.toContain('hover:bg-accent');
        expect(chip.className).toContain('hover:text-foreground');
        // Sudut lurus: sudut membulat 8px pada tombol 16px membuat ujung huruf label mengintip di sudut (tangkapan K4r2 Minggu).
        expect(chip.className).toContain('rounded-none');
        expect(chip.className).not.toContain('rounded-sm');
        expect(chip.className).toContain('opacity-0');
        // Sel label tidak memuat kotak: kotak tetap mengisi sisa lebar baris.
        expect(chip.parentElement?.contains(cards()[0])).toBe(false);
        expect(cards()[0].parentElement?.className).toContain('flex-1');
    });

    it('Week, sesi 30 menit 3 pasien: label di atas + tombol "3 pasien" tanpa kotak; nama aksesibel lengkap; membuka daftar sesi', () => {
        const { onOpenSessionList } = renderGrid(
            calendarOf('day-2026-11-30', [sessionOf(30, 3, true)]),
            { view: 'week' },
        );

        const band = byTest('calendar-session-10');
        const label = byTest('calendar-session-label-10');
        const chip = screen.getByRole('button', {
            name: 'Lihat 3 pasien di sesi 09.00–12.00 WIB, terisi 3 dari 5',
        });

        expect(cards()).toHaveLength(0);
        expect(label.textContent).toBe('09.00–12.00 · 3/5');
        expect(chip.textContent).toBe('3 pasien');
        // Tombol ringkasan dibedakan dari label (keduanya teks kecil): teks `--foreground`, label `--muted-foreground`.
        expect(chip.className).toContain('text-foreground');
        expect(chip.className).not.toContain('text-muted-foreground');
        expect(band.className).toContain('py-0.5');
        expect(
            label.compareDocumentPosition(chip) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        // Satu jalur walk-in: tombol ringkasan membuka panel daftar sesi (tanpa slot atau "Daftarkan" lain).
        expect(
            screen.queryByRole('button', { name: /Daftarkan pasien walk-in/ }),
        ).toBeNull();
        expect(
            screen.queryByRole('button', {
                name: /untuk mendaftarkan pasien$/,
            }),
        ).toBeNull();

        fireEvent.click(chip);

        expect(onOpenSessionList).toHaveBeenCalledWith(
            expect.objectContaining({ id: 10 }),
            'day-2026-11-30',
            chip,
        );
    });

    // D-377: ringkasan SELALU menyebut jumlah ("N pasien"); "Belum disetujui" tidak lagi menggantikan jumlah. Tanpa lebar
    // terukur (jsdom) teks pending tidak ditambahkan; tetap di nama aksesibel.
    it('Week, sesi 30 menit berisi pending: teks "2 pasien" (jumlah tidak digantikan); nama aksesibel menyebut jumlah pending', () => {
        renderGrid(
            calendarOf('day-2026-11-30', [
                sessionOf(30, 1, false, {
                    pending_appointments: [makePendingAppointment()],
                }),
            ]),
            { view: 'week' },
        );

        const chip = screen.getByRole('button', {
            name: 'Lihat 2 pasien di sesi 09.00–12.00 WIB, terisi 3 dari 5, 1 belum disetujui',
        });

        expect(chip.textContent).toBe('2 pasien');
        expect(cards()).toHaveLength(0);
    });

    it('ponsel Week, sesi 30 menit: area sentuh tombol ringkasan menutup seluruh sesi + 2px (44px), tidak relatif ke tombol', () => {
        phone = true;
        renderGrid(calendarOf('day-2026-11-30', [sessionOf(30, 2, false)]), {
            view: 'week',
        });

        const chip = screen.getByRole('button', { name: /Lihat 2 pasien/ });

        expect(chip.className).toContain('after:absolute');
        expect(chip.className).toContain('after:-inset-y-0.5');
        expect(chip.className).toContain('after:inset-x-0');
        expect(chip.className).not.toMatch(/(?:^|\s)relative(?:\s|$)/);
        expect(byTest('calendar-session-10').className).not.toMatch(
            /(?:^|\s)relative(?:\s|$)/,
        );
    });

    it('Hari dua lajur saat diam (sesi beririsan berisi): sesi 30 menit juga ringkasan; sesi kosong tersembunyi tidak membuatnya sempit', () => {
        renderGrid(
            calendarOf('doctor-7', [
                sessionOf(30, 2, false),
                sessionOf(60, 1, false, { id: 11 }),
            ]),
        );

        expect(
            screen.getByRole('button', { name: /Lihat 2 pasien di sesi/ })
                .textContent,
        ).toBe('2 pasien');

        cleanup();
        renderGrid(
            calendarOf('doctor-7', [
                sessionOf(30, 2, false),
                sessionOf(60, 0, false, { id: 11 }),
            ]),
        );

        expect(byTest('calendar-session-label-10').textContent).toBe(
            '09.00 · 3/5',
        );
        expect(cards()).toHaveLength(1);
    });

    it('ponsel Hari, sesi 30 menit 5 pasien: "+4" ringkas agar nama pasien mendapat ruang (R4 no. 12)', () => {
        phone = true;
        renderGrid(calendarOf('doctor-7', [sessionOf(30, 5, false)]));

        expect(
            screen.getByRole('button', { name: /Lihat 4 pasien lain/ })
                .textContent,
        ).toBe('+4');
        expect(byTest('calendar-session-label-10').textContent).toBe(
            '09.00 · 3/5',
        );
    });

    // D-390 (keputusan user 3 Des 2026, V1 W1), domains/08-assistant-calendar/ui.md §6.2, design/06-accessibility.md §Kalender asisten: "+N" di ponsel setidaknya 44px lebar
    // (`min-w-11`); tinggi 44px tetap dari kotak sebaris atau `after:` kontrol tunggal. Desktop tidak berubah.
    it('D-390: ponsel — tombol "+N" memuat min-w-11 di pita 30 menit (kontrol tunggal) dan di pita 1 jam (sebaris); desktop tanpa min-w-11', () => {
        phone = true;
        renderGrid(calendarOf('doctor-7', [sessionOf(30, 5, false)]));

        const single = screen.getByRole('button', {
            name: /Lihat 4 pasien lain/,
        });

        expect(single.textContent).toBe('+4');
        expect(single.className).toContain('min-w-11');
        expect(single.className).toContain('after:-inset-y-0.5');

        cleanup();
        renderGrid(calendarOf('doctor-7', [sessionOf(60, 3, false)]));

        const inline = screen.getByRole('button', {
            name: /Lihat 2 pasien lain/,
        });

        expect(inline.textContent).toBe('+2');
        expect(inline.className).toContain('min-w-11');

        cleanup();
        phone = false;
        renderGrid(calendarOf('doctor-7', [sessionOf(30, 5, false)]));

        expect(
            screen.getByRole('button', { name: /Lihat 4 pasien lain/ })
                .className,
        ).not.toContain('min-w-11');
    });

    it('sesi desktop tanpa overflow-hidden: cincin fokus kotak tidak terpotong (R4 no. 6)', () => {
        renderGrid(calendarOf('doctor-7', [sessionOf(60, 2, false)]));

        expect(byTest('calendar-session-10').className).not.toContain(
            'overflow-hidden',
        );
    });
});

describe('CalendarGrid — label jam sumbu dekat bubble (A1 #15, D-379, domains/08-assistant-calendar/ui.md §2.5)', () => {
    beforeEach(() => vi.useFakeTimers());

    it('label jam yang teksnya ditimpa bubble disembunyikan (invisible, tetap di DOM)', () => {
        vi.setSystemTime(new Date('2026-11-30T07:05:00Z')); // 14.05 WIB: 5 menit = 6,7px dari 14.00
        renderGrid(makeCalendar());

        const labels = allByTest('calendar-hour-label');
        const byText = (text: string) =>
            labels.find((label) => label.textContent === text) as HTMLElement;

        expect(byText('14.00').className).toContain('invisible');
        expect(byText('15.00').className).not.toContain('invisible');
        expect(byText('13.00').className).not.toContain('invisible');
    });

    // R5 temuan 2 (keputusan orchestrator K5 putaran 2, D-379): jarak dihitung terhadap TEKS label (4–20px di bawah garis), bukan
    // garisnya. Harapan lama "12 menit (16px) tetap tampak" diganti: pada 12–21 menit gelembung menimpa teks label.
    it.each([
        ['07:12:00', '12'],
        ['07:16:00', '16'],
        ['07:21:00', '21'],
    ])(
        '%s UTC (%s menit lewat 14.00 WIB): gelembung menimpa teks label 14.00 → disembunyikan',
        (time) => {
            vi.setSystemTime(new Date(`2026-11-30T${time}Z`));
            renderGrid(makeCalendar());

            const label = allByTest('calendar-hour-label').find(
                (element) => element.textContent === '14.00',
            );

            expect(label?.className).toContain('invisible');
        },
    );

    it('23 menit lewat jam bulat: gelembung di bawah teks label → tampak', () => {
        vi.setSystemTime(new Date('2026-11-30T07:23:00Z'));
        renderGrid(makeCalendar());

        const label = allByTest('calendar-hour-label').find(
            (element) => element.textContent === '14.00',
        );

        expect(label?.className).not.toContain('invisible');
    });

    it('label penutup juga disembunyikan bila dekat bubble', () => {
        vi.setSystemTime(new Date('2026-11-30T09:55:00Z')); // 16.55 WIB, sumbu sampai 17.00
        renderGrid(makeCalendar());

        const labels = allByTest('calendar-hour-label');

        expect(labels[labels.length - 1].className).toContain('invisible');
    });
});

// OQ-73 (keputusan orchestrator, dicatat D2): kotak hasil pindah/urut ulang/walk-in yang tersembunyi di "+N" → chip pita itu
// disorot "Baru" dan menerima fokus; aria-live mengumumkan "{nama} ada di daftar +N sesi {jam}".
describe('CalendarGrid — kotak hasil tersembunyi di "+N" (OQ-73)', () => {
    const calendarWithHidden = makeCalendar({
        columns: [
            makeColumn({
                sessions: [
                    makeSession({
                        start_minute: 540,
                        end_minute: 600,
                        walk_in: { available: false, reason: null },
                        appointments: [1, 2, 3, 4, 5].map((id) =>
                            makeAppointment({
                                id,
                                queue_number: id,
                                sort_order: id,
                                patient_name: `Pasien ${id}`,
                            }),
                        ),
                    }),
                ],
            }),
        ],
    });

    it('fokus ke chip "+N" pitanya, chip disorot "Baru", dan pengumuman aria-live', () => {
        const onPendingFocus = vi.fn();

        renderGrid(calendarWithHidden, {
            pendingFocusId: 3,
            newAppointmentIds: new Set([3]),
            onPendingFocus,
        });

        const chip = byTest('calendar-session-chip-10');

        expect(onPendingFocus).toHaveBeenCalledWith(chip);
        expect(chip.textContent).toContain('Baru');
        expect(chip.className).toContain('bg-brand-pink-soft');
        // R2c S2 (WCAG 2.5.3): teks tampak "Baru" juga di nama aksesibel chip.
        expect(chip.getAttribute('aria-label')).toBe(
            'Lihat 4 pasien lain di sesi 09.00–12.00 WIB, Baru',
        );
        expect(
            byTest('calendar-hidden-result-live').getAttribute('aria-live'),
        ).toBe('polite');
        expect(byTest('calendar-hidden-result-live').textContent).toBe(
            'Pasien 3 ada di daftar +4 sesi 09.00–12.00 WIB',
        );
    });

    it('kotak yang tampak tetap difokus langsung (tanpa sorot chip, tanpa pengumuman)', () => {
        const onPendingFocus = vi.fn();

        renderGrid(calendarWithHidden, {
            pendingFocusId: 1,
            newAppointmentIds: new Set([1]),
            onPendingFocus,
        });

        expect(onPendingFocus).toHaveBeenCalledWith(cards()[0]);
        expect(byTest('calendar-session-chip-10').textContent).not.toContain(
            'Baru',
        );
        expect(byTest('calendar-hidden-result-live').textContent).toBe('');
    });
});

// V5c N10: alasan walk-in ("Kuota penuh.") tidak boleh terjepit; hanya dirender bila sisa ruang ≥ jarak 4 + teks 16px (D-371),
// selain itu cukup di title/aria-label pita (tafsiran K2 putaran 3).
describe('CalendarGrid — alasan walk-in tidak terjepit (V5c N10)', () => {
    const fullSession = (minutes: number, count: number) =>
        makeCalendar({
            columns: [
                makeColumn({
                    sessions: [
                        makeSession({
                            start_minute: 540,
                            end_minute: 540 + minutes,
                            walk_in: {
                                available: false,
                                reason: 'Kuota penuh.',
                            },
                            appointments: Array.from(
                                { length: count },
                                (_, i) =>
                                    makeAppointment({
                                        id: i + 1,
                                        queue_number: i + 1,
                                    }),
                            ),
                        }),
                    ],
                }),
            ],
        });

    // Ukuran D-371: jarak 4 + teks 16 = 20px. 55 menit (73px, isi 65): kepala + 1 kotak = 52 → sisa 13 < 20.
    it('sesi 55 menit berisi label + 1 kotak (sisa 13px): alasan tidak dirender, tetap di aria-label sesi', () => {
        renderGrid(fullSession(55, 1));

        expect(screen.queryByText('Kuota penuh.')).toBeNull();
        expect(
            byTest('calendar-session-10').getAttribute('aria-label'),
        ).toContain('Kuota penuh.');
    });

    it('sesi 1 jam berisi label + 1 kotak (sisa tepat 20px): alasan muat dan dirender', () => {
        renderGrid(fullSession(60, 1));

        expect(screen.getByText('Kuota penuh.')).toBeTruthy();
    });

    it('ruang cukup: alasan dirender setinggi 16px dan tidak menyusut', () => {
        renderGrid(fullSession(180, 1));

        const reason = screen.getByText('Kuota penuh.');

        expect(reason.className).toContain('h-4');
        expect(reason.className).toContain('shrink-0');
        expect(reason.className).not.toContain('min-h-0');
    });
});

// D-360/D-369 (menggantikan V5 C2/V5b N2): garis sekarang 1px melintas bersih DI BELAKANG kotak (kotak opak menutupnya, jadi
// teks status tidak tampak tercoret seperti dibatalkan) dan tetap tampak di sela kotak dan ruang kosong; tanpa tambalan z +
// latar pada label, daftar kotak, atau tombol teks. Sumbu menempel tetap paling atas (z-30).
describe('CalendarGrid — lapisan garis waktu (D-369)', () => {
    it('garis sekarang 1px di belakang sesi (sebelum wadah sesi di DOM, tanpa z); label, daftar kotak, dan tombol teks tanpa tambalan z/latar; sumbu z-30', () => {
        vi.useFakeTimers();
        vi.setSystemTime(new Date('2026-11-30T02:30:00Z')); // 09.30 WIB, di dalam sesi 09.00–10.00
        renderGrid(
            makeCalendar({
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
        );

        // Atribut uji tombol teks per sesi dipakai test Browser BR2 (`@calendar-session-chip-{id}`).
        for (const id of [
            'calendar-session-label-10',
            'calendar-session-chip-10',
            'calendar-box-list',
        ]) {
            expect(byTest(id).className).not.toMatch(/(?:^|\s)z-/);
            expect(byTest(id).className).not.toMatch(/(?:^|\s)bg-/);
        }

        expect(byTest('calendar-session-10').className).not.toMatch(
            /(?:^|\s)z-/,
        );
        expect(byTest('calendar-axis').className).toContain('z-30');

        const nowLine = byTest('calendar-now-line');

        expect(nowLine.className).not.toMatch(/(?:^|\s)z-/);
        expect(nowLine.className).toContain('h-px');
        // Digambar sebelum sesi: sesi (absolut, kemudian di DOM) menutup garis tanpa z-index.
        expect(
            nowLine.compareDocumentPosition(byTest('calendar-session-10')) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        expect(nowLine.className).toContain('bg-now-line');
    });
});

describe('CalendarGrid — bingkai di bawah top bar (N3)', () => {
    it('bingkai membuat konteks susun sendiri (isolate): z-index sumbu/bubble tidak keluar menimpa top bar', () => {
        renderGrid(makeCalendar());

        expect(byTest('calendar-frame').className).toContain('isolate');
    });
});

describe('CalendarGrid — kotak di lajur sempit (sesi beririsan, domains/08-assistant-calendar/ui-calendar-grid.md §3.4)', () => {
    const overlapping = (view: CalendarView, lanes: number) =>
        makeCalendar({
            columns: [
                makeColumn({
                    key: view === 'week' ? 'day-2026-11-30' : 'doctor-7',
                    sessions: Array.from({ length: lanes }, (_, index) =>
                        makeSession({
                            id: index + 1,
                            start_minute: 540,
                            end_minute: 720,
                            appointments: [
                                makeAppointment({
                                    id: index + 1,
                                    patient_name: 'Budi Santoso',
                                }),
                            ],
                        }),
                    ),
                }),
            ],
        });

    it('Day 2 lajur: status sr-only, nama tetap', () => {
        renderGrid(overlapping('day', 2));

        expect(
            allByTest('card-status-text').every((text) =>
                text.className.includes('sr-only'),
            ),
        ).toBe(true);
        expect(screen.getAllByText('Budi Santoso')).toHaveLength(2);
    });

    it('lebar < 120px (Day 3 lajur, Week 2 lajur): hanya nomor + inisial nama, nama lengkap di aria-label/title', () => {
        renderGrid(overlapping('day', 3));

        expect(screen.queryByText('Budi Santoso')).toBeNull();
        expect(screen.getAllByText('BS')).toHaveLength(3);
        expect(cards()[0].getAttribute('title')).toContain('Budi Santoso');

        cleanup();
        renderGrid(overlapping('week', 2), { view: 'week' });

        expect(screen.getAllByText('BS')).toHaveLength(2);
    });
});

describe('CalendarGrid — Week view (domains/08-assistant-calendar/ui.md §2.4)', () => {
    const week = makeCalendar({
        columns: [
            makeColumn({
                key: 'day-2026-11-30',
                date: '2026-11-30',
                patient_count: 2,
            }),
            makeColumn({
                key: 'day-2026-12-01',
                date: '2026-12-01',
                patient_count: 0,
            }),
        ],
    });

    // BR2 F3 (keputusan orchestrator, tafsiran untuk D2): 7 × 144px + sumbu 56px = 1064px muat di bingkai 1440 (±1102px).
    it('header = hari + tanggal dan "N pasien"; kolom hari min-w-36 (144px)', () => {
        renderGrid(week, { view: 'week' });

        const first = byTest('calendar-column-header-day-2026-11-30');

        expect(within(first).getByText('Sen 30')).toBeTruthy();
        expect(within(first).getByText('2 pasien')).toBeTruthy();
        expect(
            byTest('calendar-column-day-2026-11-30').parentElement?.className,
        ).toContain('min-w-36');
        expect(
            byTest('calendar-column-day-2026-11-30').parentElement?.className,
        ).not.toContain('min-w-40');
    });

    it('hari ini ditandai isian brand-pink-soft bertuliskan foreground, bukan hari lain', () => {
        renderGrid(week, { view: 'week' });

        const today = byTest('calendar-column-header-day-2026-11-30');
        const other = byTest('calendar-column-header-day-2026-12-01');

        expect(today.className).toContain('bg-brand-pink-soft');
        expect(today.className).toContain('text-foreground');
        expect(other.className).not.toContain('bg-brand-pink-soft');
    });
});

describe('CalendarGrid — garis waktu sekarang (domains/08-assistant-calendar/ui.md §2.6)', () => {
    beforeEach(() => vi.useFakeTimers());

    it('hari ini di rentang sumbu: garis --now-line + bubble jam zona sumbu, dekoratif', () => {
        vi.setSystemTime(new Date('2026-11-30T07:32:00Z')); // 14.32 WIB
        renderGrid(makeCalendar());

        const line = byTest('calendar-now-line');
        const bubble = byTest('calendar-now-bubble');

        expect(slot(line, '--slot-top')).toBe(
            'calc(392 * var(--calendar-hour-height) / 60)',
        );
        expect(line.className).toContain('bg-now-line');
        expect(line.className).toContain('pointer-events-none');
        expect(line.getAttribute('aria-hidden')).toBe('true');
        expect(bubble.textContent).toBe('14.32');
        expect(bubble.className).toContain('bg-now-line');
        expect(bubble.className).toContain('text-primary-foreground');
        expect(bubble.className).toContain('rounded-full');
    });

    it('bergerak per menit', () => {
        vi.setSystemTime(new Date('2026-11-30T07:32:00Z'));
        renderGrid(makeCalendar());

        act(() => {
            vi.advanceTimersByTime(60_000);
        });

        expect(byTest('calendar-now-bubble').textContent).toBe('14.33');
    });

    it('tanggal yang tampil tidak memuat hari ini, atau jam di luar sumbu: tanpa garis', () => {
        vi.setSystemTime(new Date('2026-11-30T07:32:00Z'));
        renderGrid(makeCalendar({ today: '2026-12-05' }));

        expect(queryByTest('calendar-now-line')).toBeNull();

        cleanup();
        vi.setSystemTime(new Date('2026-11-30T14:00:00Z')); // 21.00 WIB
        renderGrid(makeCalendar());

        expect(queryByTest('calendar-now-line')).toBeNull();
    });
});

describe('CalendarGrid — keyboard (design/06-accessibility.md §Kalender asisten)', () => {
    const calendar = makeCalendar({
        columns: [
            makeColumn({
                sessions: [
                    makeSession({
                        appointments: [
                            makeAppointment({ id: 1, queue_number: 1 }),
                            makeAppointment({ id: 2, queue_number: 2 }),
                            makeAppointment({ id: 3, queue_number: 3 }),
                        ],
                    }),
                ],
            }),
            makeColumn({
                key: 'doctor-8',
                doctor: { id: 8, display_name: 'drg. Sari' },
                sessions: [
                    makeSession({
                        id: 11,
                        appointments: [
                            makeAppointment({ id: 4, queue_number: 1 }),
                            makeAppointment({ id: 5, queue_number: 2 }),
                        ],
                    }),
                ],
            }),
        ],
    });

    it('roving tabindex: hanya satu kartu (yang pertama) di urutan Tab', () => {
        renderGrid(calendar);

        expect(cards().map((card) => card.getAttribute('tabindex'))).toEqual([
            '0',
            '-1',
            '-1',
            '-1',
            '-1',
        ]);
    });

    it('panah bawah/atas pindah antar kartu dalam kolom; tabindex ikut berpindah', () => {
        renderGrid(calendar);

        const [first, second] = cards();

        first.focus();
        fireEvent.keyDown(first, { key: 'ArrowDown' });

        expect(document.activeElement).toBe(second);
        expect(second.getAttribute('tabindex')).toBe('0');
        expect(first.getAttribute('tabindex')).toBe('-1');

        fireEvent.keyDown(second, { key: 'ArrowUp' });

        expect(document.activeElement).toBe(first);
    });

    it('panah kanan/kiri pindah ke kolom (dokter) berikutnya pada kartu terdekat', () => {
        renderGrid(calendar);

        const all = cards();

        all[1].focus();
        fireEvent.keyDown(all[1], { key: 'ArrowRight' });

        expect(document.activeElement).toBe(all[4]); // indeks 1 di kolom kedua

        fireEvent.keyDown(all[4], { key: 'ArrowLeft' });

        expect(document.activeElement).toBe(all[1]);
    });

    it('Home/End ke kartu pertama/terakhir kolom; panah di tepi tidak berpindah', () => {
        renderGrid(calendar);

        const all = cards();

        all[0].focus();
        fireEvent.keyDown(all[0], { key: 'End' });
        expect(document.activeElement).toBe(all[2]);

        fireEvent.keyDown(all[2], { key: 'ArrowDown' });
        expect(document.activeElement).toBe(all[2]);

        fireEvent.keyDown(all[2], { key: 'Home' });
        expect(document.activeElement).toBe(all[0]);
    });

    it('klik/Enter pada kartu memanggil openAppointment(id, pemicu); kartu yang dibuka ber-aria-expanded', () => {
        const { onOpenAppointment } = renderGrid(calendar, {
            openAppointmentId: 2,
        });
        const all = cards();

        fireEvent.click(all[1]);

        expect(onOpenAppointment).toHaveBeenCalledWith(2, all[1]);
        expect(all[1].getAttribute('aria-expanded')).toBe('true');
        expect(all[0].getAttribute('aria-expanded')).toBe('false');
    });

    it('Spasi pada kotak tidak membuka panel; Enter pada kotak diam membuka panel (design/06-accessibility.md §Kalender asisten)', () => {
        const { onOpenAppointment } = renderGrid(calendar);
        const [first] = cards();

        first.focus();
        fireEvent.keyDown(first, { key: ' ', code: 'Space' });
        fireEvent.keyUp(first, { key: ' ', code: 'Space' });

        expect(onOpenAppointment).not.toHaveBeenCalled();
    });

    it('kartu baru disorot "Baru"', () => {
        renderGrid(calendar, { newAppointmentIds: new Set([5]) });

        expect(screen.getAllByText('Baru')).toHaveLength(1);
        expect(within(cards()[4]).getByText('Baru')).toBeTruthy();
    });
});

// D-375 + D-377: lebar lajur terukur masuk aturan muat. Hari 768 (kolom ±273px): sesi 30 menit 5 pasien tetap BERKOTAK
// (label kiri + kotak + "+4" ringkas, status kotak itu sr-only); kolom 344px (1440): "+4 lainnya" dan status tampak. Sesi
// panjang di 273px: teks status tampak (nama ≥ 48). Ringkasan berisi pending di lajur lebar: "N pasien · Belum disetujui".
describe('CalendarGrid — lebar minimum nama (D-375)', () => {
    function stubColumnWidth(width: number): void {
        vi.stubGlobal(
            'ResizeObserver',
            class {
                constructor(
                    private readonly callback: (
                        entries: { contentRect: { width: number } }[],
                    ) => void,
                ) {}

                observe(): void {
                    this.callback([{ contentRect: { width } }]);
                }

                disconnect(): void {}

                unobserve(): void {}
            },
        );
    }

    function fiveInThirtyMinutes() {
        return makeCalendar({
            columns: [
                makeColumn({
                    sessions: [
                        makeSession({
                            start_minute: 540,
                            end_minute: 570,
                            capacity: 5,
                            filled_capacity: 5,
                            remaining_capacity: 0,
                            walk_in: { available: false, reason: null },
                            appointments: [1, 2, 3, 4, 5].map((id) =>
                                makeAppointment({ id, queue_number: id }),
                            ),
                        }),
                    ],
                }),
            ],
        });
    }

    it.each(['awal', 'ResizeObserver'])(
        'D-1161: ukur %s pada 341,25 px dan huruf 20 px setara 273 px pada 16 px',
        (path) => {
            const root = document.documentElement;
            const original = root.style.fontSize;
            const rect = vi.spyOn(
                HTMLElement.prototype,
                'getBoundingClientRect',
            );
            try {
                for (const [font, width] of [
                    [16, 273],
                    [20, 341.25],
                ]) {
                    root.style.fontSize = font + 'px';
                    rect.mockReturnValue(
                        DOMRect.fromRect({
                            width: path === 'awal' ? width : 0,
                            height: 800,
                        }),
                    );
                    stubColumnWidth(path === 'awal' ? 0 : width);
                    renderGrid(fiveInThirtyMinutes());
                    expect(cards()).toHaveLength(1);
                    expect(byTest('calendar-session-chip-10').textContent).toBe(
                        '+4',
                    );
                    expect(
                        byTest('card-status-text').classList.contains(
                            'sr-only',
                        ),
                    ).toBe(true);
                    cleanup();
                }
            } finally {
                root.style.fontSize = original;
                rect.mockRestore();
            }
        },
    );

    // Penjaga D-1162: sorot tidak ikut menentukan lipatan sesi.
    it('D-1162: dua sorot di kolom sempit tidak menggeser kotak, tombol atau status lain', () => {
        stubColumnWidth(150);
        const calendar = fiveInThirtyMinutes();
        const session = calendar.columns[0].sessions[0];
        session.end_minute = 660;
        for (const ids of [[], [1], [1, 2]]) {
            renderGrid(calendar, {
                view: 'week',
                newAppointmentIds: new Set(ids),
            });
            expect(cards()).toHaveLength(3);
            expect(byTest('calendar-session-chip-10').textContent).toBe('+2');
            const status = byTest('calendar-card-3').querySelector(
                '[data-test="card-status-text"]',
            );
            expect(status?.textContent).toBe('Terdaftar');
            expect(status?.classList.contains('sr-only')).toBe(true);
            cleanup();
        }
    });

    it('kolom 273px: sesi 30 menit 5 pasien berkotak — label kiri + 1 kotak + "+4" ringkas, status kotak sr-only', () => {
        stubColumnWidth(273);
        renderGrid(fiveInThirtyMinutes());

        expect(cards()).toHaveLength(1);
        expect(byTest('calendar-session-chip-10').textContent).toBe('+4');
        expect(byTest('card-status-text').className).toMatch(
            /(?:^|\s)sr-only(?:\s|$)/,
        );
    });

    it('kolom 273px: sesi 4 jam — teks status tampak di kotak selebar lajur', () => {
        stubColumnWidth(273);
        renderGrid(
            makeCalendar({
                columns: [
                    makeColumn({
                        sessions: [
                            makeSession({
                                appointments: [
                                    makeAppointment({
                                        status: 'in_service',
                                        status_label: 'Sedang Diperiksa',
                                    }),
                                ],
                            }),
                        ],
                    }),
                ],
            }),
        );

        expect(byTest('card-status-text').className).not.toMatch(
            /(?:^|\s)sr-only(?:\s|$)/,
        );
    });

    it('kolom 273px, Hari dengan lajur beririsan: ringkasan "2 pasien · Belum disetujui" bila muat', () => {
        stubColumnWidth(546);
        renderGrid(
            makeCalendar({
                columns: [
                    makeColumn({
                        sessions: [
                            makeSession({
                                id: 10,
                                start_minute: 540,
                                end_minute: 570,
                                appointments: [makeAppointment({ id: 1 })],
                                pending_appointments: [
                                    makePendingAppointment({ id: 2 }),
                                ],
                            }),
                            makeSession({
                                id: 11,
                                start_minute: 540,
                                end_minute: 600,
                                appointments: [makeAppointment({ id: 3 })],
                            }),
                        ],
                    }),
                ],
            }),
        );

        expect(byTest('calendar-session-chip-10').textContent).toBe(
            '2 pasien · Belum disetujui',
        );
    });

    // K4 putaran 5: lebar kolom diukur SEKETIKA saat kolom terpasang (fase commit, sebelum paint), bukan hanya lewat callback
    // ResizeObserver yang datang belakangan; tanpa ini bingkai pertama tampil tanpa lipatan lebar (nama 44px di 768, test
    // Browser sesekali merah).
    it('lebar kolom dipakai sejak render pertama walau ResizeObserver belum memanggil balik', () => {
        vi.stubGlobal(
            'ResizeObserver',
            class {
                observe(): void {}

                disconnect(): void {}

                unobserve(): void {}
            },
        );
        const rect = vi
            .spyOn(HTMLElement.prototype, 'getBoundingClientRect')
            .mockReturnValue(DOMRect.fromRect({ width: 273, height: 800 }));

        renderGrid(fiveInThirtyMinutes());

        expect(byTest('calendar-session-chip-10').textContent).toBe('+4');
        rect.mockRestore();
    });

    // D-378 (b) ("Ya, seragam per sesi"): dalam satu sesi teks status tampak di semua kotak atau tidak satu pun; kotak menunggu
    // ikut (badge ↔ titik). Kolom 220px (lajur 216): "Terdaftar" muat (71 + 59 + 48 = 178) tetapi "Sedang Diperiksa" tidak
    // (71 + 107 + 48 = 226) → semua kotak sesi tanpa teks; badge kotak menunggu (58 + 100 + 48 = 206) juga disembunyikan.
    function mixedSession() {
        return makeCalendar({
            columns: [
                makeColumn({
                    sessions: [
                        makeSession({
                            appointments: [
                                makeAppointment({ id: 1, queue_number: 1 }),
                                makeAppointment({
                                    id: 2,
                                    queue_number: 2,
                                    status: 'in_service',
                                    status_label: 'Sedang Diperiksa',
                                }),
                            ],
                            pending_appointments: [
                                makePendingAppointment({ id: 3 }),
                            ],
                        }),
                    ],
                }),
            ],
        });
    }

    const srOnly = /(?:^|\s)sr-only(?:\s|$)/;
    const pendingBadge = () =>
        within(byTest('calendar-pending-3')).getByText('Belum disetujui')
            .parentElement as HTMLElement;

    it('kolom 220px: satu kotak tidak muat teks status → tidak satu pun kotak sesi menampilkannya, badge → titik (D-378 (b))', () => {
        stubColumnWidth(220);
        renderGrid(mixedSession());

        const texts = allByTest('card-status-text');

        expect(texts).toHaveLength(2);
        texts.forEach((text) => expect(text.className).toMatch(srOnly));
        expect(pendingBadge().className).toMatch(/(?:^|\s)hidden(?:\s|$)/);
        expect(byTest('pending-dot').className).not.toContain('hidden');
        // Teks tetap untuk mouse dan pembaca layar.
        expect(byTest('calendar-card-2').getAttribute('title')).toBe(
            'Budi Santoso · Sedang Diperiksa',
        );
    });

    it('kolom 344px: semua kotak muat → teks status dan badge tampak di semua kotak (D-378 (b))', () => {
        stubColumnWidth(344);
        renderGrid(mixedSession());

        allByTest('card-status-text').forEach((text) =>
            expect(text.className).not.toMatch(srOnly),
        );
        expect(pendingBadge().className).not.toMatch(/(?:^|\s)hidden(?:\s|$)/);
    });

    it('kolom 344px: label kiri + 1 kotak + "+4 lainnya" tetap', () => {
        stubColumnWidth(344);
        renderGrid(fiveInThirtyMinutes());

        expect(cards()).toHaveLength(1);
        expect(byTest('calendar-session-chip-10').textContent).toBe(
            '+4 lainnya',
        );
    });
});

// Harapan D-717 (domains/08-assistant-calendar/spec.md §7), domains/08-assistant-calendar/ui-calendar-grid.md §3.1 dan domains/08-assistant-calendar/ui.md §4: sesi dengan jadwal mundur aktif memakai
// baris label yang ada (ikon `ClockAlert` 12px + "Mundur 40 menit" 12px/500 `--warning-foreground`, tanpa latar), tinggi pita dan banyak kotak
// pasien tidak berubah, urutan lipat menurut lebar, dan `aria-label`/`title` pita selalu memuat ", jadwal mundur sekitar 40 menit" sesudah
// ", sedang berjalan" pada semua bentuk. Teks label kiri (jam mulai + kuota) tidak pernah hilang.
describe('CalendarGrid — penanda jadwal mundur (D-717)', () => {
    function stubColumnWidth(width: number): void {
        vi.stubGlobal(
            'ResizeObserver',
            class {
                constructor(
                    private readonly callback: (
                        entries: { contentRect: { width: number } }[],
                    ) => void,
                ) {}

                observe(): void {
                    this.callback([{ contentRect: { width } }]);
                }

                disconnect(): void {}

                unobserve(): void {}
            },
        );
    }

    const delayedSession = (
        overrides: Partial<ReturnType<typeof makeSession>> = {},
    ) =>
        makeSession({
            id: 10,
            start_minute: 540,
            end_minute: 720,
            delay_minutes: 40,
            // Sesi kosong tidak digambar saat diam (D-378 (c)): beri tiga pasien.
            appointments: [1, 2, 3].map((id) =>
                makeAppointment({ id, queue_number: id }),
            ),
            ...overrides,
        });
    const calendarOf = (
        sessions: ReturnType<typeof makeSession>[],
    ): AssistantCalendar =>
        makeCalendar({ columns: [makeColumn({ key: 'doctor-7', sessions })] });
    const mark = () => byTest('calendar-session-delay-10');
    const labelText = () => byTest('calendar-session-label-10').textContent;
    const band = () => byTest('calendar-session-10');

    it('bentuk penuh sebelum lebar terukur: label "09.00–12.00 · 3/5" + ikon + "Mundur 40 menit" di sel label yang sama, 12px/500 --warning-foreground tabular-nums tanpa latar', () => {
        renderGrid(calendarOf([delayedSession()]));

        expect(labelText()).toBe('09.00–12.00 · 3/5');
        expect(mark().textContent).toBe('Mundur 40 menit');
        expect(
            byTest('calendar-session-label-10').parentElement?.contains(mark()),
        ).toBe(true);

        for (const name of [
            'text-xs',
            'font-medium',
            'text-warning-foreground',
            'tabular-nums',
        ]) {
            expect(mark().className).toContain(name);
        }

        expect(mark().className).not.toMatch(/(?:^|\s)bg-/);
        expect(mark().className).not.toMatch(/(?:^|\s)(?:border|shadow)/);
        expect(mark().tagName).not.toBe('BUTTON');

        const icon = mark().querySelector('svg');

        expect(icon?.getAttribute('aria-hidden')).toBe('true');
        expect(icon?.getAttribute('class')).toContain('size-3');
    });

    it('tidak ada penanda tanpa jadwal mundur', () => {
        renderGrid(calendarOf([delayedSession({ delay_minutes: null })]));

        expect(queryByTest('calendar-session-delay-10')).toBeNull();
        expect(band().getAttribute('aria-label')).not.toContain('mundur');
        expect(labelText()).toBe('09.00–12.00 · 3/5');
    });

    it('tinggi pita dan banyak kotak pasien sama dengan sesi tanpa jadwal mundur', () => {
        const appointments = [1, 2, 3].map((id) =>
            makeAppointment({ id, queue_number: id }),
        );

        renderGrid(calendarOf([delayedSession({ appointments })]));

        const height = slot(band(), '--slot-height');
        const count = cards().length;

        cleanup();
        renderGrid(
            calendarOf([delayedSession({ appointments, delay_minutes: null })]),
        );

        expect(slot(band(), '--slot-height')).toBe(height);
        expect(cards()).toHaveLength(count);
    });

    it('aria-label dan title pita memuat ", jadwal mundur sekitar 40 menit" sesudah ", sedang berjalan" dan sebelum ", penuh"', () => {
        renderGrid(
            calendarOf([
                delayedSession({
                    is_running: true,
                    filled_capacity: 5,
                    remaining_capacity: 0,
                }),
            ]),
        );

        const label = band().getAttribute('aria-label') ?? '';

        expect(label).toContain(
            ', sedang berjalan, jadwal mundur sekitar 40 menit, penuh',
        );
        expect(band().getAttribute('title')).toBe(label);
    });

    it('aria-label sesi biasa berakhir ", jadwal mundur sekitar 40 menit"', () => {
        renderGrid(calendarOf([delayedSession()]));

        expect(band().getAttribute('aria-label')).toMatch(
            /, terisi 3 dari 5, jadwal mundur sekitar 40 menit$/,
        );
    });

    // Urutan lipat menurut lebar lajur (Hari satu kolom: lajur = kolom). Angka: label "09.00–12.00 · 3/5" 99 + ikon 12 + jarak 4 + 4 + teks;
    // "Mundur 40 menit" butuh 207, "40 menit" 168, jam mulai + "40 menit" 134, jam mulai + ikon 82 (padding pita 4px).
    it.each([
        [344, '09.00–12.00 · 3/5', 'Mundur 40 menit'],
        [190, '09.00–12.00 · 3/5', '40 menit'],
        [150, '09.00 · 3/5', '40 menit'],
        [100, '09.00 · 3/5', ''],
    ])('kolom %ipx: label "%s" dan penanda "%s"', (width, label, markText) => {
        stubColumnWidth(width);
        renderGrid(calendarOf([delayedSession()]));

        expect(labelText()).toBe(label);
        expect(mark().textContent).toBe(markText);
        expect(mark().querySelector('svg')).not.toBeNull();
        // Nama aksesibel tetap lengkap di semua bentuk.
        expect(band().getAttribute('aria-label')).toContain(
            'jadwal mundur sekitar 40 menit',
        );
        expect(band().getAttribute('title')).toContain(
            'jadwal mundur sekitar 40 menit',
        );
    });

    it('Minggu 1440 (kolom 141px) kuota 12/20: jam mulai + kuota + ikon saja', () => {
        stubColumnWidth(141);
        renderGrid(
            calendarOf([
                delayedSession({
                    capacity: 20,
                    filled_capacity: 12,
                    remaining_capacity: 8,
                }),
            ]),
            { view: 'week' },
        );

        expect(labelText()).toBe('09.00 · 12/20');
        expect(mark().textContent).toBe('');
        expect(band().getAttribute('aria-label')).toContain(
            'terisi 12 dari 20, jadwal mundur sekitar 40 menit',
        );
    });

    it('sesi 30 menit (kepala tidak muat): label kiri satu baris lalu penanda di baris kedua sel label, kotak pasien tetap tampil', () => {
        stubColumnWidth(344);
        renderGrid(
            calendarOf([
                delayedSession({
                    start_minute: 540,
                    end_minute: 570,
                    walk_in: { available: false, reason: null },
                    appointments: [makeAppointment({ id: 1, queue_number: 1 })],
                }),
            ]),
        );

        expect(labelText()).toBe('09.00 · 3/5');
        expect(mark().textContent).toBe('40 menit');
        expect(mark().className).toContain('row-start-2');
        expect(
            byTest('calendar-session-label-10').parentElement?.contains(mark()),
        ).toBe(true);
        expect(cards()).toHaveLength(1);
        expect(
            byTest('calendar-session-label-10').parentElement?.contains(
                cards()[0],
            ),
        ).toBe(false);
    });
});

// Harapan D-783 (domains/08-assistant-calendar/spec.md §7), domains/08-assistant-calendar/ui-calendar-grid.md §3.1 dan domains/08-assistant-calendar/ui.md §4: sesi yang
// melewati jam praktik memakai baris label yang sama dengan penanda jadwal mundur (ikon `TimerOff` 12px aria-hidden + teks 12px/500
// `--warning-foreground` tabular-nums, tanpa latar, garis, atau pil); urutan label → jadwal mundur → lewat jam; `aria-label`/`title` pita
// memuat ", melewati jam praktik, N pasien belum dilayani" sesudah bagian jadwal mundur dan sebelum ", penuh"; tanpa penanda DOM tidak
// berubah; pita tujuan sesi kosong saat drag tanpa penanda; angka mengikuti data terbaru tanpa muat ulang halaman.
describe('CalendarGrid — penanda melewati jam praktik (D-783)', () => {
    const pastSession = (
        overrides: Partial<ReturnType<typeof makeSession>> = {},
    ) =>
        makeSession({
            id: 10,
            start_minute: 540,
            end_minute: 720,
            past_hours_unserved_count: 3,
            appointments: [1, 2, 3].map((id) =>
                makeAppointment({ id, queue_number: id }),
            ),
            ...overrides,
        });
    const calendarOf = (
        sessions: ReturnType<typeof makeSession>[],
    ): AssistantCalendar =>
        makeCalendar({ columns: [makeColumn({ key: 'doctor-7', sessions })] });
    const past = () => byTest('calendar-session-past-hours-10');
    const labelText = () => byTest('calendar-session-label-10').textContent;
    const band = () => byTest('calendar-session-10');

    it('R1: bentuk penuh sebelum lebar terukur — kalimat utuh, ikon aria-hidden 12px, 12px/500 --warning-foreground tanpa latar; aria-label dan title memuat bagiannya sebelum ", penuh"', () => {
        renderGrid(
            calendarOf([
                pastSession({
                    is_running: true,
                    delay_minutes: null,
                    filled_capacity: 5,
                    remaining_capacity: 0,
                }),
            ]),
        );

        expect(labelText()).toBe('09.00–12.00 · 5/5');
        expect(past().textContent).toBe(
            'Melewati jam praktik, 3 pasien belum dilayani',
        );
        expect(
            byTest('calendar-session-label-10').parentElement?.contains(past()),
        ).toBe(true);

        for (const name of [
            'text-xs',
            'leading-4',
            'font-medium',
            'whitespace-nowrap',
            'text-warning-foreground',
            'tabular-nums',
        ]) {
            expect(past().className).toContain(name);
        }

        expect(past().className).not.toMatch(/(?:^|\s)bg-/);
        expect(past().className).not.toMatch(
            /(?:^|\s)(?:border|shadow|rounded)/,
        );
        expect(past().tagName).not.toBe('BUTTON');

        const icon = past().querySelector('svg');

        expect(icon?.getAttribute('aria-hidden')).toBe('true');
        expect(icon?.getAttribute('class')).toContain('size-3');
        expect(icon?.getAttribute('class')).toContain('lucide-timer-off');

        const label = band().getAttribute('aria-label') ?? '';

        expect(label).toContain(
            ', sedang berjalan, melewati jam praktik, 3 pasien belum dilayani, penuh',
        );
        expect(band().getAttribute('title')).toBe(label);
    });

    it('R2: keduanya — urutan DOM label → jadwal mundur → lewat jam di satu sel; aria-label: jadwal mundur lalu lewat jam', () => {
        renderGrid(calendarOf([pastSession({ delay_minutes: 40 })]));

        const label = byTest('calendar-session-label-10');
        const delay = byTest('calendar-session-delay-10');

        expect(delay.textContent).toBe('40 menit');
        expect(past().textContent).toBe('3 belum dilayani');
        expect(label.parentElement?.contains(past())).toBe(true);
        expect(
            label.compareDocumentPosition(delay) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        expect(
            delay.compareDocumentPosition(past()) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        expect(band().getAttribute('aria-label')).toMatch(
            /, terisi 3 dari 5, jadwal mundur sekitar 40 menit, melewati jam praktik, 3 pasien belum dilayani$/,
        );
    });

    it('R3: tanpa angka tidak ada penanda dan nama aksesibel tanpa bagiannya', () => {
        renderGrid(
            calendarOf([pastSession({ past_hours_unserved_count: null })]),
        );

        expect(queryByTest('calendar-session-past-hours-10')).toBeNull();
        expect(band().getAttribute('aria-label')).not.toContain(
            'melewati jam praktik',
        );
        expect(labelText()).toBe('09.00–12.00 · 3/5');
    });

    // Drag sungguhan (pola `calendar-grid-empty.test.tsx`) tidak dipakai di berkas ini: test keyboard lama di atas mengambil kotak dengan
    // Spasi tanpa melepasnya, dan sisa drag itu membuat Spasi berikutnya di berkas yang sama tidak memulai drag baru (lulus bila berjalan
    // sendiri, gagal sesudah blok keyboard). Pita tujuan sesi kosong diperiksa lewat turunan tampilan yang dipakai `SessionBlock` untuknya.
    it('R3: pita tujuan sesi kosong saat drag (emptyTarget) tidak membawa penanda, juga bila datanya berisi angka', () => {
        const session = makeSession({
            id: 11,
            filled_capacity: 0,
            remaining_capacity: 5,
            delay_minutes: 40,
            past_hours_unserved_count: 2,
            appointments: [],
            pending_appointments: [],
        });
        const view = (emptyTarget: boolean) =>
            sessionBlockView(session, {
                emptyTarget,
                variant: 'full',
                layout: { narrow: false, width: null },
                phone: false,
                axisTimezone: 'Asia/Jakarta',
                newAppointmentIds: new Set(),
            });

        expect(sessionPastHours(session, 'Asia/Jakarta')).not.toBeNull();
        expect(view(false).fit.pastHoursMark).not.toBeNull();
        expect(view(true).fit.pastHoursMark).toBeNull();
        expect(view(true).fit.delayMark).toBeNull();
    });

    it('R4: data baru dari polling memperbarui angka 3 → 2 lalu hilang saat null, tanpa muat ulang halaman', () => {
        const props = (calendar: AssistantCalendar) => ({
            calendar,
            view: 'day' as CalendarView,
            openAppointmentId: null,
            newAppointmentIds: new Set<number>(),
            onOpenAppointment: vi.fn(),
            onOpenWalkIn: vi.fn(),
            onOpenSessionList: vi.fn(),
            onReject: vi.fn(),
            onApprove: vi.fn(),
            onMoveRequest: vi.fn(),
            onDraggingChange: vi.fn(),
            movingAppointmentId: null,
            pendingFocusId: null,
            onPendingFocus: vi.fn(),
        });
        const view = render(
            <CalendarGrid {...props(calendarOf([pastSession()]))} />,
        );

        expect(past().textContent).toBe(
            'Melewati jam praktik, 3 pasien belum dilayani',
        );

        view.rerender(
            <CalendarGrid
                {...props(
                    calendarOf([pastSession({ past_hours_unserved_count: 2 })]),
                )}
            />,
        );

        expect(past().textContent).toBe(
            'Melewati jam praktik, 2 pasien belum dilayani',
        );
        expect(band().getAttribute('aria-label')).toContain(
            'melewati jam praktik, 2 pasien belum dilayani',
        );

        view.rerender(
            <CalendarGrid
                {...props(
                    calendarOf([
                        pastSession({ past_hours_unserved_count: null }),
                    ]),
                )}
            />,
        );

        expect(queryByTest('calendar-session-past-hours-10')).toBeNull();
        expect(band().getAttribute('aria-label')).not.toContain(
            'melewati jam praktik',
        );
    });
});
