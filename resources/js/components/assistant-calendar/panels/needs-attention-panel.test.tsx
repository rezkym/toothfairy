import {
    cleanup,
    fireEvent,
    render,
    screen,
    waitFor,
    within,
} from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { CalendarPanels } from '@/components/assistant-calendar/panels/calendar-panels';
import { makeCalendar } from '@/test-support/assistant-calendar/calendar-fixtures';
import {
    NO_SHOW_REMAINING_NOTICE,
    needsAttention,
    needsAttentionAppointments,
    needsAttentionRow,
    remainingRow,
} from '@/test-support/dashboard/needs-attention-fixtures';
import { TooltipProvider } from '@/components/ui/tooltip';
import type { NeedsAttention } from '@/types/needs-attention';
import { resetRecipientsHook } from '@/test-support/whatsapp/whatsapp-test-fixtures';

const post = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({
    router: { get: vi.fn(), post, reload: vi.fn() },
    Link: ({
        href,
        children,
        ...props
    }: {
        href: string | { url: string };
        children: ReactNode;
    }) => (
        <a href={typeof href === 'string' ? href : href.url} {...props}>
            {children}
        </a>
    ),
}));
vi.mock('sonner', () => ({ toast: { error: vi.fn(), success: vi.fn() } }));

vi.mock(
    '@/hooks/use-whatsapp-recipients',
    async () =>
        (await import('@/test-support/whatsapp/whatsapp-test-fixtures'))
            .recipientsHookMock,
);

afterEach(() => {
    resetRecipientsHook();
    cleanup();
    post.mockReset();
    document.body.replaceChildren();
});

// Harapan: project_doc/domains/08-assistant-calendar/ui.md §2.2, §2.11 dan ui-panels.md (entri panel "Perlu ditangani": isi dari props terbaru
// tanpa endpoint, daftar sama dengan dashboard, "Buka tanggal" per baris, kalimat kosong "Tidak ada lagi yang perlu ditangani.",
// fokus awal ke judul h2, Esc/`>`/× menutup mengikuti tumpukan) (PK-26, D-529).
function renderPanel(attention: NeedsAttention | undefined, handlers = {}) {
    const trigger = document.createElement('button');

    document.body.appendChild(trigger);
    const onClose = vi.fn();
    const onSavingChange = vi.fn();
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
                onSavingChange={onSavingChange}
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
        onSavingChange,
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

    it('PK-26: nama pasien tidak tampil di jenis sesi dan tanpa gaya mentah', () => {
        // Baris jenis 1 tidak membawa nama pasien; nama karangan ini disisipkan hanya untuk membuktikan panel tidak merendernya.
        const rowWithName = {
            ...needsAttentionRow(1),
            patient_name: 'Pasien Rahasia Contoh',
        };

        renderPanel({ sessions: { rows: [rowWithName], total: 1 } });

        expect(panel()?.textContent).toContain('drg. Sari');
        expect(panel()?.textContent).not.toContain('Pasien Rahasia Contoh');
        expect(panel()?.innerHTML).not.toMatch(/#[0-9a-fA-F]{3,8}\b/);
    });
});

// Harapan jenis 2 di panel kalender: project_doc/domains/08-assistant-calendar/ui-panels.md (§3.10 dan butir panel "Perlu ditangani", D-698:
// "Pindah jadwal" = tautan ke halaman ubah jadwal petugas, sama dengan kartu dashboard; dialog Pindahkan tetap untuk panel detail),
// 08/ui.md §2.2 (jumlah tombol toolbar = jumlah kedua jenis), 08/spec.md §4.7 butir 1 dan 04-booking/ui.md §2.7 butir 1a (PK-38, D-698, D-699).
describe('NeedsAttentionPanel jenis 2: pasien tersisa setelah sesi lewat (PK-38, D-698, D-699)', () => {
    it('PK-38, D-698: bagian jenis 2 bersubjudul, hanya jenis yang berisi tampil; jenis 1 tetap punya subjudulnya', () => {
        renderPanel(needsAttentionAppointments(2));

        expect(
            within(panel() as HTMLElement).getByText(
                'Pasien yang tersisa setelah sesi lewat',
            ),
        ).toBeTruthy();
        expect(panel()?.textContent).not.toContain(
            'Sesi berpasien terdampak perubahan jadwal',
        );
        expect(panel()?.querySelectorAll('ul > li')).toHaveLength(2);
    });

    it('PK-38, D-698: kedua jenis tampil bersama dengan subjudul masing-masing', () => {
        renderPanel({ ...needsAttention(1), ...needsAttentionAppointments(1) });

        expect(panel()?.querySelectorAll('section')).toHaveLength(2);
        expect(panel()?.textContent).toContain(
            'Sesi berpasien terdampak perubahan jadwal',
        );
        expect(panel()?.textContent).toContain(
            'Pasien yang tersisa setelah sesi lewat',
        );
    });

    it('PK-38, D-698: "Pindah jadwal" = tautan outline ke halaman ubah jadwal petugas (bukan dialog Pindahkan), hanya bila can_reschedule', () => {
        renderPanel({
            appointments: {
                rows: [
                    remainingRow(1, { can_reschedule: true }),
                    remainingRow(2, { can_reschedule: false }),
                ],
                total: 2,
                no_show_notice: NO_SHOW_REMAINING_NOTICE,
            },
        });

        const links = screen.getAllByRole('link', { name: 'Pindah jadwal' });
        const url = new URL(
            links[0].getAttribute('href') as string,
            'http://x',
        );

        expect(links).toHaveLength(1);
        expect(url.pathname).toBe('/staff/walk-in/create');
        expect(url.searchParams.get('reschedule_appointment_id')).toBe('1');
        expect(links[0].getAttribute('data-variant')).toBe('outline');
    });

    it('PK-38, D-699: dialog Tandai Tidak Hadir memakai kalimat server; panel tetap terbuka setelah konfirmasi dan polling dijeda selama dialog terbuka', async () => {
        const { onSavingChange, onClose } = renderPanel(
            needsAttentionAppointments(1),
        );

        fireEvent.click(
            screen.getByRole('button', { name: 'Tandai Tidak Hadir' }),
        );

        const dialog = await screen.findByRole('dialog');

        expect(dialog.textContent).toContain(NO_SHOW_REMAINING_NOTICE);
        expect(onSavingChange).toHaveBeenLastCalledWith(true);

        fireEvent.click(
            within(dialog).getByRole('button', { name: 'Tandai Tidak Hadir' }),
        );

        expect(post.mock.calls[0][0]).toBe('/staff/appointments/1/no-show');
        expect(post.mock.calls[0][2]).toMatchObject({ preserveScroll: true });

        const options = post.mock.calls[0][2] as {
            onSuccess: () => void;
            onFinish: () => void;
        };

        options.onSuccess();
        options.onFinish();

        await waitFor(() =>
            expect(onSavingChange).toHaveBeenLastCalledWith(false),
        );
        expect(onClose).not.toHaveBeenCalled();
        expect(panel()).not.toBeNull();
    });

    it('PK-38, D-698: setelah sukses dan baris hilang fokus kembali ke daftar di panel, bukan ke body', async () => {
        const { rerenderWith } = renderPanel(needsAttentionAppointments(1));

        fireEvent.click(
            screen.getByRole('button', { name: 'Tandai Tidak Hadir' }),
        );
        const dialog = await screen.findByRole('dialog');

        fireEvent.click(
            within(dialog).getByRole('button', { name: 'Tandai Tidak Hadir' }),
        );

        const options = post.mock.calls[0][2] as {
            onSuccess: () => void;
            onFinish: () => void;
        };

        options.onSuccess();
        options.onFinish();
        rerenderWith(needsAttentionAppointments(0));

        await waitFor(() =>
            expect(panel()?.contains(document.activeElement)).toBe(true),
        );
        expect(document.activeElement).not.toBe(document.body);
    });

    it('PK-38: kalimat sisa jenis 2 dan tanpa gaya mentah', () => {
        renderPanel(needsAttentionAppointments(5, 7));

        expect(
            screen.getByText(
                '2 lainnya tampil setelah baris di atas ditangani.',
            ),
        ).toBeTruthy();
        expect(panel()?.innerHTML).not.toMatch(/#[0-9a-fA-F]{3,8}\b/);
    });
});
