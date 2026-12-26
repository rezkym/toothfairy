import {
    act,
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

import {
    odontogramRow,
    staffOdontogram,
} from '@/test-support/odontogram/odontogram-fixture';
import { OdontogramPanel } from '@/components/odontogram/odontogram-panel';
import type {
    OdontogramDetail,
    PeriodontalMeasurement,
} from '@/components/odontogram/periodontal-data';

// Harapan: bar pil dan lapisan grafik, detail gigi bertahap, permukaan tambahan (akar, servikal, kelas 4 hanya anterior)
// dan panel probing (urutan klinis, isi otomatis maju, simpan per gigi) — D-252, D-253, perilaku eksperimen yang disetujui user.

const { put, post } = vi.hoisted(() => ({ put: vi.fn(), post: vi.fn() }));
vi.mock('@inertiajs/react', () => ({ router: { put, post } }));

afterEach(() => {
    cleanup();
    put.mockReset();
    vi.useRealTimers();
});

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

const SITE_LABELS: [string, string, string][] = [
    ['disto_buccal', 'Distobukal', 'Distobukal'],
    ['mid_buccal', 'Bukal', 'Bukal'],
    ['mesio_buccal', 'Mesiobukal', 'Mesiobukal'],
    ['disto_lingual', 'Distopalatal', 'Distolingual'],
    ['mid_lingual', 'Palatal', 'Lingual'],
    ['mesio_lingual', 'Mesiopalatal', 'Mesiolingual'],
];

function measurement(
    overrides: Partial<PeriodontalMeasurement> &
        Pick<PeriodontalMeasurement, 'tooth_number' | 'site'>,
): PeriodontalMeasurement {
    return {
        probing_depth_mm: null,
        recession_mm: null,
        bleeding: false,
        plaque: false,
        pus: false,
        tartar: false,
        ...overrides,
    };
}

function detail(
    measurements: PeriodontalMeasurement[] = [],
    canUpdate = true,
): OdontogramDetail {
    return {
        additional_surfaces: [
            { value: 'root', label: 'Akar', anterior_only: false },
            {
                value: 'cervical_buccal',
                label: 'Servikal bukal/labial',
                anterior_only: false,
            },
            {
                value: 'cervical_lingual',
                label: 'Servikal lingual/palatal',
                anterior_only: false,
            },
            {
                value: 'class_four_mesial',
                label: 'Kelas 4 mesial',
                anterior_only: true,
            },
            {
                value: 'class_four_distal',
                label: 'Kelas 4 distal',
                anterior_only: true,
            },
        ],
        periodontal: {
            sites: SITE_LABELS.map(([value, upper, lower]) => ({
                value: value as PeriodontalMeasurement['site'],
                label_upper: upper,
                label_lower: lower,
            })),
            measurements,
            limits: {
                probing_depth_max: 12,
                probing_depth_over: 13,
                recession_min: -5,
                recession_max: 12,
            },
            can: { update: canUpdate },
        },
    };
}

function renderPanel(
    odontogramDetail: OdontogramDetail = detail(),
    odontogram = staffOdontogram(),
) {
    return render(
        <OdontogramPanel
            visitId={12}
            patientName="Siti Aminah"
            branchTimezone="Asia/Makassar"
            odontogram={odontogram}
            detail={odontogramDetail}
            canRequestChange={false}
        />,
    );
}

const tooth = (number: number) =>
    screen.getByRole('button', { name: new RegExp(`^Gigi ${number},`) });

describe('garis gusi grafik tanpa data periodontal', () => {
    it('tanpa data periodontal: satu garis gusi merah pudar per rahang (path utuh), tanpa garis dan area biru acuan; detail sama; keterangan legenda', () => {
        render(
            <OdontogramPanel
                visitId={12}
                patientName="Siti Aminah"
                branchTimezone="Asia/Makassar"
                odontogram={staffOdontogram()}
                canRequestChange={false}
            />,
        );

        for (const jaw of ['upper', 'lower']) {
            const svg = document.querySelector(
                `[data-test="odontogram-gum-${jaw}"]`,
            )!;
            const gum = svg.querySelectorAll('[data-line="gum"]');

            expect(gum).toHaveLength(1);
            // Satu path utuh melewati semua gigi dan garis tengah: hanya satu perintah M.
            expect(gum[0].getAttribute('d')!.match(/M/g)).toHaveLength(1);
            expect(gum[0].getAttribute('pathLength')).toBe('1');
            expect(gum[0].classList.contains('odo-line-reference')).toBe(true);
            expect(svg.querySelectorAll('[data-line="bone"]')).toHaveLength(0);
            expect(svg.querySelectorAll('[data-line="band"]')).toHaveLength(0);
            expect(
                svg.querySelectorAll('[data-line="gum-measured"]'),
            ).toHaveLength(0);
        }

        expect(
            document.querySelector('[data-test="odontogram-lines-note"]')
                ?.textContent,
        ).toContain('data periodontal belum dicatat');
        expect(
            document.querySelector('[data-test="odontogram-lines-note"]')
                ?.textContent,
        ).not.toContain('Acuan');

        fireEvent.click(tooth(23));
        const detailGum = document.querySelectorAll(
            '[data-test="tooth-detail-lines"] [data-line="gum"]',
        );

        expect(detailGum).toHaveLength(2);
        expect(
            [...detailGum].every((line) =>
                line.classList.contains('odo-line-reference'),
            ),
        ).toBe(true);
        expect(
            document.querySelectorAll(
                '[data-test="tooth-detail-lines"] [data-line="bone"]',
            ),
        ).toHaveLength(0);
        expect(
            document.querySelectorAll('[data-test="tooth-detail-scale"] path')
                .length,
        ).toBeGreaterThan(0);
    });
});

describe('bar pil dan lapisan grafik', () => {
    it('pil Ringkasan | Pemeriksaan Periodontal dan Dental | Perio | Semua; mode tetap radiogroup "Jenis gigi"', () => {
        renderPanel();
        const view = screen.getByRole('radiogroup', {
            name: 'Tampilan grafik',
        });
        const layers = screen.getByRole('radiogroup', {
            name: 'Lapisan grafik',
        });

        expect(
            within(view)
                .getAllByRole('radio')
                .map((item) => item.closest('label')?.textContent),
        ).toEqual(['Ringkasan', 'Pemeriksaan Periodontal']);
        expect(
            within(view).getByRole('radio', { name: 'Ringkasan' }),
        ).toHaveProperty('checked', true);
        expect(
            within(layers).getByRole('radio', { name: 'Semua' }),
        ).toHaveProperty('checked', true);
        expect(
            within(screen.getByRole('radiogroup', { name: 'Jenis gigi' }))
                .getAllByRole('radio')
                .map((item) => item.textContent),
        ).toEqual(['Permanen', 'Susu', 'Campuran']);
    });

    it('Perio menyembunyikan singkatan kondisi; Dental menyembunyikan garis dan titik periodontal', () => {
        renderPanel(
            detail([
                measurement({
                    tooth_number: 36,
                    site: 'mid_buccal',
                    probing_depth_mm: 3,
                    plaque: true,
                }),
            ]),
            staffOdontogram({ entries: [odontogramRow()] }),
        );
        expect(tooth(36).textContent).toBe('CAR');
        expect(
            document.querySelector('[data-test="perio-dots-36"]')?.textContent,
        ).toContain('plak tercatat');

        fireEvent.click(screen.getByRole('radio', { name: 'Perio' }));
        expect(tooth(36).textContent).toBe('');
        expect(
            document.querySelector('[data-test="odontogram-gum-lower"]'),
        ).not.toBeNull();

        fireEvent.click(screen.getByRole('radio', { name: 'Dental' }));
        expect(tooth(36).textContent).toBe('CAR');
        expect(
            document.querySelector('[data-test="odontogram-gum-lower"]'),
        ).toBeNull();
        expect(
            document.querySelector('[data-test="perio-dots-36"]'),
        ).toBeNull();
    });

    it('area biru hanya di gigi berdata; keterangan legenda membedakan data tercatat dan garis acuan', () => {
        renderPanel(
            detail([
                measurement({
                    tooth_number: 23,
                    site: 'mid_buccal',
                    probing_depth_mm: 5,
                }),
            ]),
        );
        const bands = document.querySelectorAll(
            '[data-test="odontogram-gum-upper"] [data-line="band"]',
        );

        expect(
            [...bands].map((band) => band.getAttribute('data-tooth')),
        ).toEqual(['23']);
        expect(
            document.querySelector(
                '[data-test="odontogram-gum-lower"] [data-line="band"]',
            ),
        ).toBeNull();
        expect(
            document.querySelector('[data-test="odontogram-lines-note"]')
                ?.textContent,
        ).toContain('dasar poket dari data periodontal yang tercatat');
    });
});

describe('panel pemeriksaan periodontal', () => {
    it('dibuka dari pil pada gigi pertama urutan klinis; angka mengisi situs aktif lalu maju; simpan otomatis per gigi; gigi hilang dilewati', () => {
        vi.useFakeTimers();
        renderPanel(
            detail(),
            staffOdontogram({
                entries: [
                    odontogramRow({
                        tooth_number: 17,
                        surface: null,
                        surface_label: 'Seluruh gigi',
                        tooth_condition_id: 6,
                        condition_label: 'Gigi hilang',
                    }),
                ],
            }),
        );
        fireEvent.click(
            screen.getByRole('radio', { name: 'Pemeriksaan Periodontal' }),
        );
        const panel = document.querySelector<HTMLElement>(
            '[data-test="periodontal-probing"]',
        )!;

        expect(within(panel).getByRole('heading').textContent).toBe('Gigi 18');
        expect(
            within(panel)
                .getByRole('button', { name: /^Distopalatal/ })
                .getAttribute('aria-pressed'),
        ).toBe('true');

        fireEvent.click(within(panel).getByRole('button', { name: '3' }));
        expect(
            within(panel).getByRole('button', {
                name: /^Distopalatal: poket 3/,
            }),
        ).not.toBeNull();
        expect(
            within(panel)
                .getByRole('button', { name: /^Palatal/ })
                .getAttribute('aria-pressed'),
        ).toBe('true');

        fireEvent.click(
            within(panel).getByRole('button', { name: 'Perdarahan' }),
        );
        fireEvent.click(within(panel).getByRole('button', { name: '>12' }));
        act(() => {
            vi.advanceTimersByTime(800);
        });

        expect(put).toHaveBeenCalledTimes(1);
        expect(put.mock.calls[0][0]).toBe('/staff/visits/12/periodontal/18');
        expect(put.mock.calls[0][1]).toEqual({
            base_version: 0,
            sites: [
                {
                    site: 'disto_lingual',
                    probing_depth_mm: 3,
                    recession_mm: null,
                    bleeding: false,
                    plaque: false,
                    pus: false,
                    tartar: false,
                },
                {
                    site: 'mid_lingual',
                    probing_depth_mm: 13,
                    recession_mm: null,
                    bleeding: true,
                    plaque: false,
                    pus: false,
                    tartar: false,
                },
            ],
        });
        expect(put.mock.calls[0][2]).toMatchObject({
            only: ['odontogram_detail'],
            preserveState: true,
        });

        fireEvent.click(
            within(panel).getByRole('button', { name: /Gigi berikutnya/ }),
        );
        expect(within(panel).getByRole('heading').textContent).toBe('Gigi 16');
    });

    it('tanpa hak ubah: kartu situs hanya-baca tanpa grid angka', () => {
        renderPanel(
            detail(
                [
                    measurement({
                        tooth_number: 18,
                        site: 'mid_buccal',
                        probing_depth_mm: 4,
                        recession_mm: -1,
                    }),
                ],
                false,
            ),
        );
        fireEvent.click(
            screen.getByRole('radio', { name: 'Pemeriksaan Periodontal' }),
        );
        const panel = document.querySelector<HTMLElement>(
            '[data-test="periodontal-probing"]',
        )!;

        expect(
            within(panel).getByRole('button', {
                name: 'Bukal: poket 4, resesi -1',
            }),
        ).toHaveProperty('disabled', true);
        expect(within(panel).queryByRole('button', { name: '3' })).toBeNull();
        expect(within(panel).getByRole('status').textContent).toBe(
            'Hanya-baca.',
        );
    });

    it('simpan gagal: "Coba lagi" di baris status berarea sentuh diperluas di ponsel saja', () => {
        vi.useFakeTimers();
        renderPanel();
        fireEvent.click(
            screen.getByRole('radio', { name: 'Pemeriksaan Periodontal' }),
        );
        fireEvent.click(screen.getByRole('button', { name: '3' }));
        act(() => {
            vi.advanceTimersByTime(800);
        });
        act(() => {
            put.mock.calls[0][2].onNetworkError();
        });

        const link = screen.getByRole('button', { name: 'Coba lagi' });

        expect(link.className).toContain('relative');
        expect(link.className).toContain('after:absolute');
        expect(link.className).toContain('after:-inset-y-3.5');
        expect(link.className).toContain('md:after:hidden');
    });

    it('tutup mengembalikan tampilan Ringkasan', () => {
        vi.useFakeTimers();
        renderPanel();
        fireEvent.click(
            screen.getByRole('radio', { name: 'Pemeriksaan Periodontal' }),
        );
        fireEvent.click(
            screen.getByRole('button', {
                name: 'Tutup pemeriksaan periodontal',
            }),
        );
        act(() => {
            vi.advanceTimersByTime(400);
        });

        expect(
            document.querySelector('[data-test="periodontal-probing"]'),
        ).toBeNull();
        expect(screen.getByRole('radio', { name: 'Ringkasan' })).toHaveProperty(
            'checked',
            true,
        );
    });
});
