import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { staffVisibility } from '@/test-support/visits/staff-visit-fixture';
import { VisibilityPanel } from '@/components/visits/visibility-panel';

type VisitOptions = {
    onStart?: () => void;
    onError?: (errors: Record<string, string>) => void;
    onFinish?: () => void;
    preserveScroll?: boolean;
    preserveState?: boolean;
};

const { put } = vi.hoisted(() => ({ put: vi.fn() }));

vi.mock('@inertiajs/react', () => ({
    router: { put },
    Link: ({
        href,
        children,
        ...props
    }: {
        href: string;
        children: ReactNode;
    }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
}));

// Harapan: domains/06-clinical-records/ui.md §2.4 baris `staff/visits/show` tab Visibilitas (switch per field termasuk "Odontogram", bukan
// `internal_note`; aktif hanya bila boleh; tanpa izin: switch hanya-baca + alert info "Anda belum punya izin mengatur apa
// yang dilihat pasien." + tombol sekunder "Minta izin ke dokter"), kontrak D-181/D-182 (props `visibility`, PUT satu field
// `{field, is_visible_to_patient}`, 422 key `field`), keputusan D-183 (b) PUT per klik menunggu respons, switch lain
// nonaktif selama proses; (c) teks judul/deskripsi/petunjuk record belum ada, status = badge "Terlihat pasien"/
// "Tersembunyi", alert danger untuk 422.
afterEach(() => {
    cleanup();
    put.mockReset();
});

const NO_PERMISSION = 'Anda belum punya izin mengatur apa yang dilihat pasien.';
const NO_RECORD =
    'Catatan medis kunjungan ini belum tersedia. Simpan catatan medis di tab Pemeriksaan terlebih dahulu agar pengaturan tampilan dapat disimpan.';

function renderPanel(overrides: Parameters<typeof staffVisibility>[0] = {}) {
    return render(
        <VisibilityPanel
            visitId={12}
            patientName="Siti Aminah"
            visibility={staffVisibility(overrides)}
        />,
    );
}

describe('VisibilityPanel (domains/06-clinical-records/ui.md §2.4, D-182, D-183)', () => {
    it('judul, deskripsi bernama pasien, delapan switch berlabel urut server tanpa catatan internal, status teks', () => {
        renderPanel();

        expect(
            screen.getByRole('heading', { name: 'Yang terlihat pasien' }),
        ).toBeTruthy();
        expect(
            screen.getByText(
                'Atur bagian catatan medis kunjungan ini yang dapat dilihat Siti Aminah di portal pasien. Catatan internal tidak pernah terlihat pasien.',
            ),
        ).toBeTruthy();

        const switches = screen.getAllByRole('switch');

        expect(
            switches.map(
                (control) => control.getAttribute('aria-label') ?? control.id,
            ),
        ).toHaveLength(8);
        expect(
            [
                'Keluhan',
                'Hasil pemeriksaan',
                'Diagnosis',
                'Tindakan',
                'Obat/resep',
                'Ringkasan pemeriksaan',
                'Rekomendasi perawatan',
                'Odontogram',
            ].map((label) =>
                screen
                    .getByRole('switch', { name: label })
                    .getAttribute('aria-checked'),
            ),
        ).toEqual([
            'false',
            'false',
            'false',
            'false',
            'false',
            'true',
            'true',
            'false',
        ]);
        expect(
            screen.queryByRole('switch', { name: 'Catatan internal' }),
        ).toBeNull();

        const summary = screen.getByRole('switch', {
            name: 'Ringkasan pemeriksaan',
        });
        const status = document.getElementById(
            summary.getAttribute('aria-describedby') ?? '',
        );

        expect(status?.textContent).toBe('Terlihat pasien');
        expect(
            document.getElementById(
                screen
                    .getByRole('switch', { name: 'Odontogram' })
                    .getAttribute('aria-describedby') ?? '',
            )?.textContent,
        ).toBe('Tersembunyi');
        expect(screen.queryByText(NO_PERMISSION)).toBeNull();
        expect(screen.queryByText('Minta izin ke dokter')).toBeNull();
    });

    it('D-252: panel berbingkai Card kit dan nama setiap pengaturan memakai Label kit terhubung ke switch', () => {
        renderPanel();

        const panel = document.querySelector('[data-test="visibility-panel"]');

        expect(panel?.getAttribute('data-slot')).toBe('card');

        const labels = document.querySelectorAll('label');

        expect(labels).toHaveLength(8);

        for (const label of labels) {
            expect(label.getAttribute('data-slot')).toBe('label');
            expect(
                document
                    .getElementById(label.getAttribute('for') ?? '')
                    ?.getAttribute('role'),
            ).toBe('switch');
        }
    });

    it('klik switch → PUT satu field dengan nilai kebalikan, preserveScroll/State; selama proses semua switch nonaktif', () => {
        renderPanel();

        fireEvent.click(screen.getByRole('switch', { name: 'Odontogram' }));

        expect(put).toHaveBeenCalledTimes(1);
        const [url, body, options] = put.mock.calls[0] as [
            string,
            unknown,
            VisitOptions,
        ];

        expect(url).toBe('/staff/visits/12/medical-record/visibility');
        expect(body).toEqual({
            field: 'odontogram',
            is_visible_to_patient: true,
        });
        expect(options.preserveScroll).toBe(true);
        expect(options.preserveState).toBe(true);

        act(() => options.onStart?.());

        // Tidak optimistic: status tetap sampai props baru datang.
        expect(
            screen
                .getByRole('switch', { name: 'Odontogram' })
                .getAttribute('aria-checked'),
        ).toBe('false');
        // Switch yang diklik tetap terfokus (aria-disabled), yang lain nonaktif; klik kedua tidak mengirim apa pun.
        expect(
            screen
                .getAllByRole('switch')
                .every(
                    (control) =>
                        (control as HTMLButtonElement).disabled ||
                        control.getAttribute('aria-disabled') === 'true',
                ),
        ).toBe(true);
        fireEvent.click(screen.getByRole('switch', { name: 'Odontogram' }));
        expect(put).toHaveBeenCalledTimes(1);

        act(() => options.onFinish?.());

        expect(
            screen
                .getAllByRole('switch')
                .every((control) => !(control as HTMLButtonElement).disabled),
        ).toBe(true);
    });

    it('galat 422 key field → alert danger berisi pesan server; hilang saat mencoba lagi', () => {
        renderPanel();

        fireEvent.click(screen.getByRole('switch', { name: 'Keluhan' }));
        const options = put.mock.calls[0][2] as VisitOptions;

        act(() => {
            options.onStart?.();
            options.onError?.({
                field: 'Catatan internal tidak pernah dapat ditampilkan kepada pasien.',
            });
            options.onFinish?.();
        });

        const alert = screen.getByRole('alert');

        expect(alert.textContent).toContain(
            'Catatan internal tidak pernah dapat ditampilkan kepada pasien.',
        );

        fireEvent.click(screen.getByRole('switch', { name: 'Keluhan' }));
        act(() => (put.mock.calls[1][2] as VisitOptions).onStart?.());

        expect(screen.queryByRole('alert')).toBeNull();
    });

    it('tanpa izin dengan URL permintaan: switch nonaktif, alert info, tautan "Minta izin ke dokter" ke URL server apa adanya', () => {
        const url =
            '/staff/delegations?request_doctor_id=3&request_branch_id=4&request_can_manage_visibility=1';
        renderPanel({ can_update: false, request_permission_url: url });

        expect(
            screen
                .getAllByRole('switch')
                .every((control) => (control as HTMLButtonElement).disabled),
        ).toBe(true);
        expect(screen.getByRole('status').textContent).toContain(NO_PERMISSION);
        expect(
            screen
                .getByRole('link', { name: 'Minta izin ke dokter' })
                .getAttribute('href'),
        ).toBe(url);

        fireEvent.click(screen.getByRole('switch', { name: 'Keluhan' }));

        expect(put).not.toHaveBeenCalled();
        expect(screen.queryByText(NO_RECORD)).toBeNull();
    });

    it('tanpa izin dan tanpa URL: alert info tanpa tombol', () => {
        renderPanel({ can_update: false, request_permission_url: null });

        expect(screen.getByText(NO_PERMISSION)).toBeTruthy();
        expect(screen.queryByText('Minta izin ke dokter')).toBeNull();
    });

    it('D-1015: pembaca hanya-baca (Superadmin) → pesan khusus, delapan status, tanpa switch, tombol, maupun label yang menunjuk elemen hilang', () => {
        renderPanel({ can_update: false, is_read_only_viewer: true });

        expect(screen.getByRole('status').textContent).toBe(
            'Hanya dokter kunjungan atau asisten yang diberi izin yang dapat mengatur tampilan ini.',
        );
        expect(screen.queryByText(NO_PERMISSION)).toBeNull();
        expect(screen.queryByRole('switch')).toBeNull();
        expect(screen.queryByRole('button')).toBeNull();
        expect(screen.queryByRole('link')).toBeNull();
        expect(document.querySelector('label[for]')).toBeNull();

        const rows = [
            ...document.querySelectorAll('[data-test^="visibility-row-"]'),
        ];

        expect(rows.map((row) => row.textContent)).toEqual([
            'KeluhanTersembunyi',
            'Hasil pemeriksaanTersembunyi',
            'DiagnosisTersembunyi',
            'TindakanTersembunyi',
            'Obat/resepTersembunyi',
            'Ringkasan pemeriksaanTerlihat pasien',
            'Rekomendasi perawatanTerlihat pasien',
            'OdontogramTersembunyi',
        ]);
    });

    it('D-1015: pembaca hanya-baca pada kunjungan tanpa catatan medis → status bawaan tanpa petunjuk simpan', () => {
        renderPanel({
            can_update: false,
            record_exists: false,
            is_read_only_viewer: true,
        });

        expect(screen.queryByText(NO_RECORD)).toBeNull();
        expect(
            document.querySelectorAll('[data-test^="visibility-status-"]'),
        ).toHaveLength(8);
    });

    it('record belum ada: switch nonaktif dengan nilai default + petunjuk simpan catatan dulu', () => {
        renderPanel({ record_exists: false });

        expect(screen.getByRole('status').textContent).toContain(NO_RECORD);
        expect(
            screen
                .getAllByRole('switch')
                .every((control) => (control as HTMLButtonElement).disabled),
        ).toBe(true);
        expect(
            screen
                .getByRole('switch', { name: 'Ringkasan pemeriksaan' })
                .getAttribute('aria-checked'),
        ).toBe('true');
        expect(
            screen
                .getByRole('switch', { name: 'Odontogram' })
                .getAttribute('aria-checked'),
        ).toBe('false');

        const statusOf = (name: string) =>
            document.getElementById(
                screen
                    .getByRole('switch', { name })
                    .getAttribute('aria-describedby') ?? '',
            )?.textContent;

        expect(statusOf('Ringkasan pemeriksaan')).toBe('Terlihat pasien');
        expect(statusOf('Odontogram')).toBe('Tersembunyi');
        expect(screen.queryByText(NO_PERMISSION)).toBeNull();
    });
});
