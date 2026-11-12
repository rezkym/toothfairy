import {
    cleanup,
    fireEvent,
    render,
    screen,
    within,
} from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import {
    staffMedicalFile,
    staffPatientMedicalFile,
} from '@/components/medical-files/medical-file-fixture';
import { MedicalFileList } from '@/components/medical-files/medical-file-list';

vi.mock('@inertiajs/react', () => ({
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

// Harapan: design/04 §7.2 (daftar baris: kotak ikon netral 40px, judul + deskripsi abu, kanan badge/aksi), §7.1 (total
// di atas daftar), §10 (kosong: bingkai + satu kalimat), design/07 §3 (tanggal + jam + zona), kontrak D-186 (item
// `files`), teks D-187 (d)/(f): deskripsi "{JENIS} · {ukuran} · {tanggal jam zona} · {pengunggah}" (pengunggah null
// dilewati), "Unduh" (<a download>, aria-label "Unduh {nama}"), status badge D-168, patients/show + baris kunjungan dan
// "Lihat kunjungan" ke `?tab=files`.
afterEach(() => cleanup());

/** Elemen ber-`data-test` (pola Vitest proyek). */
function byTest(id: string): HTMLElement {
    const element = document.querySelector<HTMLElement>(`[data-test="${id}"]`);

    if (element === null) {
        throw new Error(`data-test="${id}" tidak ditemukan`);
    }

    return element;
}

describe('MedicalFileList (design/04 §7.2, D-186, D-187)', () => {
    it('baris kunjungan: judul, total, nama, jenis · ukuran · tanggal jam zona · pengunggah, status, tautan "Unduh"', () => {
        render(
            <MedicalFileList
                variant="visit"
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
        expect(screen.getByText('2 lampiran')).toBeTruthy();

        const first = byTest('medical-file-7');

        expect(within(first).getByText('Rontgen panoramik')).toBeTruthy();
        expect(
            within(first).getByText(
                'PDF · 1,2 MB · 12 Nov 2036, 10.15 WIB · drg. Rina',
            ),
        ).toBeTruthy();
        expect(within(first).getByText('Tersembunyi')).toBeTruthy();

        const download = within(first).getByRole('link', {
            name: 'Unduh Rontgen panoramik',
        });

        expect(download.getAttribute('href')).toBe('/files/7/download');
        expect(download.hasAttribute('download')).toBe(true);
        expect(download.textContent).toBe('Unduh');

        const second = byTest('medical-file-8');

        expect(
            within(second).getByText('JPEG · 500 KB · 12 Nov 2036, 10.15 WIB'),
        ).toBeTruthy();
        expect(within(second).getByText('Terlihat pasien')).toBeTruthy();
        expect(screen.queryByRole('switch')).toBeNull();
        expect(screen.queryByText('Lihat kunjungan')).toBeNull();
    });

    it('kosong: judul tetap + satu kalimat, tanpa total', () => {
        render(
            <MedicalFileList
                variant="visit"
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
        expect(screen.queryByText(/lampiran$/)).toBeNull();
        expect(screen.queryByRole('list')).toBeNull();
    });

    it('switch per baris (bila diberi): berlabel nama file, terhubung ke status, klik → onToggle(id, nilai baru)', () => {
        const onToggle = vi.fn();

        render(
            <MedicalFileList
                variant="visit"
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

    it('halaman pasien: baris kunjungan "Kunjungan {tanggal lengkap} · {dokter}" + "Lihat kunjungan" ke tab Lampiran kunjungan, tanpa switch', () => {
        render(
            <MedicalFileList
                variant="patient"
                heading="Lampiran"
                emptyText="Belum ada lampiran untuk Siti Aminah."
                timeZone="Asia/Jakarta"
                files={[staffPatientMedicalFile()]}
            />,
        );

        const row = byTest('medical-file-7');

        expect(
            within(row).getByText(
                'Kunjungan Senin, 10 November 2036 · drg. Rina',
            ),
        ).toBeTruthy();

        const visit = within(row).getByRole('link', {
            name: 'Lihat kunjungan Senin, 10 November 2036',
        });

        expect(visit.getAttribute('href')).toBe('/staff/visits/5?tab=files');
        expect(visit.textContent).toBe('Lihat kunjungan');
        expect(within(row).getByText('Tersembunyi')).toBeTruthy();
        expect(screen.queryByRole('switch')).toBeNull();
    });
});
