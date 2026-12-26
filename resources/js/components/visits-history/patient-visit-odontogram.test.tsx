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

import { patientOdontogramEntry } from '@/test-support/visits-history/patient-visit-fixture';
import { PatientVisitOdontogram } from '@/components/visits-history/patient-visit-odontogram';

// Harapan: domains/07-odontogram/ui.md §3.8 `patient/visits/show` (odontogram chart hanya-baca bila ditandai terlihat, ODONTO-07), domains/07-odontogram/ui.md §3.8
// (grafik FDI, mode "Jenis gigi", legenda "Keterangan", daftar baris), keputusan USER D-180 (b) singkatan domains/07-odontogram/spec.md §6.7
// (`symbol` klinik menang), D-192 (d2: `condition_code`/`symbol` dari server; tanpa dialog, tanpa tepi warning).
afterEach(() => cleanup());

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

describe('PatientVisitOdontogram (domains/07-odontogram/ui.md §3.8, D-180 b, D-192 d)', () => {
    it('grafik hanya-baca dengan singkatan D-180 b (symbol klinik menang), legenda dari kondisi yang tampil, daftar entri', () => {
        render(
            <PatientVisitOdontogram
                entries={[
                    patientOdontogramEntry(),
                    patientOdontogramEntry({
                        tooth_number: 26,
                        surface: null,
                        surface_label: 'Seluruh gigi',
                        condition_label: 'Tambalan',
                        condition_code: 'filling',
                        symbol: 'TB',
                        note: null,
                    }),
                ]}
            />,
        );

        expect(
            screen.getByRole('heading', { name: 'Odontogram' }),
        ).not.toBeNull();
        expect(
            screen.getByRole('group', { name: 'Grafik odontogram' }),
        ).not.toBeNull();
        expect(
            screen.getByRole('radiogroup', { name: 'Jenis gigi' }),
        ).not.toBeNull();

        const caries = screen.getByRole('button', {
            name: 'Gigi 16, Karies (berlubang), permukaan oklusal/insisal',
        });
        expect(caries.textContent).toBe('CAR');
        expect(caries.dataset.warning).toBe('false');
        expect(
            screen.getByRole('button', {
                name: 'Gigi 26, Tambalan, seluruh gigi',
            }).textContent,
        ).toBe('TB');

        // Hanya-baca: klik gigi tidak membuka dialog.
        fireEvent.click(caries);
        expect(screen.queryByRole('dialog')).toBeNull();

        const legend = within(
            document.querySelector<HTMLElement>(
                '[data-test="odontogram-legend"]',
            )!,
        );
        expect(legend.getByText('Keterangan')).not.toBeNull();
        expect(legend.getByText('CAR')).not.toBeNull();
        expect(legend.getByText('Karies (berlubang)')).not.toBeNull();
        expect(legend.getByText('TB')).not.toBeNull();
        expect(legend.queryByText('Sehat/normal')).toBeNull();

        expect(
            document.querySelector('[data-test="odontogram-entry-16-occlusal"]')
                ?.textContent,
        ).toContain('Lubang dalam');
        expect(
            document.querySelector('[data-test="odontogram-entry-26-whole"]'),
        ).not.toBeNull();
        expect(screen.queryByText('Tidak tersedia')).toBeNull();
        expect(
            screen.queryByRole('button', { name: /Simpan|Ajukan/ }),
        ).toBeNull();
    });

    it('terlihat tanpa entri: grafik kosong + "Belum ada kondisi gigi yang dicatat.", tanpa legenda', () => {
        render(<PatientVisitOdontogram entries={[]} />);

        expect(
            screen.getByText('Belum ada kondisi gigi yang dicatat.'),
        ).not.toBeNull();
        expect(
            document.querySelector('[data-test="odontogram-legend"]'),
        ).toBeNull();
    });

    it('D-220 (7), D-228 (f): `color` entri dari server menjadi garis tombol gigi + kotak legenda; null → tanpa', () => {
        render(
            <PatientVisitOdontogram
                entries={[
                    patientOdontogramEntry({ color: '#D97706' }),
                    patientOdontogramEntry({
                        tooth_number: 26,
                        surface: null,
                        surface_label: 'Seluruh gigi',
                        condition_label: 'Tambalan',
                        condition_code: 'filling',
                        symbol: 'TB',
                        note: null,
                    }),
                ]}
            />,
        );

        const caries = screen.getByRole('button', {
            name: 'Gigi 16, Karies (berlubang), permukaan oklusal/insisal',
        });
        expect(
            caries
                .querySelector<HTMLElement>(
                    '[data-test="tooth-condition-marker"]',
                )
                ?.style.getPropertyValue('--condition-color'),
        ).toBe('#D97706');
        expect(
            screen
                .getByRole('button', {
                    name: 'Gigi 26, Tambalan, seluruh gigi',
                })
                .querySelector('[data-test="tooth-condition-marker"]'),
        ).toBeNull();
        expect(
            document.querySelectorAll(
                '[data-test="odontogram-legend"] [data-test="tooth-condition-swatch"]',
            ),
        ).toHaveLength(1);
    });

    it('data periodontal hanya-baca: legenda memuat keterangan garis tercatat dan kunci titik; tanpa data keduanya tidak ada', () => {
        const entries = [patientOdontogramEntry()];
        const { rerender } = render(
            <PatientVisitOdontogram entries={entries} />,
        );
        const note = () =>
            document.querySelector('[data-test="odontogram-lines-note"]')
                ?.textContent;

        expect(note()).toContain('data periodontal belum dicatat');
        expect(note()).not.toContain('Plak');

        rerender(
            <PatientVisitOdontogram
                entries={entries}
                measurements={[
                    {
                        tooth_number: 36,
                        site: 'mid_buccal',
                        probing_depth_mm: 4,
                        recession_mm: null,
                        bleeding: true,
                        plaque: false,
                        pus: false,
                        tartar: false,
                    },
                ]}
            />,
        );

        expect(note()).toContain(
            'dasar poket dari data periodontal yang tercatat',
        );
        expect(note()).toContain('Plak · Perdarahan · Pus');
        expect(
            document.querySelector('[data-test="perio-dots-36"]'),
        ).not.toBeNull();
    });

    it('jenis gigi: kontrol sekunder berlabel "Jenis gigi" di atas grafik hanya-baca tanpa tombol aksi', () => {
        render(<PatientVisitOdontogram entries={[patientOdontogramEntry()]} />);

        expect(screen.getByText('Jenis gigi')).not.toBeNull();
        expect(screen.queryByRole('button', { name: 'Simpan' })).toBeNull();
    });
});
