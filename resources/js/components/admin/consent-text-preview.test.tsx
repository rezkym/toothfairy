import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { ConsentTextPreview } from '@/components/admin/consent-text-preview';
import ConsentTextBody from '@/components/consents/consent-text-body';

// Harapan: domains/11-admin-settings/ui.md §2 baris `admin/consent-texts` ("pratinjau teks seperti yang dilihat pasien"), keputusan D-217 (b)
// (pratinjau memakai komponen yang sama dengan halaman pasien, `ConsentTextBody` [D-59]: paragraf, daftar "1. ", **tebal];
// h2 judul, meta "Versi baru" tanpa nomor dan tanpa "Berlaku sejak"; bingkai bergulir `max-h-80` seperti
// `auth/accept-consent` [D-65]; judul/isi kosong = teks abu penjelas; HTML mentah tampil apa adanya) dan design/06-accessibility.md §Fokus keyboard
// (wadah bergulir dapat difokus dengan keyboard).
afterEach(cleanup);

describe('ConsentTextPreview (D-217 b)', () => {
    it('menampilkan judul sebagai h2, meta "Versi baru" tanpa tanggal berlaku, dan isi', () => {
        render(
            <ConsentTextPreview
                title="Pemberitahuan Privasi"
                body="Isi pertama."
            />,
        );

        expect(
            screen.getByRole('heading', {
                level: 2,
                name: 'Pemberitahuan Privasi',
            }),
        ).not.toBeNull();
        expect(screen.getByText('Versi baru')).not.toBeNull();
        expect(screen.queryByText(/Berlaku sejak/)).toBeNull();
        expect(screen.getByText('Isi pertama.')).not.toBeNull();
    });

    it('isi dirender oleh komponen halaman pasien: paragraf, daftar bernomor, dan tebal identik', () => {
        const body = 'Paragraf **tebal**.\n\n1. Satu\n2. Dua';
        const { container } = render(
            <ConsentTextPreview title="Judul" body={body} />,
        );
        const preview = container.querySelector(
            '[data-test="consent-preview-body"]',
        );
        const reference = render(<ConsentTextBody body={body} />).container;

        expect(preview?.querySelector('strong')?.textContent).toBe('tebal');
        expect(preview?.querySelectorAll('ol > li')).toHaveLength(2);
        expect(preview?.querySelector('[class*="flex-col"]')?.innerHTML).toBe(
            reference.firstElementChild?.innerHTML,
        );
    });

    it('bingkai isi bergulir, dapat difokus keyboard, berlabel judul, dan selebar kartu pasien', () => {
        const { container } = render(
            <ConsentTextPreview title="Judul Uji" body="Isi." />,
        );
        const box = container.querySelector(
            '[data-test="consent-preview-body"]',
        );

        expect(box?.getAttribute('tabindex')).toBe('0');
        expect(box?.getAttribute('aria-label')).toBe('Judul Uji');
        expect(box?.className).toContain('max-h-80');
        expect(box?.className).toContain('overflow-y-auto');
        expect(box?.className).toContain('focus-visible:outline-ring');
        expect(
            container.querySelector('[data-test="consent-text-preview"]')
                ?.className,
        ).toContain('max-w-110');
    });

    it('judul dan isi kosong menampilkan teks penjelas abu, bukan area kosong', () => {
        render(<ConsentTextPreview title="  " body="" />);

        expect(screen.getByText('Judul belum diisi')).not.toBeNull();
        expect(screen.getByText('Isi teks belum diisi.')).not.toBeNull();
    });

    it('HTML mentah tampil sebagai teks dan tidak pernah dijalankan', () => {
        const { container } = render(
            <ConsentTextPreview
                title="<i>Judul</i>"
                body="<script>alert(1)</script> teks"
            />,
        );

        expect(container.querySelector('script')).toBeNull();
        expect(container.querySelector('i')).toBeNull();
        expect(screen.getByText('<i>Judul</i>')).not.toBeNull();
        expect(
            screen.getByText('<script>alert(1)</script> teks'),
        ).not.toBeNull();
    });
});
