import { fireEvent, screen, waitFor } from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import {
    detailFixture,
    historyFixture,
    jsonResponse,
    sessionFixture,
} from '@/components/assistant-calendar/panels/panel-fixtures';
import {
    panelElement,
    cleanupPanels,
    clickOverlay,
    renderPanels,
    tick,
} from '@/components/assistant-calendar/panels/panel-harness';
import type { CalendarPanelEntry } from '@/types/assistant-calendar';

const router = vi.hoisted(() => ({
    post: vi.fn(),
    patch: vi.fn(),
    put: vi.fn(),
}));

vi.mock('@inertiajs/react', () => ({
    router,
    Link: ({ href, children, ...rest }: { href: string; children: never }) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
}));

// Harapan dari domains/08-assistant-calendar/ui.md §2.8, §3.8 (D-310 butir 8–9, D-312 U5), design/06-accessibility.md §Kalender asisten (Fokus panel), design/02-design-tokens-ukuran.md §7.5 dan design/02-design-tokens.md §10:
// Esc dan `>` hanya menutup panel teratas; "×" dan klik overlay menutup seluruh tumpukan; fokus ke judul panel saat
// terbuka dan kembali ke pemicu saat tertutup; panel lama tetap terpasang, `inert`, terdorong ke kanan sisa intip `w-28`;
// gerak memakai `--motion-panel-*` dan mengikuti reduced motion.
const onClose = vi.fn();
const onStateChange = vi.fn();

beforeEach(() => {
    vi.stubGlobal(
        'fetch',
        vi.fn(async (url: string) =>
            url.includes('visit-history')
                ? jsonResponse(historyFixture())
                : jsonResponse(detailFixture()),
        ),
    );
});

afterEach(() => {
    cleanupPanels();
    vi.unstubAllGlobals();
    onClose.mockReset();
    onStateChange.mockReset();
});

const spies = {
    onClose,
    onStateChange,
    onChanged: vi.fn(),
    onSavingChange: vi.fn(),
};

function renderStack(stack: CalendarPanelEntry[]) {
    return renderPanels(stack, spies);
}

function panel(kind: string): HTMLElement | null {
    return panelElement(kind);
}

const DETAIL: CalendarPanelEntry = { type: 'detail', appointment_id: 12 };
const HISTORY: CalendarPanelEntry = { type: 'history', appointment_id: 12 };

describe('CalendarPanels: tumpukan (domains/08-assistant-calendar/ui.md §2.8, §3.8)', () => {
    it('panel pertama = dialog berjudul, di dalam data-test="calendar-panels", fokus awal di judul h2', async () => {
        renderStack([DETAIL]);

        const dialog = await screen.findByRole('dialog', {
            name: 'Detail Pendaftaran',
        });
        expect(dialog.getAttribute('data-test')).toBe('calendar-panel-detail');
        expect(
            document.querySelector('[data-test="calendar-panels"]'),
        ).not.toBeNull();
        const title = screen.getByRole('heading', {
            level: 2,
            name: 'Detail Pendaftaran',
        });
        await waitFor(() => expect(document.activeElement).toBe(title));
        expect(title.getAttribute('tabindex')).toBe('-1');
    });

    it('Esc hanya menutup panel teratas', async () => {
        renderStack([DETAIL, HISTORY]);
        await screen.findByRole('dialog', { name: /Riwayat Kunjungan/ });

        fireEvent.keyDown(document.activeElement ?? document.body, {
            key: 'Escape',
        });

        expect(onClose).not.toHaveBeenCalled();
        expect(onStateChange).toHaveBeenLastCalledWith(
            expect.objectContaining({ stack: [DETAIL] }),
        );
        await waitFor(() => expect(panel('history')).toBeNull());
        expect(panel('detail')).not.toBeNull();
    });

    it('tombol ">" (Tutup panel) hanya menutup panel teratas dan fokus kembali ke pemicunya di panel bawah', async () => {
        renderStack([DETAIL]);
        const railHistory = await screen.findByRole('button', {
            name: 'Riwayat kunjungan',
        });
        railHistory.focus();
        fireEvent.click(railHistory);
        await screen.findByRole('dialog', { name: /Riwayat Kunjungan/ });

        fireEvent.click(screen.getByRole('button', { name: 'Tutup panel' }));

        expect(onClose).not.toHaveBeenCalled();
        await waitFor(() => expect(panel('history')).toBeNull());
        await waitFor(() => expect(document.activeElement).toBe(railHistory));
    });

    it('"×" pada panel pertama menutup seluruh tumpukan dan fokus kembali ke pemicu', async () => {
        const { trigger } = renderStack([DETAIL]);
        await screen.findByRole('dialog', { name: 'Detail Pendaftaran' });

        fireEvent.click(screen.getByRole('button', { name: 'Tutup' }));

        expect(onClose).toHaveBeenCalledTimes(1);
        await waitFor(() => expect(panel('detail')).toBeNull());
        await waitFor(() => expect(document.activeElement).toBe(trigger));
    });

    it('klik overlay menutup seluruh tumpukan, bukan hanya panel teratas', async () => {
        const { trigger } = renderStack([DETAIL, HISTORY]);
        await screen.findByRole('dialog', { name: /Riwayat Kunjungan/ });
        await clickOverlay();

        expect(onClose).toHaveBeenCalledTimes(1);
        await waitFor(() => expect(panel('detail')).toBeNull());
        expect(panel('history')).toBeNull();
        await waitFor(() => expect(document.activeElement).toBe(trigger));
    });

    it('hanya satu overlay untuk seluruh tumpukan', async () => {
        renderStack([DETAIL, HISTORY]);
        await screen.findByRole('dialog', { name: /Riwayat Kunjungan/ });

        expect(
            document.querySelectorAll('[data-test="calendar-panels-overlay"]'),
        ).toHaveLength(1);
    });

    it('panel lama tetap terpasang tetapi inert (intip tidak interaktif); panel teratas tidak inert', async () => {
        renderStack([DETAIL, HISTORY]);
        await screen.findByRole('dialog', { name: /Riwayat Kunjungan/ });

        expect(panel('detail')?.hasAttribute('inert')).toBe(true);
        expect(panel('history')?.hasAttribute('inert')).toBe(false);
    });

    it('ukuran dan gerak: 540px, shadow-float, intip w-28 (panel lama terdorong), token --motion-panel-*, reduced motion', async () => {
        renderStack([DETAIL, HISTORY]);
        await screen.findByRole('dialog', { name: /Riwayat Kunjungan/ });

        const top = panel('history')?.className ?? '';
        const lower = panel('detail')?.className ?? '';

        for (const className of [
            'md:w-135',
            'shadow-float',
            'md:rounded-2xl',
            'inset-0',
            'duration-(--motion-panel-duration)',
            'ease-(--motion-panel-ease)',
            'motion-reduce:animate-none',
            'motion-reduce:transition-none',
        ]) {
            expect(top).toContain(className);
            expect(lower).toContain(className);
        }

        // D-321 (10), domains/08-assistant-calendar/ui.md §3.8: panel lama terdorong ke kanan hingga sisa intip w-28 (112px, tetap); panel teratas
        // bergeser ke kiri selebar intip + celah 12px (`--spacing(3)`): 28 + 3 = 31 satuan skala (124px), sehingga tepi
        // kanan panel teratas berjarak 12px dari tepi kiri intip (v1 -translate-x-28 membuat keduanya bersentuhan).
        expect(top).toContain('md:-translate-x-31');
        expect(top).not.toContain('md:-translate-x-28');
        expect(lower).toContain('md:translate-x-107');
        // Panel kedua masuk dari kiri sambil memudar dan keluar ke kiri; panel pertama dari kanan.
        expect(top).toContain('md:data-[state=open]:slide-in-from-left-full');
        expect(top).toContain('md:data-[state=closed]:slide-out-to-left-full');
        expect(top).toContain('data-[state=open]:fade-in-0');
        expect(lower).toContain('data-[state=open]:slide-in-from-right-full');
    });

    it('panel walk-in berdiri sendiri: judul "Daftarkan pasien" dan tombol "×" menutup', async () => {
        renderStack([{ type: 'walk-in', session: sessionFixture() }]);

        expect(
            await screen.findByRole('dialog', { name: 'Daftarkan pasien' }),
        ).not.toBeNull();
        expect(panel('walk-in')).not.toBeNull();
        fireEvent.click(screen.getByRole('button', { name: 'Tutup' }));
        expect(onClose).toHaveBeenCalledTimes(1);
    });
});

describe('CalendarPanels: fokus kembali tertunda tidak menimpa fokus yang dipindah aplikasi (domains/08-assistant-calendar/ui.md §3.8, D-399)', () => {
    it('kartu baru difokus setelah "×" tetapi sebelum fokus-kembali Radix datang: fokus tetap di kartu, bukan di pemicu lama', async () => {
        const { trigger } = renderStack([DETAIL]);
        await screen.findByRole('dialog', { name: 'Detail Pendaftaran' });
        const newCard = document.createElement('button');
        newCard.textContent = 'Kartu baru';
        document.body.appendChild(newCard);

        // Penutupan dan pemindahan fokus terjadi sinkron: `setTimeout(0)` FocusScope Radix (pengirim
        // `onCloseAutoFocus`) belum sempat jalan, persis urutan reload yang tiba sebelum fokus-kembali (N2).
        fireEvent.click(screen.getByRole('button', { name: 'Tutup' }));
        newCard.focus();
        await waitFor(() => expect(panel('detail')).toBeNull());
        await tick();

        expect(document.activeElement).toBe(newCard);
        expect(document.activeElement).not.toBe(trigger);
    });
});
