import {
    cleanup,
    fireEvent,
    render,
    screen,
    within,
} from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { RevokeDialog } from '@/components/assistants/revoke-dialog';

const del = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({ router: { delete: del } }));

// Harapan: ACCESS-06, ACCESS-07, D-86, D-87, design/04-components/05-overlays-feedback.md §1 (dialog konfirmasi cabut assignment): judul menyebut nama asisten
// (bukan "Apakah Anda yakin?"), satu kalimat akibat, "Kembali" (fokus awal) dan "Cabut asisten"; DELETE tanpa body ke
// `staff/assistant-assignments/{id}` (id = ID assignment). Dipindah dari `AssistantInviteFlowTest` (D-402): teks dan panggilan
// router dibuktikan di sini; warna terhitung, fokus nyata, dan galat 422 dari server tetap di Browser.
const TARGET = { id: 4, name: 'Sari Asisten', branch_name: 'Cabang Cempaka' };

beforeEach(() => {
    vi.stubGlobal('matchMedia', () => ({
        matches: false,
        addEventListener: () => {},
        removeEventListener: () => {},
    }));
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe(): void {}
            unobserve(): void {}
            disconnect(): void {}
        },
    );
});

afterEach(() => {
    cleanup();
    del.mockReset();
    vi.unstubAllGlobals();
});

function renderDialog(query?: Record<string, string>) {
    return render(
        <RevokeDialog
            target={TARGET}
            open
            onOpenChange={() => {}}
            onCloseAutoFocus={() => {}}
            query={query}
        />,
    );
}

function byTest(id: string): HTMLElement {
    const element = document.querySelector<HTMLElement>(`[data-test="${id}"]`);

    if (element === null) {
        throw new Error(`data-test="${id}" tidak ditemukan`);
    }

    return element;
}

describe('RevokeDialog (D-86, D-87, design/04-components/05-overlays-feedback.md §1)', () => {
    it('judul menyebut nama asisten, satu kalimat akibat, Kembali dan Cabut asisten, tombol Tutup, tanpa galat dan tanpa "Apakah Anda yakin"', () => {
        renderDialog();

        expect(screen.getByRole('heading').textContent).toBe(
            'Cabut asisten Sari Asisten?',
        );
        expect(
            screen.getByText(
                'Akses Sari Asisten ke data praktik Anda di Cabang Cempaka akan dihentikan, termasuk delegasi ubah data medis.',
            ),
        ).not.toBeNull();
        expect(byTest('cancel-revoke-button').textContent).toBe('Kembali');
        expect(byTest('confirm-revoke-button').textContent).toBe(
            'Cabut asisten',
        );
        expect(
            within(screen.getByRole('dialog')).getByRole('button', {
                name: 'Tutup',
            }),
        ).not.toBeNull();
        expect(document.querySelector('[data-test="revoke-error"]')).toBeNull();
        expect(screen.getByRole('dialog').textContent).not.toContain(
            'Apakah Anda yakin',
        );
    });

    it('Cabut asisten memanggil DELETE ke assignment (id assignment) tanpa body, dengan query halaman bila ada', () => {
        renderDialog();

        fireEvent.click(byTest('confirm-revoke-button'));

        expect(del).toHaveBeenCalledTimes(1);
        expect(del.mock.calls[0][0]).toBe('/staff/assistant-assignments/4');
        expect(del.mock.calls[0][1]).toMatchObject({ preserveScroll: true });
        // Tanpa body: Inertia mengirim body DELETE lewat `options.data`; kuncinya tidak boleh ada.
        expect(del.mock.calls[0][1]).not.toHaveProperty('data');
        expect(del.mock.calls[0]).toHaveLength(2);

        cleanup();
        del.mockReset();
        renderDialog({ tab: 'undangan' });
        fireEvent.click(byTest('confirm-revoke-button'));

        expect(del.mock.calls[0][0]).toBe(
            '/staff/assistant-assignments/4?tab=undangan',
        );
        expect(del.mock.calls[0][1]).not.toHaveProperty('data');
    });
});
