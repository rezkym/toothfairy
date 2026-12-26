import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { staffOdontogram } from '@/test-support/odontogram/odontogram-fixture';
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

function renderPlain(odontogram = staffOdontogram()) {
    return render(
        <OdontogramPanel
            visitId={12}
            patientName="Siti Aminah"
            branchTimezone="Asia/Makassar"
            odontogram={odontogram}
            canRequestChange={false}
        />,
    );
}

describe('layar detail gigi', () => {
    it('banyak permukaan sekaligus → satu entri per permukaan; Esc kembali ke grafik; Simpan mengirim set lengkap', () => {
        renderPlain();
        fireEvent.click(tooth(23));

        expect(
            document.querySelector('[data-test="tooth-detail"]'),
        ).not.toBeNull();
        // Alur bertahap (D-252): kategori → kondisi → baru permukaan dicentang.
        // Panel bertingkat: Gigi 23 → Patologi → Karies.
        expect(screen.queryByRole('radio', { name: /Karies/ })).toBeNull();
        fireEvent.click(screen.getByRole('button', { name: /^Patologi/ }));
        expect(
            screen.getByRole('heading', { name: 'Patologi' }),
        ).not.toBeNull();
        fireEvent.click(
            screen.getByRole('radio', { name: 'CAR Karies (berlubang)' }),
        );
        fireEvent.click(screen.getByRole('checkbox', { name: 'Mesial' }));
        fireEvent.click(screen.getByRole('checkbox', { name: 'Bukal/Labial' }));
        expect(
            screen.getByRole('radio', { name: 'Per permukaan' }),
        ).toHaveProperty('checked', true);
        expect(
            document.querySelector('[data-test="tooth-draft-summary"]')
                ?.textContent,
        ).toBe('23 · Mesial, Bukal/Labial · Karies (berlubang)');
        fireEvent.click(screen.getByRole('button', { name: 'Terapkan' }));

        fireEvent.keyDown(screen.getByRole('button', { name: 'Grafik' }), {
            key: 'Escape',
        });
        expect(document.querySelector('[data-test="tooth-detail"]')).toBeNull();
        expect(tooth(23).textContent).toBe('CAR');

        fireEvent.click(screen.getByRole('button', { name: 'Simpan' }));
        expect(put.mock.calls[0][1]).toEqual({
            base_version: 0,
            entries: [
                {
                    tooth_number: 23,
                    surface: 'mesial',
                    tooth_condition_id: 2,
                    note: null,
                },
                {
                    tooth_number: 23,
                    surface: 'buccal',
                    tooth_condition_id: 2,
                    note: null,
                },
            ],
        });
    });

    it('skala nomor gigi memindah gigi aktif; hanya-baca tanpa pemilih permukaan dan tanpa kartu kondisi', () => {
        renderPlain(staffOdontogram({ can: { update: false } }));
        fireEvent.click(tooth(11));

        expect(
            screen.queryByRole('radio', { name: 'Seluruh gigi' }),
        ).toBeNull();
        expect(screen.queryByRole('radio', { name: /Karies/ })).toBeNull();
        fireEvent.click(screen.getByRole('button', { name: 'Gigi 12' }));
        expect(screen.getByRole('heading', { name: 'Gigi 12' })).not.toBeNull();
        expect(
            screen
                .getByRole('button', { name: 'Gigi 12' })
                .getAttribute('aria-current'),
        ).toBe('true');
    });

    it('tingkat panel: kembali dari kondisi ke kelompok lalu ke "Gigi n"; kondisi tunggal (Sehat/normal) langsung ke catatan', () => {
        renderPlain();
        fireEvent.click(tooth(16));

        fireEvent.click(screen.getByRole('button', { name: /^Restorasi/ }));
        fireEvent.click(screen.getByRole('radio', { name: 'TMB Tambalan' }));
        expect(
            screen.getByRole('heading', { name: 'Tambalan' }),
        ).not.toBeNull();
        fireEvent.click(
            screen.getByRole('button', { name: 'Kembali ke pilihan kondisi' }),
        );
        expect(
            screen.getByRole('heading', { name: 'Restorasi' }),
        ).not.toBeNull();
        fireEvent.click(
            screen.getByRole('button', { name: 'Kembali ke kelompok kondisi' }),
        );
        expect(screen.getByRole('heading', { name: 'Gigi 16' })).not.toBeNull();

        fireEvent.click(
            screen.getByRole('radio', { name: 'SOU Sehat/normal' }),
        );
        expect(
            screen.getByRole('heading', { name: 'Sehat/normal' }),
        ).not.toBeNull();
        expect(screen.getByRole('button', { name: 'Terapkan' })).not.toBeNull();
    });
});

describe('detail gigi bertahap', () => {
    it('dibuka tanpa pemilih permukaan; kategori = kotak kosong tak bisa dipilih; kondisi = kotak berlabel termasuk akar, servikal, kelas 4', () => {
        renderPanel();
        fireEvent.click(tooth(23));
        const root = document.querySelector('[data-test="surface-root"]');

        expect(root?.getAttribute('data-stage')).toBe('hidden');
        expect(screen.queryByRole('checkbox')).toBeNull();
        expect(
            screen.getByRole('button', { name: /Periodontal gigi 23/ }),
        ).not.toBeNull();

        fireEvent.click(screen.getByRole('button', { name: /^Patologi/ }));
        expect(root?.getAttribute('data-stage')).toBe('empty');
        expect(screen.queryByRole('checkbox')).toBeNull();

        fireEvent.click(
            screen.getByRole('radio', { name: 'CAR Karies (berlubang)' }),
        );
        expect(root?.getAttribute('data-stage')).toBe('ready');
        expect(
            screen
                .getAllByRole('checkbox')
                .map((item) => item.closest('label')?.textContent),
        ).toEqual([
            'Akar',
            'Servikal bukal/labial',
            'Bukal/Labial',
            'Mesial',
            'Oklusal/Insisal',
            'Distal',
            'Lingual/Palatal',
            'Servikal lingual/palatal',
            'Kelas 4 mesial',
            'Kelas 4 distal',
        ]);

        fireEvent.click(screen.getByRole('checkbox', { name: 'Akar' }));
        expect(
            document.querySelector('[data-test="tooth-draft-summary"]')
                ?.textContent,
        ).toBe('23 · Akar · Karies (berlubang)');
        fireEvent.click(screen.getByRole('button', { name: 'Terapkan' }));
        fireEvent.keyDown(screen.getByRole('button', { name: 'Grafik' }), {
            key: 'Escape',
        });
        fireEvent.click(screen.getByRole('button', { name: 'Simpan' }));
        expect(put.mock.calls[0][1]).toEqual({
            base_version: 0,
            entries: [
                {
                    tooth_number: 23,
                    surface: 'root',
                    tooth_condition_id: 2,
                    note: null,
                },
            ],
        });
    });

    it('kelas 4 tidak ditawarkan untuk gigi posterior (16)', () => {
        renderPanel();
        fireEvent.click(tooth(16));
        fireEvent.click(screen.getByRole('button', { name: /^Patologi/ }));
        fireEvent.click(
            screen.getByRole('radio', { name: 'CAR Karies (berlubang)' }),
        );

        expect(screen.getByRole('checkbox', { name: 'Akar' })).not.toBeNull();
        expect(screen.queryByRole('checkbox', { name: /Kelas 4/ })).toBeNull();
    });
});
