import {
    cleanup,
    fireEvent,
    render,
    screen,
    within,
} from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { CalendarPanels } from '@/components/assistant-calendar/panels/calendar-panels';
import { makeCalendar } from '@/components/assistant-calendar/calendar-fixtures';
import {
    needsAttention,
    needsAttentionRow,
} from '@/components/dashboard/needs-attention-fixtures';
import { TooltipProvider } from '@/components/ui/tooltip';
import type { NeedsAttention } from '@/types/needs-attention';

vi.mock('@inertiajs/react', () => ({
    router: { get: vi.fn(), post: vi.fn(), reload: vi.fn() },
}));
vi.mock('sonner', () => ({ toast: { error: vi.fn(), success: vi.fn() } }));

afterEach(() => {
    cleanup();
    document.body.replaceChildren();
});

// Harapan: project_doc/domains/08-assistant-calendar/ui.md §2.2, §2.11 dan ui-panels.md (entri panel "Perlu ditangani": isi dari props terbaru
// tanpa endpoint, daftar sama dengan dashboard, "Buka tanggal" per baris, kalimat kosong "Tidak ada lagi yang perlu ditangani.",
// fokus awal ke judul h2, Esc/`>`/× menutup mengikuti tumpukan) (PK-26, D-529).
function renderPanel(attention: NeedsAttention | undefined, handlers = {}) {
    const trigger = document.createElement('button');

    document.body.appendChild(trigger);
    const onClose = vi.fn();
    const onOpenAttentionDate = vi.fn();
    const view = (next: NeedsAttention | undefined) => (
        <TooltipProvider delayDuration={0}>
            <CalendarPanels
                state={{ stack: [{ type: 'needs-attention' }], trigger }}
                familyRelationships={[]}
                cancellationCutoffMinutes={60}
                onStateChange={vi.fn()}
                onClose={onClose}
                onChanged={vi.fn()}
                onSavingChange={vi.fn()}
                calendar={makeCalendar()}
                onMoveRequest={vi.fn()}
                needsAttention={next}
                onOpenAttentionDate={onOpenAttentionDate}
                {...handlers}
            />
        </TooltipProvider>
    );
    const result = render(view(attention));

    return {
        onClose,
        onOpenAttentionDate,
        rerenderWith: (next: NeedsAttention | undefined) =>
            result.rerender(view(next)),
    };
}

const panel = () =>
    document.querySelector<HTMLElement>(
        '[data-test="calendar-panel-needs-attention"]',
    );

describe('NeedsAttentionPanel (PK-26, D-529)', () => {
    it('PK-26: panel bernama "Perlu ditangani", fokus awal ke judul h2, berisi daftar baris yang sama dengan dashboard', () => {
        renderPanel(needsAttention(2));

        const heading = within(panel() as HTMLElement).getByRole('heading', {
            level: 2,
            name: 'Perlu ditangani',
        });

        expect(document.activeElement).toBe(heading);
        expect(panel()?.querySelectorAll('ul > li')).toHaveLength(2);
        expect(
            screen.getAllByText(
                'Rabu, 12 November 2036 · 09.00–10.00 WIB · drg. Sari · Padang · 2 pendaftaran · Jadwal rutin diubah',
            ),
        ).toHaveLength(2);
    });

    it('PK-26: tiap baris punya tombol "Buka tanggal" yang meneruskan baris itu', () => {
        const { onOpenAttentionDate } = renderPanel({
            sessions: {
                rows: [
                    needsAttentionRow(1),
                    needsAttentionRow(2, { date: '2036-11-14' }),
                ],
                total: 2,
            },
        });

        const buttons = screen.getAllByRole('button', { name: 'Buka tanggal' });

        expect(buttons).toHaveLength(2);
        fireEvent.click(buttons[1]);

        expect(onOpenAttentionDate).toHaveBeenCalledWith(
            expect.objectContaining({ session_id: 2, date: '2036-11-14' }),
        );
    });

    it('PK-26: kalimat sisa bila total melebihi baris', () => {
        renderPanel(needsAttention(5, 7));

        expect(
            screen.getByText(
                '2 lainnya tampil setelah baris di atas ditangani.',
            ),
        ).toBeTruthy();
    });

    it('PK-26: isi mengikuti props terbaru; kosong menampilkan kalimat kosong tanpa daftar', () => {
        const { rerenderWith } = renderPanel(needsAttention(1));

        expect(panel()?.querySelectorAll('ul > li')).toHaveLength(1);

        rerenderWith(needsAttention(0));

        expect(panel()?.querySelectorAll('ul > li')).toHaveLength(0);
        expect(
            screen.getByText('Tidak ada lagi yang perlu ditangani.'),
        ).toBeTruthy();
    });

    it('PK-26: tanpa prop needsAttention panel kosong, bukan galat', () => {
        renderPanel(undefined);

        expect(
            screen.getByText('Tidak ada lagi yang perlu ditangani.'),
        ).toBeTruthy();
    });

    it('PK-26: tombol tutup "×" dan Esc menutup seluruh tumpukan (satu panel)', () => {
        const { onClose } = renderPanel(needsAttention(1));

        fireEvent.click(
            within(panel() as HTMLElement).getByRole('button', {
                name: /^Tutup/,
            }),
        );

        expect(onClose).toHaveBeenCalledTimes(1);

        fireEvent.keyDown(document.activeElement ?? document.body, {
            key: 'Escape',
        });

        expect(onClose.mock.calls.length).toBeGreaterThanOrEqual(2);
    });

    it('PK-26: tanpa nama pasien dan tanpa gaya mentah', () => {
        renderPanel(needsAttention(2));

        expect(panel()?.innerHTML).not.toMatch(
            /patient_name|#[0-9a-fA-F]{3,8}\b/,
        );
    });
});
