import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { patientFollowUp } from '@/components/follow-ups/follow-up-fixture';
import {
    patientOdontogramEntry,
    patientVisit,
    patientVisitFile,
} from '@/components/visits-history/patient-visit-fixture';
import VisitShow from '@/pages/patient/visits/show';

const { setLayoutProps } = vi.hoisted(() => ({ setLayoutProps: vi.fn() }));

vi.mock('@inertiajs/react', () => ({
    setLayoutProps,
    usePage: () => ({ url: '/visits/5', props: { errors: {} } }),
    Head: ({ title }: { title?: string }) => <title>{title}</title>,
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

beforeEach(() => {
    setLayoutProps.mockReset();
    // Grafik odontogram mengukur lewat ResizeObserver (08 §3a butir 2).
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

/**
 * Isi halaman `patient/visits/show` dibuktikan di sini, bukan di Browser [D-402]. Harapan dari design/06 §3 (header objek,
 * kartu field terlihat, odontogram hanya-baca bila terlihat, lampiran + "Unduh", jadwal kontrol), design/07 §6 (field
 * tersembunyi tidak ada di DOM), D-181, D-191 a, D-192 d/f, D-194 (MED-12). Waktu tetap: 2036-11-10 03:00 UTC = Senin,
 * 10 November 2036 10.00 WIB; 24 Nov 2036 = Senin.
 */
const NOTICE = '[data-test="patient-visit-info-notice"]';

const VISIBLE_FIELDS = [
    {
        key: 'summary',
        label: 'Ringkasan pemeriksaan',
        value: 'Gigi geraham kiri berlubang.',
    },
    {
        key: 'recommendation',
        label: 'Rekomendasi perawatan',
        value: 'Sikat gigi dua kali sehari.',
    },
];

function renderVisible() {
    return render(
        <VisitShow
            visit={patientVisit({
                id: 5,
                patient_name: 'Budi Pemilik',
                doctor_name: 'drg. Rina Wijaya',
                fields: VISIBLE_FIELDS,
                odontogram: { entries: [patientOdontogramEntry()] },
            })}
            files={[patientVisitFile()]}
            follow_ups={[
                patientFollowUp({
                    id: 9,
                    due_on: '2036-11-24',
                    note: 'Kontrol tambalan.',
                }),
            ]}
        />,
    );
}

describe('patient/visits/show (design/06 §3, D-192 d)', () => {
    it('MED-07, MED-12 batas, FILE-05, ODONTO-07, design/06 §3, design/07 §6 [D-181, D-191 a, D-192 d/f]: detail — judul, h1, breadcrumb, header, kartu field terlihat saja, odontogram hanya-baca, lampiran terlihat + "Unduh", jadwal kontrol; field tersembunyi dan catatan internal tidak ada di DOM', () => {
        const { container } = renderVisible();

        expect(document.querySelector('title')!.textContent).toBe(
            'Kunjungan Senin, 10 November 2036',
        );
        expect(document.querySelector('h1')!.textContent).toBe(
            'Senin, 10 November 2036',
        );

        // Breadcrumb "Riwayat kunjungan › Kunjungan" dan Kembali ke Riwayat dikirim ke kerangka (D-46, D-139).
        expect(setLayoutProps).toHaveBeenCalledWith({
            breadcrumbs: [
                {
                    title: 'Riwayat kunjungan',
                    href: expect.objectContaining({ url: '/visits' }),
                },
                {
                    title: 'Kunjungan',
                    href: expect.objectContaining({ url: '/visits/5' }),
                },
            ],
            backHref: expect.objectContaining({ url: '/visits' }),
        });

        expect(
            document.querySelector('[data-test="patient-visit-meta"]')!
                .textContent,
        ).toBe('Budi Pemilik · drg. Rina Wijaya · Cabang Utama');

        const summary = document.querySelector(
            '[data-test="patient-visit-field-summary"]',
        )!;
        expect(summary.textContent).toContain('Ringkasan pemeriksaan');
        expect(summary.textContent).toContain('Gigi geraham kiri berlubang.');
        expect(
            document.querySelector(
                '[data-test="patient-visit-field-recommendation"]',
            )!.textContent,
        ).toContain('Sikat gigi dua kali sehari.');

        expect(
            screen.getByRole('heading', { name: 'Odontogram' }),
        ).not.toBeNull();
        const tooth = screen.getByRole('button', {
            name: 'Gigi 16, Karies (berlubang), permukaan oklusal/insisal',
        });
        expect(tooth.textContent).toBe('CAR');
        // Hanya-baca: klik gigi tidak membuka dialog.
        fireEvent.click(tooth);
        expect(screen.queryByRole('dialog')).toBeNull();

        const files = document.querySelector(
            '[data-test="patient-visit-files"]',
        )!;
        expect(files.textContent).toContain('Rontgen panoramik');
        expect(
            document
                .querySelector('[data-test="patient-visit-file-download-7"]')!
                .getAttribute('href'),
        ).toBe('/files/7/download');
        expect(
            document.querySelector('[data-test="patient-visit-follow-up-9"]')!
                .textContent,
        ).toContain('Kontrol Senin, 24 November 2036');

        // design/07 §6: field tersembunyi dan catatan internal tidak pernah ada di DOM.
        for (const hidden of [
            'Diagnosis',
            'Diagnosis rahasia fiktif',
            'Catatan internal',
            'Catatan privat fiktif',
            'Foto rahasia',
            'Tersembunyi',
            'Terlihat pasien',
        ]) {
            expect(container.innerHTML).not.toContain(hidden);
        }
    });

    it('ODONTO-07, design/06 §3 [D-36, D-192 d]: odontogram yang tidak ditandai terlihat tidak disebut sama sekali; ponsel memakai judul "Kunjungan" dan tombol Kembali ke Riwayat', () => {
        const { container } = render(
            <VisitShow
                visit={patientVisit({
                    id: 5,
                    fields: VISIBLE_FIELDS,
                    odontogram: null,
                })}
                files={[]}
                follow_ups={[]}
            />,
        );

        expect(
            document.querySelector('[data-test="patient-visit-field-summary"]'),
        ).not.toBeNull();
        expect(
            document.querySelector('[data-test="patient-visit-odontogram"]'),
        ).toBeNull();
        expect(
            document.querySelector('[data-test="odontogram-chart"]'),
        ).toBeNull();
        expect(container.textContent).not.toContain('Odontogram');

        // Top bar ponsel: judul = breadcrumb terakhir "Kunjungan"; Kembali ke /visits (bottom nav Riwayat aktif: patient-bottom-nav.test).
        const layout = setLayoutProps.mock.calls[0][0];
        expect(layout.breadcrumbs.at(-1).title).toBe('Kunjungan');
        expect(layout.backHref.url).toBe('/visits');
    });

    it('MED-12, OQ-10, design/06 §3 `patient/visits/show`, design/04 §4, design/07 §5 [D-36, D-194]: alert info "Untuk informasi medis lengkap, silakan minta ke petugas klinik." di bawah header, sebelum kartu pertama; role status, tanpa tombol/tautan/alur permintaan data; data tersembunyi tidak ada di DOM', () => {
        const { container } = renderVisible();

        const notice = document.querySelector<HTMLElement>(NOTICE)!;
        expect(notice.textContent!.trim()).toBe(
            'Untuk informasi medis lengkap, silakan minta ke petugas klinik.',
        );
        expect(notice.getAttribute('role')).toBe('status');
        expect(notice.querySelectorAll('a, button, input, form')).toHaveLength(
            0,
        );

        // Kontrol di halaman hanya "Sembunyikan" (melipat legenda "Keterangan" odontogram) dan "Unduh" lampiran (FILE-05)
        // menurut urutan halaman; tanpa form atau tombol permintaan data [D-254 a].
        expect(
            [...document.querySelectorAll('[data-slot="button"]')].map((b) =>
                b.textContent!.trim(),
            ),
        ).toEqual(['Sembunyikan', 'Unduh']);
        expect(document.querySelectorAll('form')).toHaveLength(0);

        // Urutan: header objek → alert → kartu field pertama.
        const header = document.querySelector(
            '[data-test="patient-visit-header"]',
        )!;
        const first = document.querySelector(
            '[data-test="patient-visit-field-summary"]',
        )!;
        expect(
            header.compareDocumentPosition(notice) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        expect(
            notice.compareDocumentPosition(first) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();

        for (const hidden of [
            'Diagnosis rahasia fiktif',
            'Catatan privat fiktif',
            'Foto rahasia',
        ]) {
            expect(container.innerHTML).not.toContain(hidden);
        }
    });
});
