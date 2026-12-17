import { cleanup, render } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { QueuePastHoursBar } from '@/components/queue/queue-past-hours-bar';

// Harapan dari domains/05-queue/ui.md §2 dan §3 (baris tanda "Melewati jam praktik": satu kalimat 14px, kartu tanpa border berlatar --muted seperti kartu angka,
// ikon hiasan), D-523, D-782 (05-queue/spec.md §7: baris tersendiri, bukan badge dan bukan alert), design/04-components/02-cards-alerts-badges.md §Card,
// design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis (polling tidak diumumkan: tanpa live region, role status, atau alert).
afterEach(cleanup);

function byTest(id: string): HTMLElement {
    const element = document.querySelector<HTMLElement>(`[data-test="${id}"]`);

    if (!element) {
        throw new Error(`[data-test="${id}"] tidak ditemukan`);
    }

    return element;
}

describe('QueuePastHoursBar (D-782)', () => {
    it('memuat kalimat lengkap dalam satu teks 14px tebal-sedang yang boleh dibungkus', () => {
        render(<QueuePastHoursBar count={3} />);

        const text = byTest('queue-past-hours-bar').querySelector('p');

        expect(text?.textContent).toBe(
            'Melewati jam praktik, 3 pasien belum dilayani',
        );
        expect(text?.className).toContain('text-sm');
        expect(text?.className).toContain('font-medium');
        expect(text?.className).toContain('break-words');
        expect(text?.className).toContain('min-w-0');
    });

    it('kartu tanpa border berlatar --muted seperti kartu angka; ikon hiasan di depan teks', () => {
        render(<QueuePastHoursBar count={1} />);

        const bar = byTest('queue-past-hours-bar');

        expect(bar.getAttribute('data-slot')).toBe('card');
        expect(bar.className).toContain('border-0');
        expect(bar.className).toContain('bg-muted');

        const icon = bar.querySelector('svg') as SVGElement;

        expect(icon.getAttribute('aria-hidden')).toBe('true');
        expect(
            icon.compareDocumentPosition(bar.querySelector('p') as Node) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
    });

    it('bukan badge dan bukan alert; tanpa tombol, live region, role status, atau role alert (polling tidak diumumkan)', () => {
        render(<QueuePastHoursBar count={2} />);

        const bar = byTest('queue-past-hours-bar');

        expect(bar.querySelector('[data-slot="badge"]')).toBeNull();
        expect(bar.querySelector('[data-slot="alert"]')).toBeNull();
        expect(bar.querySelector('button, a')).toBeNull();
        expect(bar.querySelector('[aria-live]')).toBeNull();
        expect(bar.querySelector('[role]')).toBeNull();
        expect(bar.getAttribute('aria-live')).toBeNull();
        expect(bar.getAttribute('role')).toBeNull();
    });
});
