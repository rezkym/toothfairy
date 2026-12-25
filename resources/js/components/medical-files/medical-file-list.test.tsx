import {
    cleanup,
    fireEvent,
    render,
    screen,
    within,
} from '@testing-library/react';
import type { ReactNode } from 'react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { staffMedicalFile } from '@/test-support/medical-files/medical-file-fixture';
import { MedicalFileList } from '@/components/medical-files/medical-file-list';

// D-289 (2): panel menjadi Data Table tanpa cari dan tanpa paginasi; `useDataTable` membaca `usePage().url`.
vi.mock('@inertiajs/react', () => ({
    router: { get: vi.fn() },
    usePage: () => ({
        url: '/staff/visits/5?tab=files',
        props: { clinicTimezone: 'Asia/Jakarta' },
    }),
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

// Harapan: design/04-components/03-tables-lists.md §Daftar baris dan ringkasan (daftar baris: kotak ikon netral 40px, judul + deskripsi abu, kanan badge/aksi), design/04-components/04-data-table.md §Pola halaman daftar dan
// design/05-ux-writing.md §5 (tanpa teks jumlah di atas daftar), design/04-components/05-overlays-feedback.md §8 (kosong: bingkai + satu kalimat), design/05-ux-writing.md §15.1 (tanggal + jam + zona), kontrak D-186 (item
// `files`), teks D-187 (d)/(f): deskripsi "{JENIS} · {ukuran} · {tanggal jam zona} · {pengunggah}" (pengunggah null
// dilewati), "Unduh" (<a download>, aria-label "Unduh {nama}"), status badge D-168. D-289 (2): `MedicalFileList` = Data Table
// bergaris tanpa cari dan tanpa paginasi, tanpa prop `variant`; kasus varian pasien (baris kunjungan + "Lihat kunjungan"
// ke `?tab=files`) pindah ke `PatientMedicalFileTable` (tab Lampiran `staff/patients/show`). D-288: tanpa total "{n} lampiran".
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
    vi.unstubAllGlobals();
});

/** Elemen ber-`data-test` (pola Vitest proyek). */
function byTest(id: string): HTMLElement {
    const element = document.querySelector<HTMLElement>(`[data-test="${id}"]`);

    if (element === null) {
        throw new Error(`data-test="${id}" tidak ditemukan`);
    }

    return element;
}

describe('MedicalFileList (design/04-components/03-tables-lists.md §Daftar baris dan ringkasan, D-186, D-187)', () => {
    it('D-288, D-289: baris kunjungan: judul tanpa total, nama, jenis · ukuran · tanggal jam zona · pengunggah, status, tautan "Unduh"', () => {
        render(
            <MedicalFileList
                heading="Lampiran kunjungan"
                emptyText="Belum ada lampiran untuk kunjungan ini."
                timeZone="Asia/Jakarta"
                files={[
                    staffMedicalFile(),
                    staffMedicalFile({
                        id: 8,
                        name: 'Foto intraoral',
                        mime_type: 'image/jpeg',
                        size: 512_000,
                        uploaded_by_name: null,
                        visible_to_patient: true,
                        download_url: '/files/8/download',
                    }),
                ]}
            />,
        );

        expect(
            screen.getByRole('heading', { name: 'Lampiran kunjungan' }),
        ).toBeTruthy();
        // D-288: "{n} lampiran" dihapus; wadah <section> berisi <table> bergaris tanpa baris bawah paginasi (D-289 (3)).
        expect(screen.queryByText('2 lampiran')).toBeNull();
        expect(byTest('medical-file-list').tagName).toBe('SECTION');
        expect(byTest('medical-file-table').tagName).toBe('TABLE');
        expect(screen.queryByRole('navigation')).toBeNull();

        const first = byTest('medical-file-7');

        expect(within(first).getByText('Rontgen panoramik')).toBeTruthy();
        // D-289 (3): deskripsi lama dipecah per kolom: "Berkas" memuat "jenis · ukuran", "Diunggah" memuat "tanggal jam zona · pengunggah".
        expect(within(first).getByText('PDF · 1,2 MB')).toBeTruthy();
        expect(
            within(first).getByText('12 Nov 2036, 10.15 WIB · drg. Rina'),
        ).toBeTruthy();
        expect(within(first).getByText('Tersembunyi')).toBeTruthy();

        const download = within(first).getByRole('link', {
            name: 'Unduh Rontgen panoramik',
        });

        expect(download.getAttribute('href')).toBe('/files/7/download');
        expect(download.hasAttribute('download')).toBe(true);
        expect(download.textContent).toBe('Unduh');

        const second = byTest('medical-file-8');

        expect(within(second).getByText('JPEG · 500 KB')).toBeTruthy();
        expect(within(second).getByText('12 Nov 2036, 10.15 WIB')).toBeTruthy();
        expect(within(second).getByText('Terlihat pasien')).toBeTruthy();
        expect(screen.queryByRole('switch')).toBeNull();
        expect(screen.queryByText('Lihat kunjungan')).toBeNull();
    });

    it('D-273, D-289: kosong: judul tetap + satu kalimat di dalam sel tabel, tanpa total dan paginasi', () => {
        render(
            <MedicalFileList
                heading="Lampiran kunjungan"
                emptyText="Belum ada lampiran untuk kunjungan ini."
                timeZone="Asia/Jakarta"
                files={[]}
            />,
        );

        expect(
            screen.getByRole('heading', { name: 'Lampiran kunjungan' }),
        ).toBeTruthy();
        expect(
            screen.getByText('Belum ada lampiran untuk kunjungan ini.'),
        ).toBeTruthy();
        expect(
            screen
                .getByText('Belum ada lampiran untuk kunjungan ini.')
                .closest('tbody td'),
        ).not.toBeNull();
        expect(screen.queryByText(/^\d+ lampiran$/)).toBeNull();
        expect(screen.queryByRole('navigation')).toBeNull();
        expect(screen.queryByRole('list')).toBeNull();
    });

    it('switch per baris (bila diberi): berlabel nama file, terhubung ke status, klik → onToggle(id, nilai baru)', () => {
        const onToggle = vi.fn();

        render(
            <MedicalFileList
                heading="Lampiran kunjungan"
                emptyText="Belum ada lampiran untuk kunjungan ini."
                timeZone="Asia/Jakarta"
                files={[staffMedicalFile()]}
                visibility={{ savingId: null, onToggle }}
            />,
        );

        const control = screen.getByRole('switch', {
            name: 'Tampilkan Rontgen panoramik ke pasien',
        });

        expect(control.getAttribute('aria-checked')).toBe('false');
        expect(
            document.getElementById(
                control.getAttribute('aria-describedby') ?? '',
            )?.textContent,
        ).toBe('Tersembunyi');

        fireEvent.click(control);

        expect(onToggle).toHaveBeenCalledWith(7, true);
    });
});
