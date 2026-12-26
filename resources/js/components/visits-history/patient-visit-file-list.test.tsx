import { cleanup, render, screen, within } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { patientVisitFile } from '@/test-support/visits-history/patient-visit-fixture';
import { PatientVisitFileList } from '@/components/visits-history/patient-visit-file-list';

afterEach(() => cleanup());

// Harapan: domains/06-clinical-records/ui.md §2.7 `patient/visits/show` (lampiran yang terlihat: daftar baris + tombol unduh), FILE-05, kontrak
// `PatientMedicalFileResource` (D-191 a: tanpa pengunggah/penanda visibilitas), pola baris D-187 (d), D-192 (d/f).
describe('PatientVisitFileList (domains/06-clinical-records/ui.md §2.7, FILE-05, D-191, D-192)', () => {
    it('judul "Lampiran" + total, baris nama + "{JENIS} · {ukuran} · {tanggal jam zona}", "Unduh" ke download_url', () => {
        render(
            <PatientVisitFileList
                timeZone="Asia/Jakarta"
                files={[
                    patientVisitFile(),
                    patientVisitFile({
                        id: 8,
                        name: 'Surat rujukan',
                        mime_type: 'application/pdf',
                        size: 2048,
                        download_url: '/files/8/download',
                    }),
                ]}
            />,
        );

        expect(
            screen.getByRole('heading', { name: 'Lampiran' }),
        ).not.toBeNull();
        expect(screen.getByText('2 lampiran')).not.toBeNull();
        const row = within(
            document.querySelector<HTMLElement>(
                '[data-test="patient-visit-file-7"]',
            )!,
        );
        expect(row.getByText('Rontgen panoramik')).not.toBeNull();
        expect(
            row.getByText('JPEG · 2,5 MB · 10 Nov 2036, 10.30 WIB'),
        ).not.toBeNull();
        const download = row.getByRole('link', {
            name: 'Unduh Rontgen panoramik',
        });
        expect(download.getAttribute('href')).toBe('/files/7/download');
        expect(download.hasAttribute('download')).toBe(true);
        expect(
            screen
                .getByRole('link', { name: 'Unduh Surat rujukan' })
                .getAttribute('href'),
        ).toBe('/files/8/download');
        // Pasien tidak melihat penanda visibilitas atau pengunggah (D-191 a).
        expect(screen.queryByText('Terlihat pasien')).toBeNull();
        expect(screen.queryByRole('switch')).toBeNull();
    });

    it('kosong: bingkai + judul tetap, "Belum ada lampiran untuk kunjungan ini."', () => {
        render(<PatientVisitFileList timeZone="Asia/Jakarta" files={[]} />);

        expect(
            screen.getByRole('heading', { name: 'Lampiran' }),
        ).not.toBeNull();
        expect(
            screen.getByText('Belum ada lampiran untuk kunjungan ini.'),
        ).not.toBeNull();
        expect(document.querySelector('ul')).toBeNull();
    });
});
