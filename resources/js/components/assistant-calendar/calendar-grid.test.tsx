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
    makeSession,
} from '@/components/assistant-calendar/calendar-fixtures';
import { CalendarGrid } from '@/components/assistant-calendar/calendar-grid';
import type {
    AssistantCalendar,
    CalendarView,
} from '@/types/assistant-calendar';

// Harapan: design/04 §14.3–§14.8 (header kolom, sumbu, blok sesi, ruang kosong, Tidak tersedia/Cuti, garis waktu, Week),
// design/07 §2d (teks dan aria-label), §5 (roving tabindex), design/02 §7.4/§8 (variabel `--slot-*`, avatar gradien),
// 03 §2.2 (menit di zona sumbu, `walk_in {available, reason}`), D-309, D-311, D-312 U4.
afterEach(() => {
    cleanup();
    vi.useRealTimers();
});

function renderGrid(
    calendar: AssistantCalendar,
    props: Partial<Parameters<typeof CalendarGrid>[0]> = {},
) {
    const onOpenAppointment = vi.fn();
    const onOpenWalkIn = vi.fn();

    render(
        <CalendarGrid
            calendar={calendar}
            view={'day' satisfies CalendarView}
            openAppointmentId={null}
            newAppointmentIds={new Set()}
            onOpenAppointment={onOpenAppointment}
            onOpenWalkIn={onOpenWalkIn}
            pendingFocusId={null}
            onPendingFocus={vi.fn()}
            {...props}
        />,
    );

    return { onOpenAppointment, onOpenWalkIn };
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

describe('CalendarGrid — header kolom dan sumbu (design/04 §14.3)', () => {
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

describe('CalendarGrid — blok sesi (design/04 §14.4)', () => {
    const session = makeSession({
        appointments: [
            makeAppointment({ id: 2, queue_number: 2, patient_name: 'Citra' }),
            makeAppointment({ id: 1, queue_number: 1, patient_name: 'Ani' }),
            makeAppointment({ id: 3, queue_number: 2, patient_name: 'Dewi' }),
        ],
    });
    const calendar = makeCalendar({
        columns: [makeColumn({ sessions: [session], patient_count: 3 })],
    });

    it('posisi dan tinggi dari menit sesi lewat --slot-top/--slot-height (09.00–12.00, sumbu mulai 08.00)', () => {
        renderGrid(calendar);

        const block = byTest('calendar-session-10');

        expect(slot(block, '--slot-top')).toBe(
            'calc(60 * var(--slot-hour-height) / 60)',
        );
        expect(slot(block, '--slot-height')).toBe(
            'calc(180 * var(--slot-hour-height) / 60)',
        );
        expect(block.className).toContain('top-(--slot-top)');
        expect(block.className).toContain('h-(--slot-height)');
        expect(block.className).toContain('bg-primary-soft');
    });

    it('aria-label blok memuat jam + singkatan zona cabang, dokter, cabang, kuota (S7)', () => {
        renderGrid(calendar);

        expect(byTest('calendar-session-10').getAttribute('aria-label')).toBe(
            'Sesi 09.00–12.00 WIB, drg. Rina, Cabang Pusat, terisi 3 dari 5',
        );
    });

    it('zona cabang lain memakai singkatannya sendiri, bukan WIB tetap', () => {
        renderGrid(
            makeCalendar({
                columns: [
                    makeColumn({
                        sessions: [
                            makeSession({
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
    });

    it('header: jam berwarna primary-active, cabang, kuota "Terisi 3/5", badge state', () => {
        renderGrid(calendar);

        const header = byTest('calendar-session-header-10');

        expect(within(header).getByText(/09\.00–12\.00/).className).toContain(
            'text-primary-active',
        );
        expect(within(header).getByText('Cabang Pusat')).toBeTruthy();
        expect(within(header).getByText('Terisi 3/5')).toBeTruthy();
        expect(within(header).getByText('Dibuka').className).toContain(
            'bg-success-soft',
        );
    });

    it('"Sedang berjalan" bila is_running dan "Penuh" bila kuota habis', () => {
        renderGrid(
            makeCalendar({
                columns: [
                    makeColumn({
                        sessions: [
                            makeSession({
                                is_running: true,
                                remaining_capacity: 0,
                                filled_capacity: 5,
                            }),
                        ],
                    }),
                ],
            }),
        );

        expect(screen.getByText('Sedang berjalan')).toBeTruthy();
        expect(screen.getByText('Penuh')).toBeTruthy();
    });

    it('kartu berurutan menurut queue_number lalu id; bingkai isi bisa digulir dan fokus (aria-label)', () => {
        renderGrid(calendar);

        expect(cards().map((card) => card.getAttribute('aria-label'))).toEqual([
            'No. 1, Ani, Terdaftar',
            'No. 2, Citra, Terdaftar',
            'No. 2, Dewi, Terdaftar',
        ]);

        const scroller = screen.getByLabelText(/^Pasien sesi 09\.00–12\.00/);

        expect(scroller.getAttribute('tabindex')).toBe('0');
        expect(scroller.className).toContain('overflow-y-auto');
    });

    it('sesi lintas tengah malam: penanda "berlanjut" di blok yang terpotong', () => {
        renderGrid(
            makeCalendar({
                axis: { start_hour: 20, end_hour: 24 },
                columns: [
                    makeColumn({
                        sessions: [
                            makeSession({
                                start_minute: 1320,
                                end_minute: 1440,
                                continues_after: true,
                            }),
                        ],
                    }),
                ],
            }),
        );

        expect(screen.getByText('Berlanjut ke hari berikutnya')).toBeTruthy();
        expect(screen.queryByText('Lanjutan dari hari sebelumnya')).toBeNull();
    });

    it('lanjutan dari hari sebelumnya ditandai pada blok yang dipotong di awal hari', () => {
        renderGrid(
            makeCalendar({
                axis: { start_hour: 0, end_hour: 8 },
                columns: [
                    makeColumn({
                        sessions: [
                            makeSession({
                                start_minute: 0,
                                end_minute: 120,
                                continues_before: true,
                            }),
                        ],
                    }),
                ],
            }),
        );

        expect(screen.getByText('Lanjutan dari hari sebelumnya')).toBeTruthy();
    });

    it('sesi beririsan: berdampingan dengan setengah lebar kolom', () => {
        renderGrid(
            makeCalendar({
                columns: [
                    makeColumn({
                        sessions: [
                            makeSession({
                                id: 1,
                                start_minute: 540,
                                end_minute: 720,
                            }),
                            makeSession({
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

describe('CalendarGrid — tinggi jam menyesuaikan sesi terpendek (T1, D-312 U6)', () => {
    const hourHeight = (): string =>
        byTest('calendar-frame').style.getPropertyValue('--slot-hour-height');

    it('sesi 30 menit: skala jam dibesarkan di bingkai; semua blok, garis jam, dan sumbu memakai variabel yang sama', () => {
        renderGrid(
            makeCalendar({
                columns: [
                    makeColumn({
                        sessions: [
                            makeSession({ start_minute: 540, end_minute: 570 }),
                        ],
                    }),
                ],
            }),
        );

        expect(hourHeight()).toContain('* 60 / 30');
        expect(
            byTest('calendar-session-10').style.getPropertyValue(
                '--slot-height',
            ),
        ).toBe('calc(30 * var(--slot-hour-height) / 60)');
        expect(byTest('calendar-axis').innerHTML).toContain(
            'h-(--slot-hour-height)',
        );
        expect(byTest('calendar-axis').innerHTML).not.toContain(
            '--calendar-hour-height',
        );
    });

    it('Minggu (kartu dan header ringkas): skala lebih besar dari Hari untuk sesi 30 menit (53,5 satuan vs 33,5)', () => {
        const session = makeSession({ start_minute: 540, end_minute: 570 });

        renderGrid(
            makeCalendar({ columns: [makeColumn({ sessions: [session] })] }),
        );
        expect(hourHeight()).toContain('* 33.5 * 60 / 30');

        cleanup();
        renderGrid(
            makeCalendar({
                columns: [
                    makeColumn({
                        key: 'day-2026-11-30',
                        sessions: [session],
                    }),
                ],
            }),
            { view: 'week' },
        );
        expect(hourHeight()).toContain('* 53.5 * 60 / 30');
    });

    it('sesi beririsan di Hari (kartu ringkas di lajur sempit): skala ringkas juga', () => {
        renderGrid(
            makeCalendar({
                columns: [
                    makeColumn({
                        sessions: [
                            makeSession({
                                id: 1,
                                start_minute: 540,
                                end_minute: 570,
                            }),
                            makeSession({
                                id: 2,
                                start_minute: 540,
                                end_minute: 570,
                            }),
                        ],
                    }),
                ],
            }),
        );

        expect(hourHeight()).toContain('* 53.5 * 60 / 30');
    });

    it('tanpa sesi pendek: skala tetap --calendar-hour-height (96px)', () => {
        renderGrid(
            makeCalendar({
                columns: [makeColumn({ sessions: [makeSession()] })],
            }),
        );

        expect(hourHeight()).toBe(
            'max(var(--calendar-hour-height), calc(var(--spacing) * 33.5 * 60 / 180))',
        );
    });

    it('tanpa sesi sama sekali: token polos', () => {
        renderGrid(makeCalendar());

        expect(hourHeight()).toBe('var(--calendar-hour-height)');
    });
});

describe('CalendarGrid — ruang kosong untuk walk-in (D-309)', () => {
    it('tersedia: tombol "Daftarkan pasien (sisa 2)" memanggil openWalkIn(session, pemicu)', () => {
        const session = makeSession();
        const { onOpenWalkIn } = renderGrid(
            makeCalendar({ columns: [makeColumn({ sessions: [session] })] }),
        );
        const button = screen.getByRole('button', {
            name: 'Daftarkan pasien walk-in di sesi 09.00–12.00 WIB, sisa kuota 2',
        });

        expect(button.textContent).toContain('Daftarkan pasien (sisa 2)');
        expect(button.className).toContain('min-h-11');
        expect(button.className).toContain('border-dashed');

        fireEvent.click(button);

        expect(onOpenWalkIn).toHaveBeenCalledWith(session, button);
    });

    it('tidak tersedia: alasan dari server, bukan kontrol, aria-disabled', () => {
        const { onOpenWalkIn } = renderGrid(
            makeCalendar({
                columns: [
                    makeColumn({
                        sessions: [
                            makeSession({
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
        expect(reason.getAttribute('aria-disabled')).toBe('true');
        expect(reason.closest('button')).toBeNull();
        expect(
            screen.queryByRole('button', { name: /Daftarkan pasien/ }),
        ).toBeNull();

        fireEvent.click(reason);

        expect(onOpenWalkIn).not.toHaveBeenCalled();
    });
});

describe('CalendarGrid — Tidak tersedia dan Cuti (design/04 §14.6, W3)', () => {
    it('celah di luar sesi: chip "Tidak tersedia" berpola bg-unavailable, aria-hidden pada pola', () => {
        renderGrid(
            makeCalendar({
                columns: [makeColumn({ sessions: [makeSession()] })],
            }),
        );

        const gaps = allByTest('calendar-gap-unavailable');

        expect(gaps).toHaveLength(2);
        expect(gaps[0].className).toContain('bg-unavailable');
        expect(gaps[0].getAttribute('aria-hidden')).toBeNull();
        expect(slot(gaps[0], '--slot-top')).toBe(
            'calc(0 * var(--slot-hour-height) / 60)',
        );
        expect(within(gaps[0]).getByText('Tidak tersedia').className).toContain(
            'bg-muted',
        );
    });

    it('kolom tanpa sesi dan tanpa Cuti: "Tidak ada sesi"', () => {
        renderGrid(makeCalendar());

        expect(screen.getByText('Tidak ada sesi')).toBeTruthy();
        expect(screen.queryByText('Tidak tersedia')).toBeNull();
    });

    it('Cuti + sesi: sesi tetap digambar penuh dengan kartunya; chip "Cuti · cabang" + alasan di celah', () => {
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

describe('CalendarGrid — kartu ringkas di Week (V4 T3)', () => {
    const session = makeSession({
        appointments: [makeAppointment({ status_label: 'Terdaftar' })],
    });
    const column = (key: string, date: string) =>
        makeColumn({ key, date, sessions: [session] });

    it('Week: badge status di baris sendiri; Day: satu baris dengan nama', () => {
        renderGrid(
            makeCalendar({
                columns: [column('day-2026-11-30', '2026-11-30')],
            }),
            { view: 'week' },
        );

        expect(allByTest('card-row-status')).toHaveLength(1);

        cleanup();
        renderGrid(
            makeCalendar({ columns: [column('doctor-7', '2026-11-30')] }),
        );

        expect(allByTest('card-row-status')).toHaveLength(0);
    });
});

describe('CalendarGrid — header blok deterministik (T1 Minggu, N1)', () => {
    const running = makeSession({
        is_running: true,
        remaining_capacity: 0,
        filled_capacity: 5,
        start_minute: 540,
        end_minute: 570,
    });
    const header = () => byTest('calendar-session-header-10');

    it('Hari: tinggi header tetap h-15 (60px), badge satu baris tanpa membungkus (berjalan + penuh tidak menambah tinggi)', () => {
        renderGrid(
            makeCalendar({ columns: [makeColumn({ sessions: [running] })] }),
        );

        expect(header().className).toContain('h-15');
        expect(header().className).toContain('shrink-0');
        const badges = header().querySelector('[data-test="session-badges"]');

        expect(badges?.className).toContain('flex-nowrap');
        expect(within(header()).getByText('Sedang berjalan')).toBeTruthy();
        expect(within(header()).getByText('Penuh')).toBeTruthy();
        expect(within(header()).getByText('Dibuka')).toBeTruthy();
        expect(within(header()).getByText('Cabang Pusat')).toBeTruthy();
    });

    it('Minggu (ringkas): header tetap h-22 (88px); baris 1 jam + Terisi n/m, baris badge boleh membungkus ke baris kedua yang dicadangkan; teks badge utuh', () => {
        renderGrid(
            makeCalendar({
                columns: [
                    makeColumn({
                        key: 'day-2026-11-30',
                        sessions: [running],
                    }),
                ],
            }),
            { view: 'week' },
        );

        expect(header().className).toContain('h-22');

        const badges = header().querySelector('[data-test="session-badges"]');

        expect(badges?.className).toContain('flex-wrap');

        for (const text of ['Dibuka', 'Sedang berjalan', 'Penuh']) {
            const badge = within(header()).getByText(text);

            expect(badge.className).not.toContain('truncate');
        }

        const first = header().querySelector(
            '[data-test="session-header-main"]',
        );

        // Jam header dari starts_at/ends_at cabang (fixture 09.00–12.00); posisi blok dari menit.
        expect(first?.textContent).toContain('09.00–12.00');
        expect(first?.textContent).toContain('Terisi 5/5');
        // Cabang tidak tampil di header ringkas (lebar), tetapi ada di title dan aria-label blok.
        expect(within(header()).queryByText('Cabang Pusat')).toBeNull();
        expect(header().getAttribute('title')).toContain('Cabang Pusat');
    });

    it('urutan badge: Sedang berjalan, status sesi, Penuh (badge terpanjang dulu agar tiga badge muat dua baris di kolom 160px)', () => {
        renderGrid(
            makeCalendar({
                columns: [
                    makeColumn({
                        key: 'day-2026-11-30',
                        sessions: [running],
                    }),
                ],
            }),
            { view: 'week' },
        );

        const badges = header().querySelector('[data-test="session-badges"]');

        expect(
            [...(badges?.querySelectorAll('[data-slot="badge"]') ?? [])].map(
                (badge) => badge.textContent,
            ),
        ).toEqual(['Sedang berjalan', 'Dibuka', 'Penuh']);
    });

    it('jam di header tanpa singkatan zona bila zona cabang = zona sumbu; dengan singkatan bila berbeda (D-311 (1))', () => {
        renderGrid(
            makeCalendar({
                columns: [makeColumn({ sessions: [makeSession()] })],
            }),
        );

        expect(within(header()).getByText('09.00–12.00')).toBeTruthy();

        cleanup();
        renderGrid(
            makeCalendar({
                columns: [
                    makeColumn({
                        sessions: [
                            makeSession({
                                branch_timezone: 'Asia/Makassar',
                                starts_at: '2026-11-30T01:00:00.000000Z',
                                ends_at: '2026-11-30T04:00:00.000000Z',
                            }),
                        ],
                    }),
                ],
            }),
        );

        expect(within(header()).getByText('09.00–12.00 WITA')).toBeTruthy();
    });
});

describe('CalendarGrid — bingkai di bawah top bar (N3)', () => {
    it('bingkai membuat konteks susun sendiri (isolate): z-index sumbu/bubble tidak keluar menimpa top bar', () => {
        renderGrid(makeCalendar());

        expect(byTest('calendar-frame').className).toContain('isolate');
    });
});

describe('CalendarGrid — kartu ringkas di lajur sempit Day (sesi beririsan, V4 T3)', () => {
    it('sesi beririsan (lajur ½ lebar): kartu ringkas (sesi tunggal di Day tetap biasa, diuji di atas)', () => {
        const appointments = [makeAppointment({ id: 1 })];

        renderGrid(
            makeCalendar({
                columns: [
                    makeColumn({
                        sessions: [
                            makeSession({
                                id: 1,
                                start_minute: 540,
                                end_minute: 720,
                                appointments,
                            }),
                            makeSession({
                                id: 2,
                                start_minute: 600,
                                end_minute: 780,
                                appointments: [makeAppointment({ id: 2 })],
                            }),
                        ],
                    }),
                ],
            }),
        );

        expect(allByTest('card-row-status')).toHaveLength(2);
    });
});

describe('CalendarGrid — Week view (design/04 §14.8)', () => {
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

    it('header = hari + tanggal dan "N pasien"; kolom hari min-w-40', () => {
        renderGrid(week, { view: 'week' });

        const first = byTest('calendar-column-header-day-2026-11-30');

        expect(within(first).getByText('Sen 30')).toBeTruthy();
        expect(within(first).getByText('2 pasien')).toBeTruthy();
        expect(
            byTest('calendar-column-day-2026-11-30').parentElement?.className,
        ).toContain('min-w-40');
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

describe('CalendarGrid — garis waktu sekarang (design/04 §14.7)', () => {
    beforeEach(() => vi.useFakeTimers());

    it('hari ini di rentang sumbu: garis --now-line + bubble jam zona sumbu, dekoratif', () => {
        vi.setSystemTime(new Date('2026-11-30T07:32:00Z')); // 14.32 WIB
        renderGrid(makeCalendar());

        const line = byTest('calendar-now-line');
        const bubble = byTest('calendar-now-bubble');

        expect(slot(line, '--slot-top')).toBe(
            'calc(392 * var(--slot-hour-height) / 60)',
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

describe('CalendarGrid — keyboard (design/07 §5)', () => {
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
                        doctor_id: 8,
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

    it('kartu baru disorot "Baru"', () => {
        renderGrid(calendar, { newAppointmentIds: new Set([5]) });

        expect(screen.getAllByText('Baru')).toHaveLength(1);
        expect(within(cards()[4]).getByText('Baru')).toBeTruthy();
    });
});
