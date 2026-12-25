import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { makePendingAppointment } from '@/test-support/assistant-calendar/calendar-fixtures';
import { PendingAppointmentCard } from '@/components/assistant-calendar/pending-appointment-card';

const post = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({ router: { post } }));

afterEach(() => cleanup());

// Harapan: domains/08-assistant-calendar/ui-calendar-grid.md §3.5 (aksi cepat 28px desktop, D-315; label "Pindah jadwal" D-323), temuan V5 B9 (tombol 40px
// karena `md:size-10` varian icon), dan D-375/D-377 (penanda menunggu tidak pernah terpotong, diputuskan per lebar kotak).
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
            onApprove={vi.fn()}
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

// D-375 (R4 putaran 2, P2-1) + D-377: penanda tidak pernah menyusut di tengah huruf (design/04-components/02-cards-alerts-badges.md §7). Nama satu-satunya yang
// menyusut; badge dan teks "Pindah jadwal" utuh atau tidak tampak. Tampak/tidaknya diputuskan per lebar kotak perkiraan
// (`cardPx`, angka terukur D-377: dasar 58 titik / 68 pindah jadwal, badge +100 / +114, teks "Pindah jadwal" +83) agar nama
// ≥ 48px, bukan ambang tetap 16rem/24rem. Saat sempit tampak SATU penanda utuh: titik warning tanpa pil (menunggu biasa) atau
// ikon kalender 16px (pindah jadwal). Status tetap berteks di `title` kotak.
function renderSized(isRescheduleRequest: boolean, cardPx: number | null) {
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
            cardPx={cardPx}
            onOpen={vi.fn()}
            onReject={vi.fn()}
            onApprove={vi.fn()}
        />,
    );
}

function badgeOf(): HTMLElement {
    return screen
        .getByText('Belum disetujui')
        .closest('[data-slot="badge"]') as HTMLElement;
}

const hiddenClass = (element: Element | null) =>
    /(?:^|\s)hidden(?:\s|$)/.test(element?.className ?? '');

describe('PendingAppointmentCard — penanda utuh per lebar kotak (D-375, D-377)', () => {
    it('nama berbasis lebar isi dan satu-satunya yang menyusut; badge tidak menyusut atau dipotong', () => {
        renderSized(false, 300);

        const name = document.querySelector('[data-test="card-name"]');

        expect(name?.className).toContain('flex-auto');
        expect(name?.className).toContain('min-w-0');
        expect(name?.className).toContain('truncate');
        expect(badgeOf().className).toContain('shrink-0');
        expect(badgeOf().className).not.toContain('min-w-0');
        expect(screen.getByText('Belum disetujui').className).not.toContain(
            'truncate',
        );
        expect(
            badgeOf().querySelector('[data-test="pending-badge-dot"]'),
        ).toBeNull();
    });

    it.each([
        // [lebar, badge tampak] — menunggu biasa: 58 + 100 + 48 = 206
        [206, true],
        [205, false],
        [null, true],
    ])(
        'menunggu biasa, kotak %spx: badge tampak = %s; titik tanpa pil sebaliknya',
        (cardPx, shown) => {
            renderSized(false, cardPx);

            const dot = document.querySelector('[data-test="pending-dot"]');

            expect(hiddenClass(badgeOf())).toBe(!shown);
            expect(hiddenClass(dot)).toBe(shown);
            expect(dot?.closest('[data-slot="badge"]')).toBeNull();
            expect(badgeOf().className).not.toContain('@max-');
            expect(dot?.className).not.toContain('@max-');
        },
    );

    it.each([
        // [lebar, badge, teks "Pindah jadwal"] — 68 + 114 + 48 = 230; + 83 = 313
        [313, true, true],
        [312, true, false],
        [229, false, false],
    ])(
        'pindah jadwal, kotak %ipx: badge %s, teks %s; ikon 16px selalu, tanpa titik',
        (cardPx, badge, text) => {
            renderSized(true, cardPx);

            const label = document.querySelector(
                '[data-test="pending-reschedule"]',
            ) as HTMLElement;
            const labelText = label.querySelector('span') as HTMLElement;

            expect(hiddenClass(badgeOf())).toBe(!badge);
            expect(/(?:^|\s)sr-only(?:\s|$)/.test(labelText.className)).toBe(
                !text,
            );
            expect(labelText.className).toContain('whitespace-nowrap');
            expect(labelText.className).not.toContain('truncate');
            expect(label.className).toContain('shrink-0');
            expect(label.querySelector('svg')?.getAttribute('class')).toContain(
                'size-4',
            );
            expect(
                document.querySelector('[data-test="pending-dot"]'),
            ).toBeNull();
        },
    );

    it('status tetap berteks di title kotak', () => {
        renderSized(false, 150);
        expect(
            document
                .querySelector('[data-test^="calendar-card-"]')
                ?.getAttribute('title'),
        ).toBe('Uji Fiktif Bakiadi Dongoran · Belum disetujui');
        cleanup();

        renderSized(true, 150);
        expect(
            document
                .querySelector('[data-test^="calendar-card-"]')
                ?.getAttribute('title'),
        ).toBe('Uji Fiktif Bakiadi Dongoran · Belum disetujui · Pindah jadwal');
    });
});

// Sumber: spec tukang 3b §3.3 dan jawaban mandor P2 (Setujui dari kotak menunggu membuka dialog setujui milik halaman, seperti Tolak;
// polling kalender dijeda selama dialog terbuka), D-847.
describe('PendingAppointmentCard — Setujui lewat dialog (D-847)', () => {
    it('"Setujui" tidak mengirim langsung: meminta dialog setujui bernama pasien dengan tombol sebagai pemicu', () => {
        const onApprove = vi.fn();
        render(
            <PendingAppointmentCard
                pending={makePendingAppointment({
                    id: 50,
                    patient_name: 'Siti',
                })}
                range="09.00–12.00 WIB"
                isOpen={false}
                tabIndex={0}
                variant="full"
                phone={false}
                onOpen={vi.fn()}
                onReject={vi.fn()}
                onApprove={onApprove}
            />,
        );
        const button = screen.getByRole('button', { name: 'Setujui Siti' });
        fireEvent.click(button);

        expect(post).not.toHaveBeenCalled();
        expect(onApprove).toHaveBeenCalledWith(
            { id: 50, patientName: 'Siti' },
            button,
        );
    });
});
