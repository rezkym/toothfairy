import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { CARD_UNITS } from '@/components/assistant-calendar/calendar-geometry';
import { AppointmentCard } from '@/components/assistant-calendar/appointment-card';
import { makeAppointment } from '@/components/assistant-calendar/calendar-fixtures';
import type { CalendarAppointmentStatus } from '@/types/assistant-calendar';

afterEach(() => cleanup());

// Harapan: design/04 §14.5 (tabel tone → latar `-soft`, kotak ikon `-solid`, ikon; baris 1 "No. n" + nama + badge;
// baris 2 chip `source_short_label` + No. RM; aktif = border primary; hover accent; tinggi ≥44px), design/07 §2d dan §5
// (`aria-label` "No. {n}, {nama}, {status_label}", `aria-haspopup="dialog"`, `aria-expanded` bila panel terbuka).
const STATUS_CASES: [CalendarAppointmentStatus, string, string, string][] = [
    ['registered', 'Terdaftar', 'bg-info-soft', 'bg-info-solid'],
    ['waiting', 'Menunggu', 'bg-primary-soft', 'bg-primary'],
    ['in_service', 'Sedang Diperiksa', 'bg-primary-soft', 'bg-primary'],
    ['late', 'Terlambat', 'bg-warning-soft', 'bg-warning-solid'],
    ['completed', 'Selesai', 'bg-success-soft', 'bg-success-solid'],
    ['no_show', 'Tidak Hadir', 'bg-danger-soft', 'bg-danger-solid'],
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
            {...props}
        />,
    );

    return { onOpen, card: screen.getByRole('button') };
}

describe('AppointmentCard — isi dan aksesibilitas', () => {
    it('aria-label "No. 3, Budi Santoso, Terdaftar" dan nama, nomor, RM, chip sumber, badge terlihat', () => {
        const { card } = renderCard();

        expect(card.getAttribute('aria-label')).toBe(
            'No. 3, Budi Santoso, Terdaftar',
        );
        expect(card.textContent).toContain('No. 3');
        expect(card.textContent).toContain('Budi Santoso');
        expect(card.textContent).toContain('RM-0001');
        expect(screen.getByText('Terdaftar').className).toContain(
            'bg-info-soft',
        );
    });

    it('chip sumber memakai source_short_label dari server, bukan label lengkap (D-312 U3 (4))', () => {
        renderCard({
            appointment: makeAppointment({
                source: 'offline',
                source_label: 'Langsung (petugas)',
                source_short_label: 'Langsung',
            }),
        });

        const chip = screen.getByText('Langsung');

        expect(chip.className).toContain('rounded-full');
        expect(chip.className).toContain('bg-card');
        expect(screen.queryByText('Langsung (petugas)')).toBeNull();
    });

    it('tinggi minimum dari skala spasi (min-h-16 = 64px = tinggi isi, ≥ 44px) dan tidak menyusut di bingkai gulir flex (V4 T2)', () => {
        const { card } = renderCard();

        // Isi dua baris utuh = 64px; `min-h-11` + `shrink` membuat kartu 44px sehingga baris chip/No. RM terpotong.
        expect(card.className).toContain('min-h-16');
        // Konstanta skala tinggi jam (T1) mengacu tinggi kartu ini: satu sumber angka.
        expect(card.className).toContain(`min-h-${CARD_UNITS.day}`);
        expect(card.className).not.toContain('min-h-11');
        expect(card.className).toContain('shrink-0');
    });

    it('tombol asli dan menandai dialog yang dibuka', () => {
        const { card } = renderCard();

        expect(card.tagName).toBe('BUTTON');
        expect(card.className).toContain('rounded-lg');
        expect(card.getAttribute('aria-haspopup')).toBe('dialog');
        expect(card.getAttribute('aria-expanded')).toBe('false');
    });

    it('panel terbuka: aria-expanded true dan border primary 2px', () => {
        const { card } = renderCard({ isOpen: true });

        expect(card.getAttribute('aria-expanded')).toBe('true');
        expect(card.className).toContain('border-primary');
        expect(card.className).toContain('border-2');
    });

    it('roving tabindex: tabIndex dari props', () => {
        const { card } = renderCard({ tabIndex: -1 });

        expect(card.getAttribute('tabindex')).toBe('-1');
    });

    it('klik memanggil onOpen dengan elemen kartu sebagai pemicu', () => {
        const { card, onOpen } = renderCard();

        fireEvent.click(card);

        expect(onOpen).toHaveBeenCalledWith(card);
    });

    it('sorot "Baru" hanya untuk kartu baru, dengan teks (bukan hanya warna)', () => {
        renderCard({ isNew: true });

        const badge = screen.getByText('Baru');

        expect(badge.className).toContain('bg-brand-pink-soft');
        expect(badge.className).toContain('text-foreground');
    });

    it('tanpa isNew tidak ada "Baru"', () => {
        renderCard();

        expect(screen.queryByText('Baru')).toBeNull();
    });
});

describe('AppointmentCard — warna per status lewat tone (design/04 §14.5)', () => {
    it.each(STATUS_CASES)(
        '%s: latar %s',
        (status, label, cardClass, boxClass) => {
            const { card } = renderCard({
                appointment: makeAppointment({
                    status,
                    status_label: label,
                }),
            });
            const box = card.querySelector('[data-test="card-status-icon"]');

            expect(card.className).toContain(cardClass);
            expect(box?.className).toContain(boxClass);
            expect(box?.className).toContain('size-6');
            expect(box?.className).toContain('rounded-md');
            expect(box?.querySelector('svg')?.getAttribute('aria-hidden')).toBe(
                'true',
            );
            expect(card.className).toContain('hover:bg-accent');
        },
    );

    it('Sedang Diperiksa memakai badge brand-solid (putih di atas --primary), Menunggu badge brand', () => {
        renderCard({
            appointment: makeAppointment({
                status: 'in_service',
                status_label: 'Sedang Diperiksa',
            }),
        });

        expect(screen.getByText('Sedang Diperiksa').className).toContain(
            'bg-primary text-primary-foreground',
        );
    });
});

describe('AppointmentCard — varian ringkas untuk kolom sempit (Minggu, V4 T3)', () => {
    const appointment = makeAppointment({
        queue_number: 5,
        patient_name: 'Vivi Namaga',
        status: 'in_service',
        status_label: 'Sedang Diperiksa',
    });
    const mainRow = (card: HTMLElement) =>
        card.querySelector('[data-test="card-row-main"]');
    const statusRow = (card: HTMLElement) =>
        card.querySelector('[data-test="card-row-status"]');

    it('bawaan: badge status satu baris dengan nama (tanpa baris status sendiri)', () => {
        const { card } = renderCard({ appointment });

        expect(statusRow(card)).toBeNull();
        expect(
            mainRow(card)?.contains(screen.getByText('Sedang Diperiksa')),
        ).toBe(true);
    });

    const nameRow = (card: HTMLElement) =>
        card.querySelector('[data-test="card-row-name"]');

    it('compact (T3 sisa): nama pasien satu baris selebar kartu dengan elipsis; ikon + No. di baris lain; status TEKS penuh di baris sendiri', () => {
        const { card } = renderCard({ appointment, compact: true });
        const name = screen.getByText('Vivi Namaga');

        expect(nameRow(card)?.contains(name)).toBe(true);
        expect(mainRow(card)?.contains(name)).toBe(false);
        expect(mainRow(card)?.textContent).toContain('No. 5');
        expect(
            mainRow(card)?.querySelector('[data-test="card-status-icon"]'),
        ).not.toBeNull();
        expect(name.className).toContain('truncate');
        expect(name.className).toContain('min-w-0');
        expect(nameRow(card)?.className).toContain('w-full');

        const badge = screen.getByText('Sedang Diperiksa');

        expect(statusRow(card)?.contains(badge)).toBe(true);
        expect(mainRow(card)?.contains(badge)).toBe(false);
        expect(badge.className).toContain('bg-primary text-primary-foreground');
        expect(badge.className).not.toContain('truncate');
        expect(badge.className).toContain('whitespace-nowrap');
    });

    it('compact: urutan baris ikon+No., nama, status, chip+RM dan tinggi minimum 29 satuan (116px)', () => {
        const { card } = renderCard({ appointment, compact: true });
        const order = [
            ...card.querySelectorAll('[data-test^="card-row-"]'),
        ].map((row) => row.getAttribute('data-test'));

        expect(order).toEqual([
            'card-row-main',
            'card-row-name',
            'card-row-status',
            'card-row-source',
        ]);
        expect(card.className).toContain(`min-h-${CARD_UNITS.compact}`);
        expect(card.className).toContain('shrink-0');
    });

    it('compact: chip sumber dan No. RM tetap ada; aria-label sama dengan bawaan', () => {
        const { card } = renderCard({ appointment, compact: true });

        expect(card.getAttribute('aria-label')).toBe(
            'No. 5, Vivi Namaga, Sedang Diperiksa',
        );
        expect(screen.getByText('Online')).toBeTruthy();
        expect(screen.getByText('RM-0001').className).toContain('truncate');
    });
});
