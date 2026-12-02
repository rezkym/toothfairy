import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { makePendingAppointment } from '@/components/assistant-calendar/calendar-fixtures';
import { PendingAppointmentCard } from '@/components/assistant-calendar/pending-appointment-card';

vi.mock('@inertiajs/react', () => ({ router: { post: vi.fn() } }));

afterEach(() => cleanup());

// Harapan: design/04 §14.5a (aksi cepat 28px desktop, D-315; label "Pindah jadwal" D-323), temuan V5 B9 (tombol 40px
// karena `md:size-10` varian icon), dan D-375 (penanda menunggu tidak pernah terpotong).
function renderCard(isRescheduleRequest = true) {
    render(
        <PendingAppointmentCard
            pending={makePendingAppointment({
                patient_name: 'Uji Fiktif Bakiadi Dongoran',
                is_reschedule_request: isRescheduleRequest,
            })}
            range="09.00–12.00 WIB"
            isOpen={false}
            tabIndex={0}
            variant="full"
            phone={false}
            onOpen={vi.fn()}
            onReject={vi.fn()}
            onChanged={vi.fn()}
        />,
    );
}

describe('PendingAppointmentCard — ukuran aksi cepat (V5 B9)', () => {
    it('Setujui/Tolak 28px juga di ≥768px (mengalahkan md:size-10 varian icon)', () => {
        renderCard();

        for (const name of [
            'Setujui Uji Fiktif Bakiadi Dongoran',
            'Tolak Uji Fiktif Bakiadi Dongoran',
        ]) {
            const button = screen.getByRole('button', { name });

            expect(button.className).toContain('size-7');
            expect(button.className).toContain('md:size-7');
            expect(button.className).not.toContain('md:size-10');
        }
    });
});

// D-375 (R4 putaran 2, P2-1) menggantikan V5 B11, V5b N1, dan V5c N8: penanda tidak pernah menyusut di tengah huruf
// (design/04 §5: pil `white-space: nowrap`, tidak pernah terpotong). Nama mendapat sisa ruang; badge dan label "Pindah
// jadwal" utuh atau tidak tampak sama sekali. Saat sempit tampak SATU penanda utuh: titik warning tanpa pil (menunggu
// biasa) atau ikon kalender 16px (pindah jadwal). Status tetap berteks di `title` kotak (seperti D-374).
describe('PendingAppointmentCard — penanda utuh, nama mendapat sisa ruang (D-375)', () => {
    it('nama berbasis lebar isi dan satu-satunya yang menyusut', () => {
        renderCard();

        const name = document.querySelector('[data-test="card-name"]');

        expect(name?.className).toContain('flex-auto');
        expect(name?.className).toContain('min-w-0');
        expect(name?.className).toContain('truncate');
    });

    it('badge "Belum disetujui" tidak menyusut dan tidak dipotong; hilang utuh di bawah 16rem', () => {
        for (const reschedule of [false, true]) {
            renderCard(reschedule);

            const badgeText = screen.getByText('Belum disetujui');
            const badge = badgeText.closest(
                '[data-slot="badge"]',
            ) as HTMLElement;

            expect(badge.className).toContain('shrink-0');
            expect(badge.className).not.toContain('min-w-0');
            expect(badge.className).not.toContain('shrink-4');
            expect(badge.className).toContain('@max-3xs:hidden');
            expect(badgeText.className).not.toContain('truncate');
            expect(badgeText.className).not.toContain('sr-only');
            // Tidak ada titik di dalam pil (pil berisi titik saja = pil kosong).
            expect(
                badge.querySelector('[data-test="pending-badge-dot"]'),
            ).toBeNull();
            cleanup();
        }
    });

    it('menunggu biasa: titik warning tanpa pil tampak hanya saat badge hilang', () => {
        renderCard(false);

        const dot = document.querySelector(
            '[data-test="pending-dot"]',
        ) as HTMLElement;

        expect(dot).not.toBeNull();
        expect(dot.closest('[data-slot="badge"]')).toBeNull();
        expect(dot.className).toContain('hidden');
        expect(dot.className).toContain('@max-3xs:block');
        expect(dot.className).toContain('shrink-0');
    });

    it('pindah jadwal: ikon 16px selalu utuh (penanda tunggal saat sempit), teks utuh atau sr-only, tanpa titik', () => {
        renderCard(true);

        const label = document.querySelector(
            '[data-test="pending-reschedule"]',
        ) as HTMLElement;
        const text = label.querySelector('span') as HTMLElement;

        expect(label.className).toContain('shrink-0');
        expect(label.className).not.toContain('shrink-4');
        expect(label.querySelector('svg')?.getAttribute('class')).toContain(
            'size-4',
        );
        expect(label.querySelector('svg')?.getAttribute('class')).toContain(
            'shrink-0',
        );
        expect(text.textContent).toBe('Pindah jadwal');
        expect(text.className).not.toContain('truncate');
        expect(text.className).toContain('whitespace-nowrap');
        expect(text.className).toContain('@max-sm:sr-only');
        expect(document.querySelector('[data-test="pending-dot"]')).toBeNull();
    });

    it('status tetap berteks di title kotak', () => {
        renderCard(false);
        expect(
            document
                .querySelector('[data-test^="calendar-card-"]')
                ?.getAttribute('title'),
        ).toBe('Uji Fiktif Bakiadi Dongoran · Belum disetujui');
        cleanup();

        renderCard(true);
        expect(
            document
                .querySelector('[data-test^="calendar-card-"]')
                ?.getAttribute('title'),
        ).toBe('Uji Fiktif Bakiadi Dongoran · Belum disetujui · Pindah jadwal');
    });
});
