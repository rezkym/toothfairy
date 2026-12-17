import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { SessionCard } from '@/components/booking/session-card';
import type { SessionCardSession } from '@/components/booking/session-card';

// Harapan dari domains/04-booking/ui.md §3.1 (isi + tabel state kartu sesi), design/04-components/02-cards-alerts-badges.md §8.2 (tone SessionState & hitungan),
// D-107 butir 2 (kartu publik baca-saja; Terpilih/Sudah terdaftar untuk M4) dan 3b–3d.
// 01.00Z–05.00Z = 08.00–12.00 WIB.
const OPEN: SessionCardSession = {
    id: 7,
    branch_name: 'Cabang Utama',
    branch_timezone: 'Asia/Jakarta',
    starts_at: '2036-11-10T01:00:00.000000Z',
    ends_at: '2036-11-10T05:00:00.000000Z',
    capacity: 5,
    remaining_capacity: 3,
    is_full: false,
    state: 'open',
    state_label: 'Dibuka',
    is_running: false,
    is_finished: false,
    can_book: true,
};

function byTest(id: string): HTMLElement {
    const element = document.querySelector<HTMLElement>(`[data-test="${id}"]`);

    if (!element) {
        throw new Error(`[data-test="${id}"] tidak ditemukan`);
    }

    return element;
}

afterEach(() => cleanup());

function card(): HTMLElement {
    return byTest('session-card-7');
}

function badge(): HTMLElement | null {
    return card().querySelector('[data-slot="badge"]');
}

describe('SessionCard — isi (domains/04-booking/ui.md §3.1)', () => {
    it('jam di zona cabang, cabang, dan sisa kuota', () => {
        render(<SessionCard session={OPEN} />);

        expect(screen.getByText('08.00–12.00 WIB').className).toContain(
            'font-semibold',
        );
        expect(screen.getByText('Cabang Utama').className).toContain(
            'text-muted-foreground',
        );
        expect(screen.getByText('3 dari 5')).toBeTruthy();
        expect(screen.getByText('sisa kuota')).toBeTruthy();
    });
});

describe('SessionCard — state (domains/04-booking/ui.md §3.1, D-107 3c)', () => {
    it('Tersedia: latar kartu + border, tanpa badge', () => {
        render(<SessionCard session={OPEN} />);

        expect(card().className).toContain('bg-card');
        expect(card().className).toContain('border-border');
        expect(badge()).toBeNull();
        expect(screen.queryByText('Tinggal 1')).toBeNull();
    });

    it('Kuota tinggal 1: teks warning "Tinggal 1"', () => {
        render(<SessionCard session={{ ...OPEN, remaining_capacity: 1 }} />);

        expect(screen.getByText('Tinggal 1').className).toContain(
            'text-warning-foreground',
        );
        expect(card().className).toContain('bg-card');
    });

    it('Penuh: latar muted + badge neutral "Penuh"', () => {
        render(
            <SessionCard
                session={{
                    ...OPEN,
                    remaining_capacity: 0,
                    is_full: true,
                    can_book: false,
                }}
            />,
        );

        expect(card().className).toContain('bg-muted');
        expect(badge()?.textContent).toBe('Penuh');
        expect(badge()?.getAttribute('data-tone')).toBe('neutral');
    });

    it.each([
        ['closed', 'Ditutup', 'neutral'],
        ['cancelled', 'Dibatalkan', 'danger'],
    ])(
        'Ditutup/dibatalkan (%s): latar muted + badge label server',
        (state, label, tone) => {
            render(
                <SessionCard
                    session={{
                        ...OPEN,
                        state,
                        state_label: label,
                        can_book: false,
                    }}
                />,
            );

            expect(card().className).toContain('bg-muted');
            expect(badge()?.textContent).toBe(label);
            expect(badge()?.getAttribute('data-tone')).toBe(tone);
        },
    );

    it('Ditutup lebih diutamakan daripada Penuh', () => {
        render(
            <SessionCard
                session={{
                    ...OPEN,
                    state: 'closed',
                    state_label: 'Ditutup',
                    is_full: true,
                    remaining_capacity: 0,
                    can_book: false,
                }}
            />,
        );

        expect(badge()?.textContent).toBe('Ditutup');
    });

    it('Sudah selesai: latar muted + badge neutral "Selesai"', () => {
        render(
            <SessionCard
                session={{ ...OPEN, is_finished: true, can_book: false }}
            />,
        );

        expect(card().className).toContain('bg-muted');
        expect(badge()?.textContent).toBe('Selesai');
        expect(badge()?.getAttribute('data-tone')).toBe('neutral');
    });

    it('Sedang berjalan: badge brand "Sedang berjalan", tetap tersedia', () => {
        render(<SessionCard session={{ ...OPEN, is_running: true }} />);

        expect(badge()?.textContent).toBe('Sedang berjalan');
        expect(badge()?.getAttribute('data-tone')).toBe('brand');
        expect(card().className).toContain('bg-card');
    });

    it('Sedang berjalan tetapi penuh: badge "Penuh"', () => {
        render(
            <SessionCard
                session={{
                    ...OPEN,
                    is_running: true,
                    is_full: true,
                    remaining_capacity: 0,
                    can_book: false,
                }}
            />,
        );

        expect(badge()?.textContent).toBe('Penuh');
    });

    it('D-107 3d: sisa negatif tampil 0 + badge Penuh', () => {
        render(
            <SessionCard
                session={{
                    ...OPEN,
                    remaining_capacity: -1,
                    is_full: true,
                    can_book: false,
                }}
            />,
        );

        expect(screen.getByText('0 dari 5')).toBeTruthy();
        expect(badge()?.textContent).toBe('Penuh');
    });
});

describe('SessionCard — baca-saja (D-107 butir 2)', () => {
    it('tanpa onSelect kartu bukan tombol/radio', () => {
        render(<SessionCard session={OPEN} />);

        expect(screen.queryByRole('radio')).toBeNull();
        expect(screen.queryByRole('button')).toBeNull();
    });
});

describe('SessionCard — dapat dipilih (untuk M4, domains/04-booking/ui.md §3.1)', () => {
    it('Tersedia: radio, klik memilih', () => {
        const onSelect = vi.fn();
        render(<SessionCard session={OPEN} onSelect={onSelect} />);

        const radio = screen.getByRole('radio');

        expect(radio.getAttribute('aria-checked')).toBe('false');
        expect(radio.getAttribute('aria-disabled')).toBeNull();
        fireEvent.click(radio);
        expect(onSelect).toHaveBeenCalledTimes(1);
    });

    it('Terpilih: latar primary-soft + border kiri 3px primary', () => {
        render(<SessionCard session={OPEN} selected onSelect={() => {}} />);

        const radio = screen.getByRole('radio');

        expect(radio.getAttribute('aria-checked')).toBe('true');
        expect(radio.className).toContain('bg-primary-soft');
        expect(radio.className).toContain('border-l-3');
        expect(radio.className).toContain('border-l-primary');
    });

    it('Penuh: bisa difokus untuk dibaca, aria-disabled, klik tidak memilih', () => {
        const onSelect = vi.fn();
        render(
            <SessionCard
                session={{
                    ...OPEN,
                    remaining_capacity: 0,
                    is_full: true,
                    can_book: false,
                }}
                onSelect={onSelect}
            />,
        );

        const radio = screen.getByRole('radio');

        expect(radio.getAttribute('aria-disabled')).toBe('true');
        expect(radio.tabIndex).toBe(0);
        fireEvent.click(radio);
        expect(onSelect).not.toHaveBeenCalled();
    });

    it('Sudah terdaftar: border putus-putus danger + teks nama pasien, tidak bisa dipilih', () => {
        const onSelect = vi.fn();
        render(
            <SessionCard
                session={OPEN}
                registeredPatientName="Siti Aminah"
                onSelect={onSelect}
            />,
        );

        const radio = screen.getByRole('radio');

        expect(radio.className).toContain('border-dashed');
        expect(radio.className).toContain('border-danger-solid');
        expect(
            screen.getByText('Siti Aminah sudah terdaftar di sesi ini'),
        ).toBeTruthy();
        expect(radio.getAttribute('aria-disabled')).toBe('true');
        fireEvent.click(radio);
        expect(onSelect).not.toHaveBeenCalled();
    });

    it('Tersedia: hover accent dan fokus terlihat (cincin --ring 2px berjarak 2px, D-114)', () => {
        render(<SessionCard session={OPEN} onSelect={() => {}} />);

        const radio = screen.getByRole('radio');

        expect(radio.className).toContain('hover:bg-accent');
        expect(radio.className).toContain('focus-visible:outline-solid');
        expect(radio.className).toContain('focus-visible:outline-2');
        expect(radio.className).toContain('focus-visible:outline-offset-2');
        expect(radio.className).toContain('focus-visible:outline-ring');
        expect(radio.className).not.toContain('ring-[3px]');
        expect(radio.className).not.toContain('ring-ring/50');
    });
});

describe('SessionCard — kaki kartu publik (domains/03-schedule-sessions/ui.md §2, D-158 butir 5)', () => {
    it('footer tampil di dalam kartu baca-saja pada baris tersendiri', () => {
        render(
            <SessionCard
                session={OPEN}
                footer={<span data-test="footer-probe">probe</span>}
            />,
        );

        const footer = byTest('footer-probe');

        expect(card().contains(footer)).toBe(true);
        expect(card().className).toContain('flex-wrap');
        expect(footer.parentElement?.className).toContain('basis-full');
    });

    it('tanpa footer kartu tidak berubah (tanpa flex-wrap)', () => {
        render(<SessionCard session={OPEN} />);

        expect(card().className).not.toContain('flex-wrap');
    });
});

// Kalimat baku jadwal mundur untuk pasien: domains/05-queue/ui.md §4 dan D-703; letak di kartu sesi: D-716 (05-queue/spec.md §7).
const DELAY_SENTENCE =
    'Pelayanan diperkirakan mundur sekitar 40 menit. Terima kasih atas kesabaran Anda.';

describe('SessionCard — jadwal mundur (domains/05-queue/ui.md §4, D-716)', () => {
    it('showDelay + delay_minutes → kalimat baku di kolom kiri, sesudah cabang, 14px warna teks utama, tanpa live region', () => {
        render(
            <SessionCard session={{ ...OPEN, delay_minutes: 40 }} showDelay />,
        );

        const sentence = byTest('session-card-delay-7');

        expect(sentence.textContent).toBe(DELAY_SENTENCE);
        expect(sentence.className).toContain('text-sm');
        expect(sentence.className).not.toContain('text-muted-foreground');
        expect(card().querySelector('[aria-live]')).toBeNull();
        expect(
            screen.getByText('Cabang Utama').compareDocumentPosition(sentence) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        // Kuota di kanan tetap terbaca.
        expect(screen.getByText('3 dari 5')).toBeTruthy();
    });

    it('tanpa showDelay (halaman walk-in petugas) kalimat tidak tampil walau data ada', () => {
        render(<SessionCard session={{ ...OPEN, delay_minutes: 40 }} />);

        expect(
            document.querySelector('[data-test="session-card-delay-7"]'),
        ).toBeNull();
        expect(card().textContent).not.toContain('mundur');
    });

    it('showDelay tanpa jadwal mundur (null atau tidak ada) → tidak ada kalimat', () => {
        const view = render(
            <SessionCard
                session={{ ...OPEN, delay_minutes: null }}
                showDelay
            />,
        );

        expect(
            document.querySelector('[data-test="session-card-delay-7"]'),
        ).toBeNull();

        view.rerender(<SessionCard session={OPEN} showDelay />);
        expect(
            document.querySelector('[data-test="session-card-delay-7"]'),
        ).toBeNull();
    });

    it('kartu interaktif (radio): kalimat inline di dalam tombol, tanpa elemen blok yang tidak valid di dalam button', () => {
        render(
            <SessionCard
                session={{ ...OPEN, delay_minutes: 40 }}
                showDelay
                onSelect={() => {}}
            />,
        );

        const sentence = byTest('session-card-delay-7');

        expect(card().getAttribute('role')).toBe('radio');
        expect(card().contains(sentence)).toBe(true);
        expect(sentence.tagName).toBe('SPAN');
        expect(card().querySelector('p, div')).toBeNull();
    });
});
