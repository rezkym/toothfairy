import { useHighlightedAppointments } from '@/components/assistant-calendar/use-highlighted-appointments';
import {
    act,
    renderHook,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { AppointmentCard } from '@/components/assistant-calendar/appointment-card';
import { makeAppointment } from '@/test-support/assistant-calendar/calendar-fixtures';
import type { CalendarAppointmentStatus } from '@/types/assistant-calendar';

afterEach(() => cleanup());

// Harapan: domains/08-assistant-calendar/ui-calendar-grid.md §3.4 (D-313, D-318; anatomi A1 §6): satu baris, tinggi h-8 desktop / min-h-11 ponsel, latar `-soft`
// tone tanpa border, ikon 16px tanpa kotak berwarna teks tone, nomor tanpa "No.", nama, titik `-solid` + teks status, tanpa
// No. RM/chip sumber (tetap di aria-label), aktif = cincin 2px `--primary`, `rounded-sm`; domains/08-assistant-calendar/ui.md §4 (`aria-label`
// "No. {n}, {nama}, {status_label}, {source_label}"). D-360/D-363 (rombak K4): peta warna khusus kalender (biru Terdaftar,
// kuning Menunggu, oranye HANYA Sedang Diperiksa, hijau Selesai, merah Terlambat, netral Tidak Hadir), teks status berwarna
// `-foreground` senada, nama 14/500 (Sedang Diperiksa 600, tanpa garis kiri), hover = cincin 1px `--input` (D-364).
const STATUS_CASES: [
    CalendarAppointmentStatus,
    string,
    string,
    string,
    string,
][] = [
    [
        'registered',
        'Terdaftar',
        'bg-info-soft',
        'text-info-foreground',
        'bg-info-solid',
    ],
    [
        'waiting',
        'Menunggu',
        'bg-warning-soft',
        'text-warning-foreground',
        'bg-warning-solid',
    ],
    [
        'in_service',
        'Sedang Diperiksa',
        'bg-primary-soft',
        'text-primary-active',
        'bg-primary',
    ],
    [
        'late',
        'Terlambat',
        'bg-danger-soft',
        'text-danger-foreground',
        'bg-danger-solid',
    ],
    [
        'completed',
        'Selesai',
        'bg-success-soft',
        'text-success-foreground',
        'bg-success-solid',
    ],
    [
        'no_show',
        'Tidak Hadir',
        'bg-muted',
        'text-neutral-foreground',
        'bg-muted-foreground',
    ],
];

function renderCard(
    props: Partial<Parameters<typeof AppointmentCard>[0]> = {},
) {
    const onOpen = vi.fn();

    render(
        <AppointmentCard
            appointment={makeAppointment({ queue_number: 3 })}
            isOpen={false}
            isNew={false}
            tabIndex={0}
            onOpen={onOpen}
            variant="full"
            phone={false}
            {...props}
        />,
    );

    return { onOpen, card: screen.getByRole('button') };
}

const byTest = (card: HTMLElement, id: string) =>
    card.querySelector<HTMLElement>(`[data-test="${id}"]`);

describe('AppointmentCard — isi dan aksesibilitas (domains/08-assistant-calendar/ui-calendar-grid.md §3.4)', () => {
    it('aria-label "No. 3, Budi Santoso, Terdaftar, Online"; nomor tanpa "No.", nama, teks status tampak; tanpa No. RM dan chip sumber', () => {
        const { card } = renderCard();

        expect(card.getAttribute('aria-label')).toBe(
            'No. 3, Budi Santoso, Terdaftar, Online',
        );
        expect(byTest(card, 'card-number')?.textContent).toBe('3');
        expect(card.textContent).not.toContain('No.');
        expect(card.textContent).toContain('Budi Santoso');
        expect(card.textContent).not.toContain('RM-0001');
        expect(screen.queryByText('Online')).toBeNull();
        expect(card.getAttribute('title')).toContain('Budi Santoso');
    });

    it('satu baris: tinggi h-8 (32px) desktop, rounded-sm, padding px-2 py-1.5, tanpa border, shrink-0', () => {
        const { card } = renderCard();

        expect(card.className).toContain('h-8');
        expect(card.className).toContain('rounded-sm');
        expect(card.className).toContain('px-2');
        expect(card.className).toContain('py-1.5');
        expect(card.className).toContain('shrink-0');
        expect(card.className).not.toMatch(/(^|\s)border(\s|$)/);
        expect(card.className).not.toContain('border-info-border');
        expect(card.className).not.toContain('min-h-16');
    });

    it('ponsel: min-h-11 (44px)', () => {
        const { card } = renderCard({ phone: true });

        expect(card.className).toContain('min-h-11');
        expect(card.className).not.toContain('h-8 ');
    });

    it('nama satu baris dengan elipsis 14px/500 (D-363); nomor 600 tabular-nums', () => {
        const { card } = renderCard();

        const name = byTest(card, 'card-name');

        expect(name?.className).toContain('truncate');
        expect(name?.className).toContain('text-sm');
        expect(name?.className).toContain('font-medium');
        expect(name?.className).not.toContain('font-semibold');
        expect(byTest(card, 'card-number')?.className).toContain(
            'font-semibold',
        );
        expect(byTest(card, 'card-number')?.className).toContain(
            'tabular-nums',
        );
    });

    it('tombol asli; aria-haspopup dialog; panel terbuka = aria-expanded + cincin ring-2 ring-primary (bukan border tebal)', () => {
        const { card } = renderCard({ isOpen: true });

        expect(card.tagName).toBe('BUTTON');
        expect(card.getAttribute('aria-haspopup')).toBe('dialog');
        expect(card.getAttribute('aria-expanded')).toBe('true');
        expect(card.className).toContain('ring-2');
        expect(card.className).toContain('ring-primary');
        expect(card.className).not.toContain('border-2');
    });

    it('roving tabindex dari props; klik memanggil onOpen dengan kartu sebagai pemicu', () => {
        const { card, onOpen } = renderCard({ tabIndex: -1 });

        expect(card.getAttribute('tabindex')).toBe('-1');

        fireEvent.click(card);

        expect(onOpen).toHaveBeenCalledWith(card);
    });

    it('kursor grab bila can_drag, pointer bila tidak', () => {
        const { card } = renderCard();

        expect(card.className).toContain('cursor-grab');

        cleanup();

        const other = renderCard({
            appointment: makeAppointment({
                status: 'completed',
                status_label: 'Selesai',
                can_drag: false,
                can_reorder: false,
                can_reschedule: false,
            }),
        }).card;

        expect(other.className).toContain('cursor-pointer');
        expect(other.className).not.toContain('cursor-grab');
    });

    it('sorot "Baru" hanya untuk kartu baru, dengan teks', () => {
        renderCard({ isNew: true });

        const badge = screen.getByText('Baru');

        expect(badge.className).toContain('bg-brand-pink-soft');
        expect(badge.className).toContain('text-foreground');

        cleanup();
        renderCard();

        expect(screen.queryByText('Baru')).toBeNull();
    });
});

describe('AppointmentCard — warna per status (domains/08-assistant-calendar/ui-calendar-grid.md §3.4)', () => {
    it.each(STATUS_CASES)(
        '%s: latar %s, ikon tanpa kotak + teks status %s, titik %s (D-363)',
        (status, label, background, iconColor, dot) => {
            const { card } = renderCard({
                appointment: makeAppointment({
                    status,
                    status_label: label,
                }),
            });
            const icon = byTest(card, 'card-status-icon');

            expect(card.className).toContain(background);
            // D-364: hover tidak menghapus warna status; cincin 1px --input.
            expect(card.className).toContain('hover:ring-1');
            expect(card.className).toContain('hover:ring-input');
            expect(card.className).not.toContain('hover:bg-accent');
            expect(icon?.tagName.toLowerCase()).toBe('svg');
            expect(icon?.getAttribute('class')).toContain(iconColor);
            expect(icon?.getAttribute('class')).toContain('size-4');
            expect(icon?.getAttribute('aria-hidden')).toBe('true');
            expect(byTest(card, 'card-status-dot')?.className).toContain(dot);
            expect(byTest(card, 'card-status-dot')?.className).toContain(
                'size-1.5',
            );

            const text = byTest(card, 'card-status-text');

            expect(text?.textContent).toBe(label);
            expect(text?.className).toContain('text-xs');
            expect(text?.className).toContain(iconColor);
            expect(text?.className).not.toContain('bg-');
        },
    );

    it('oranye hanya untuk Sedang Diperiksa (D-363); Sedang Diperiksa = tint --primary-soft + nama 600, tanpa garis kiri/border (D-364)', () => {
        const others = STATUS_CASES.filter(
            ([status]) => status !== 'in_service',
        );

        for (const [, , background, iconColor, dot] of others) {
            expect(`${background} ${iconColor} ${dot}`).not.toMatch(/primary/);
        }

        const { card } = renderCard({
            appointment: makeAppointment({
                status: 'in_service',
                status_label: 'Sedang Diperiksa',
            }),
        });

        expect(card.className).toContain('bg-primary-soft');
        expect(byTest(card, 'card-name')?.className).toContain('font-semibold');
        expect(card.className).not.toMatch(/border-l|(^|\s)border(\s|$)/);
    });
});

describe('AppointmentCard — varian sempit (Week 160px, lajur beririsan)', () => {
    const appointment = makeAppointment({
        queue_number: 5,
        patient_name: 'Vivi Namaga',
        status: 'in_service',
        status_label: 'Sedang Diperiksa',
    });

    it('narrow: nama elipsis, teks status sr-only, titik tetap', () => {
        const { card } = renderCard({ appointment, variant: 'narrow' });

        expect(byTest(card, 'card-name')?.textContent).toBe('Vivi Namaga');
        expect(byTest(card, 'card-status-text')?.className).toContain(
            'sr-only',
        );
        expect(byTest(card, 'card-status-dot')).not.toBeNull();
    });

    // R4 no. 4 (orchestrator K4r2): di varian sempit teks status tidak tampak, jadi `title` menyebut "Nama · Status".
    it.each(['narrow', 'tiny'] as const)(
        '%s: title "Nama · Status"',
        (variant) => {
            const { card } = renderCard({ appointment, variant });

            expect(card.getAttribute('title')).toBe(
                'Vivi Namaga · Sedang Diperiksa',
            );
        },
    );

    // D-377: teks status disembunyikan PER KOTAK hanya bila nama kotak itu tidak mencapai 48px dengan status tampil
    // (lebar kotak perkiraan `cardPx` dari aturan muat; tanpa ambang tetap 16rem). `title` selalu "Nama · Status".
    it.each([
        [269, false],
        [171, true],
    ])(
        'full, Sedang Diperiksa, kotak %ipx: teks status sr-only = %s',
        (cardPx, hidden) => {
            const { card } = renderCard({
                appointment,
                variant: 'full',
                cardPx,
            });
            const status = byTest(card, 'card-status-text')?.className ?? '';

            expect(/(?:^|\s)sr-only(?:\s|$)/.test(status)).toBe(hidden);
            expect(status).not.toContain('@max-');
            expect(card.className).not.toContain('@container');
            expect(card.getAttribute('title')).toBe(
                'Vivi Namaga · Sedang Diperiksa',
            );
        },
    );

    it('full tanpa lebar diketahui: teks status tampak', () => {
        const { card } = renderCard({ appointment, variant: 'full' });

        expect(byTest(card, 'card-status-text')?.className).not.toMatch(
            /(?:^|\s)sr-only(?:\s|$)/,
        );
    });

    it('tiny (< 120px): hanya nomor + inisial nama; aria-label tetap lengkap', () => {
        const { card } = renderCard({ appointment, variant: 'tiny' });

        expect(byTest(card, 'card-name')?.textContent).toBe('VN');
        expect(byTest(card, 'card-number')?.textContent).toBe('5');
        expect(card.getAttribute('aria-label')).toBe(
            'No. 5, Vivi Namaga, Sedang Diperiksa, Online',
        );
    });
});

describe('AppointmentCard — asal drag (domains/08-assistant-calendar/ui-calendar-grid.md §3.6 "Mulai")', () => {
    it('kotak asal menjadi bayangan: latar --muted, border putus-putus --input, teks tetap penuh (tanpa opacity)', () => {
        const { card } = renderCard({ isDragSource: true });

        expect(card.className).toContain('bg-muted');
        expect(card.className).toContain('border-dashed');
        expect(card.className).toContain('border-input');
        expect(card.className).not.toContain('bg-info-soft');
        expect(card.className).not.toContain('opacity');
    });
});

describe('D-1162, D-1163: sorot Baru sesudah keputusan status', () => {
    it.each([
        ['full', true, 1, 231],
        ['full', false, 1, 172],
        ['narrow', false, 1, 172],
        ['tiny', false, 1, 172],
        ['full', true, 123, 249],
    ] as const)(
        '%s, status %s, nomor %i: batas badge %i px',
        (variant, showStatus, number, limit) => {
            for (const width of [limit - 1, limit, null]) {
                const { card } = renderCard({
                    appointment: makeAppointment({ queue_number: number }),
                    variant,
                    showStatus,
                    cardPx: width,
                    isNew: true,
                });
                const icon = card.querySelector('[data-test="card-new-icon"]');
                const badge = width === null || width === limit;
                expect(card.textContent?.includes('Baru')).toBe(badge);
                expect(
                    Boolean(
                        card.querySelector('[data-test="card-status-dot"]'),
                    ),
                ).toBe(badge);
                expect(card.classList.contains('bg-brand-pink-soft')).toBe(
                    !badge,
                );
                expect(
                    card
                        .querySelector('[data-test="card-status-text"]')
                        ?.classList.contains('sr-only'),
                ).toBe(!showStatus);
                if (badge) {
                    expect(icon).toBeNull();
                } else {
                    expect(icon?.getAttribute('aria-hidden')).toBe('true');
                    expect(icon?.classList.contains('-mx-0.75')).toBe(true);
                    expect(icon?.classList.contains('size-3')).toBe(true);
                }
                expect(card.getAttribute('aria-label')).toBe(
                    'No. ' + number + ', Budi Santoso, Terdaftar, Online, Baru',
                );
                expect(card.title).toBe('Budi Santoso · Terdaftar, Baru');
                cleanup();
            }
        },
    );

    it.each([null, 231, 150])(
        'D-1163: nama aksesibel dan judul pada lebar %s',
        (cardPx) => {
            const { card } = renderCard({ cardPx, isNew: true });
            expect(card.getAttribute('aria-label')).toBe(
                'No. 3, Budi Santoso, Terdaftar, Online, Baru',
            );
            expect(card.title).toBe('Budi Santoso · Terdaftar, Baru');
        },
    );

    it('D-1162: sumber drag tetap memakai latar seret', () => {
        const { card } = renderCard({
            cardPx: 150,
            isNew: true,
            isDragSource: true,
        });
        expect(card.classList.contains('bg-muted')).toBe(true);
        expect(card.classList.contains('bg-brand-pink-soft')).toBe(false);
        expect(
            card.querySelector('[data-test="card-new-icon"]'),
        ).not.toBeNull();
    });

    it('D-1162: setelah 30 detik titik kembali pada tombol yang sama dan fokus tetap', () => {
        vi.useFakeTimers();
        try {
            const { result } = renderHook(useHighlightedAppointments);
            act(() => result.current.highlight(1));
            const card = () => (
                <AppointmentCard
                    appointment={makeAppointment()}
                    isNew={result.current.ids.has(1)}
                    cardPx={150}
                    isOpen={false}
                    tabIndex={0}
                    onOpen={vi.fn()}
                    variant="narrow"
                    phone={false}
                />
            );
            const { rerender } = render(card());
            const button = screen.getByRole('button');
            button.focus();
            act(() => {
                vi.advanceTimersByTime(29999);
            });
            rerender(card());
            expect(
                button.querySelector('[data-test="card-new-icon"]'),
            ).not.toBeNull();
            act(() => {
                vi.advanceTimersByTime(1);
            });
            rerender(card());
            expect(screen.getByRole('button')).toBe(button);
            expect(document.activeElement).toBe(button);
            expect(
                button.querySelector('[data-test="card-new-icon"]'),
            ).toBeNull();
            expect(
                button.querySelector('[data-test="card-status-dot"]'),
            ).not.toBeNull();
            expect(button.title).toBe('Budi Santoso · Terdaftar');
            expect(button.getAttribute('aria-label')).toBe(
                'No. 1, Budi Santoso, Terdaftar, Online',
            );
        } finally {
            vi.useRealTimers();
        }
    });
});
