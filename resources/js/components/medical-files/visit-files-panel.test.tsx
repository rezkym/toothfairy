import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { staffMedicalFile } from '@/test-support/medical-files/medical-file-fixture';
import { VisitFilesPanel } from '@/components/medical-files/visit-files-panel';

type VisitOptions = {
    preserveScroll?: boolean;
    preserveState?: boolean;
    onStart?: () => void;
    onError?: (errors: Record<string, string>) => void;
    onFinish?: () => void;
};

const { put, post } = vi.hoisted(() => ({ put: vi.fn(), post: vi.fn() }));

// D-289 (2): daftar di dalam panel = Data Table (`MedicalFileList`) yang membaca `usePage().url`.
vi.mock('@inertiajs/react', () => ({
    router: { put, post, get: vi.fn() },
    usePage: () => ({
        url: '/staff/visits/12?tab=files',
        props: { clinicTimezone: 'Asia/Jakarta' },
    }),
}));

// Harapan: domains/06-clinical-records/ui.md §2.2 `staff/visits/show` tab Lampiran (unggah multi-file, daftar baris, atur visibilitas; switch per
// lampiran mengikuti `medical-files.manage`), kontrak D-185/D-186 (PUT `staff.files.visibility.update` body
// `{is_visible_to_patient}`, `can_manage_files`), keputusan D-187 (b) tanpa izin: alert info tanpa unggah/daftar/switch;
// (c) PUT per klik menunggu respons, switch lain nonaktif, yang diklik aria-disabled + spinner, 422 = alert danger.
beforeEach(() => {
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
    put.mockReset();
    post.mockReset();
    vi.unstubAllGlobals();
});

const NO_PERMISSION =
    'Anda belum punya izin melihat atau mengelola lampiran medis.';

function renderPanel(canManage = true, canView = canManage) {
    return render(
        <VisitFilesPanel
            visitId={12}
            branchTimezone="Asia/Jakarta"
            canViewFiles={canView}
            canManageFiles={canManage}
            files={
                canView
                    ? [
                          staffMedicalFile(),
                          staffMedicalFile({
                              id: 8,
                              name: 'Foto intraoral',
                              visible_to_patient: true,
                          }),
                      ]
                    : []
            }
        />,
    );
}

function lastOptions(): VisitOptions {
    return put.mock.calls.at(-1)?.[2] as VisitOptions;
}

/** Elemen ber-`data-test` (pola Vitest proyek). */
function byTest(id: string): HTMLElement {
    const element = document.querySelector<HTMLElement>(`[data-test="${id}"]`);

    if (element === null) {
        throw new Error(`data-test="${id}" tidak ditemukan`);
    }

    return element;
}

describe('VisitFilesPanel (domains/06-clinical-records/ui.md §2.2, D-186, D-187)', () => {
    it('berizin: kartu unggah + daftar "Lampiran kunjungan" dengan switch per lampiran', () => {
        renderPanel();

        expect(
            screen.getByRole('heading', { name: 'Unggah lampiran' }),
        ).toBeTruthy();
        expect(
            screen.getByRole('heading', { name: 'Lampiran kunjungan' }),
        ).toBeTruthy();
        expect(screen.getAllByRole('switch')).toHaveLength(2);
        expect(screen.queryByText(NO_PERMISSION)).toBeNull();
    });

    it('tanpa izin: alert info saja, tanpa unggah, daftar, switch, maupun teks kosong', () => {
        renderPanel(false);

        expect(screen.getByText(NO_PERMISSION)).toBeTruthy();
        expect(
            screen.queryByRole('heading', { name: 'Unggah lampiran' }),
        ).toBeNull();
        expect(
            screen.queryByRole('heading', { name: 'Lampiran kunjungan' }),
        ).toBeNull();
        expect(screen.queryByRole('switch')).toBeNull();
        expect(screen.queryByText(/Belum ada lampiran/)).toBeNull();
    });

    it('D-1015: hanya berhak melihat → daftar dengan status dan "Unduh", tanpa kartu unggah, switch, maupun alert izin', () => {
        renderPanel(false, true);

        expect(
            screen.getByRole('heading', { name: 'Lampiran kunjungan' }),
        ).toBeTruthy();
        expect(
            screen.getByRole('link', { name: 'Unduh Rontgen panoramik' }),
        ).toBeTruthy();
        expect(byTest('medical-file-status-7').textContent).toBe('Tersembunyi');
        expect(byTest('medical-file-status-8').textContent).toBe(
            'Terlihat pasien',
        );
        expect(
            screen.queryByRole('heading', { name: 'Unggah lampiran' }),
        ).toBeNull();
        expect(screen.queryByRole('switch')).toBeNull();
        expect(screen.queryByText(NO_PERMISSION)).toBeNull();
    });

    it('D-1015: hanya berhak melihat dan belum ada lampiran → teks kosong tanpa kartu unggah', () => {
        render(
            <VisitFilesPanel
                visitId={12}
                branchTimezone="Asia/Jakarta"
                canViewFiles
                canManageFiles={false}
                files={[]}
            />,
        );

        expect(
            screen.getByText('Belum ada lampiran untuk kunjungan ini.'),
        ).toBeTruthy();
        expect(
            screen.queryByRole('heading', { name: 'Unggah lampiran' }),
        ).toBeNull();
        expect(screen.queryByText(NO_PERMISSION)).toBeNull();
    });

    it('klik switch → PUT staff.files.visibility.update {is_visible_to_patient}; selama proses switch lain nonaktif, yang diklik aria-disabled + spinner', () => {
        renderPanel();

        const hidden = screen.getByRole('switch', {
            name: 'Tampilkan Rontgen panoramik ke pasien',
        });
        const shown = screen.getByRole('switch', {
            name: 'Tampilkan Foto intraoral ke pasien',
        });

        fireEvent.click(hidden);

        expect(put).toHaveBeenCalledTimes(1);
        expect(put.mock.calls[0][0]).toBe('/staff/files/7/visibility');
        expect(put.mock.calls[0][1]).toEqual({ is_visible_to_patient: true });
        expect(lastOptions().preserveScroll).toBe(true);
        expect(lastOptions().preserveState).toBe(true);

        act(() => lastOptions().onStart?.());

        expect((shown as HTMLButtonElement).disabled).toBe(true);
        expect(hidden.getAttribute('aria-disabled')).toBe('true');
        expect(
            byTest('medical-file-7').querySelector('svg.animate-spin'),
        ).not.toBeNull();
        // Tidak optimistic: nilai tetap sampai props baru datang.
        expect(hidden.getAttribute('aria-checked')).toBe('false');

        fireEvent.click(shown);
        expect(put).toHaveBeenCalledTimes(1);

        act(() => lastOptions().onFinish?.());

        expect((shown as HTMLButtonElement).disabled).toBe(false);
    });

    it('galat 422 visibilitas → alert danger berisi pesan server', () => {
        renderPanel();

        fireEvent.click(
            screen.getByRole('switch', {
                name: 'Tampilkan Rontgen panoramik ke pasien',
            }),
        );
        act(() => {
            lastOptions().onStart?.();
            lastOptions().onError?.({
                is_visible_to_patient:
                    'Pilih terlihat atau tersembunyi untuk lampiran ini.',
            });
            lastOptions().onFinish?.();
        });

        const alert = byTest('medical-file-visibility-error');

        expect(alert.textContent).toContain(
            'Pilih terlihat atau tersembunyi untuk lampiran ini.',
        );
        expect(alert.getAttribute('role')).toBe('alert');
    });
});
