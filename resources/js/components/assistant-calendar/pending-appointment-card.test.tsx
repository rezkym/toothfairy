import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { makePendingAppointment } from '@/components/assistant-calendar/calendar-fixtures';
import { PendingAppointmentCard } from '@/components/assistant-calendar/pending-appointment-card';

vi.mock('@inertiajs/react', () => ({ router: { post: vi.fn() } }));

afterEach(() => cleanup());

// Harapan: design/04 §14.5a (aksi cepat 28px desktop, D-315; label "Pindah jadwal" D-323) dan temuan V5 B9 (tombol 40px
// karena `md:size-10` varian icon) serta B11 (nama harus mendapat prioritas lebar; label/badge menyusut lebih dulu).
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

describe('PendingAppointmentCard — prioritas lebar nama (V5 B11)', () => {
    it('nama berbasis lebar isi dan menyusut paling akhir; label "Pindah jadwal" dan badge menyusut lebih dulu', () => {
        renderCard();

        const name = document.querySelector('[data-test="card-name"]');
        const label = document.querySelector(
            '[data-test="pending-reschedule"]',
        );
        // Teks badge di span dalam badge (V5b N1); kelas penyusutan ada di badge.
        const badge = screen
            .getByText('Belum disetujui')
            .closest('[data-slot="badge"]') as HTMLElement;

        expect(name?.className).toContain('flex-auto');
        expect(name?.className).toContain('truncate');
        expect(name?.className).not.toContain('flex-1');
        expect(label?.className).toContain('min-w-0');
        expect(label?.className).toContain('shrink-4');
        expect(label?.querySelector('span')?.className).toContain('truncate');
        expect(badge.className).toContain('shrink-4');
        expect(badge.className).toContain('min-w-0');
        expect(badge.className).not.toContain('shrink-0');
        // Teks badge yang menyusut terpotong dari kanan, bukan di tengah (cek ulang 390px).
        expect(badge.className).toContain('justify-start');
        expect(badge.className).not.toContain('justify-center');
    });
});

// V5b N1 (Wajib): badge "Belum disetujui" dan label "Pindah jadwal" tidak boleh terpotong tanpa elipsis ("B" di 768). Nama
// tetap terbaca; saat kotak sempit (container query < 16rem) teks menjadi sr-only dengan penanda visual + title.
describe('PendingAppointmentCard — badge dan label saat sempit (V5b N1)', () => {
    it('kotak adalah container query; teks badge terpotong dengan elipsis, sr-only saat sempit, dengan title', () => {
        // Kotak menunggu biasa (ambang 16rem); kotak "Pindah jadwal" diuji di blok V5c N8.
        renderCard(false);

        const root = document.querySelector('[data-test^="calendar-pending-"]');
        const badgeText = screen.getByText('Belum disetujui');
        const badge = badgeText.closest('[data-slot="badge"]') as HTMLElement;

        expect(root?.className).toContain('@container');
        expect(badgeText.tagName).toBe('SPAN');
        expect(badgeText.className).toContain('truncate');
        expect(badgeText.className).toContain('@max-3xs:sr-only');
        expect(badge.getAttribute('title')).toBe('Belum disetujui');
        expect(
            badge.querySelector('[data-test="pending-badge-dot"]')?.className,
        ).toContain('@max-3xs:block');
    });

    it('label "Pindah jadwal": ikon selalu tampak, teks elipsis lalu sr-only saat sempit, dengan title', () => {
        renderCard();

        const label = document.querySelector(
            '[data-test="pending-reschedule"]',
        ) as HTMLElement;
        const text = label.querySelector('span') as HTMLElement;

        expect(label.getAttribute('title')).toBe('Pindah jadwal');
        expect(text.textContent).toBe('Pindah jadwal');
        expect(text.className).toContain('truncate');
        // Ambang 24rem untuk kotak dengan dua label (V5c N8).
        expect(text.className).toContain('@max-sm:sr-only');
        expect(label.querySelector('svg')).not.toBeNull();
    });
});

// V5c N8: kotak "Pindah jadwal" punya dua label, jadi ambang sempitnya lebih besar (24rem): di bawahnya teks label dan
// badge menjadi sr-only, tampak ikon kalender 16px dan titik warning (+ title). Kotak menunggu biasa tetap 16rem.
describe('PendingAppointmentCard — ambang sempit "Pindah jadwal" (V5c N8)', () => {
    it('permintaan pindah jadwal: label dan badge sr-only di bawah 24rem; ikon 16px', () => {
        renderCard(true);

        const label = document.querySelector(
            '[data-test="pending-reschedule"]',
        ) as HTMLElement;
        const badgeText = screen.getByText('Belum disetujui');
        const dot = document.querySelector('[data-test="pending-badge-dot"]');

        expect(label.querySelector('span')?.className).toContain(
            '@max-sm:sr-only',
        );
        expect(badgeText.className).toContain('@max-sm:sr-only');
        expect(dot?.className).toContain('@max-sm:block');
        expect(label.querySelector('svg')?.getAttribute('class')).toContain(
            'size-4',
        );
    });

    it('kotak menunggu biasa tetap memakai ambang 16rem', () => {
        renderCard(false);

        const badgeText = screen.getByText('Belum disetujui');

        expect(badgeText.className).toContain('@max-3xs:sr-only');
        expect(badgeText.className).not.toContain('@max-sm:sr-only');
    });
});
