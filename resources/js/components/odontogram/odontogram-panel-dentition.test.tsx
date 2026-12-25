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

import type { OdontogramDentition } from '@/components/odontogram/dentition';
import {
    odontogramRow,
    staffOdontogram,
} from '@/test-support/odontogram/odontogram-fixture';
import { OdontogramPanel } from '@/components/odontogram/odontogram-panel';
import type { OdontogramDetail } from '@/components/odontogram/periodontal-data';

// Harapan: bar atas maksimal dua kelompok pil (tampilan, lapisan); jenis gigi = kontrol sekunder yang ditentukan otomatis
// (umur + gigi tercatat) dan pilihan manual disimpan per pasien — D-252, D-253, perilaku eksperimen yang disetujui user.

const { put, post } = vi.hoisted(() => ({ put: vi.fn(), post: vi.fn() }));
vi.mock('@inertiajs/react', () => ({ router: { put, post } }));

afterEach(() => {
    cleanup();
    put.mockReset();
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

const DETAIL: OdontogramDetail = {
    additional_surfaces: [],
    periodontal: {
        sites: [],
        measurements: [],
        limits: {
            probing_depth_max: 12,
            probing_depth_over: 13,
            recession_min: -5,
            recession_max: 12,
        },
        can: { update: true },
    },
};

function dentition(
    overrides: Partial<OdontogramDentition> = {},
): OdontogramDentition {
    return {
        preference: null,
        suggested: null,
        age_years: null,
        can: { update: true },
        ...overrides,
    };
}

function renderPanel(value: OdontogramDentition, entries = [odontogramRow()]) {
    return render(
        <OdontogramPanel
            visitId={12}
            patientName="Siti Aminah"
            branchTimezone="Asia/Makassar"
            odontogram={staffOdontogram({ entries })}
            detail={DETAIL}
            dentition={value}
            canRequestChange={false}
        />,
    );
}

const modeRadio = (name: string) =>
    within(screen.getByRole('radiogroup', { name: 'Jenis gigi' })).getByRole(
        'radio',
        { name },
    );

describe('bar atas dan jenis gigi sekunder', () => {
    it('bar hanya dua kelompok pil (Tampilan grafik, Lapisan grafik); jenis gigi di kepala grafik dengan dasar otomatis dari umur', () => {
        renderPanel(dentition({ suggested: 'mixed', age_years: 8 }));
        const toolbar = document.querySelector<HTMLElement>('.odo-toolbar')!;

        expect(
            within(toolbar)
                .getAllByRole('radiogroup')
                .map((group) => group.getAttribute('aria-label')),
        ).toEqual(['Tampilan grafik', 'Lapisan grafik']);
        expect(
            within(toolbar).queryByRole('radiogroup', { name: 'Jenis gigi' }),
        ).toBeNull();
        expect(
            document.querySelector('[data-test="odontogram-dentition"]')
                ?.textContent,
        ).toContain('Jenis gigi · otomatis dari umur 8 tahun');
        expect(modeRadio('Campuran').getAttribute('data-state')).toBe('on');
        expect(screen.getAllByRole('button', { name: /^Gigi / })).toHaveLength(
            52,
        );
    });

    it('mengubah jenis gigi menyimpan pilihan per pasien; "Kembali otomatis" mengirim null dan kembali ke saran', () => {
        renderPanel(dentition({ suggested: 'mixed', age_years: 8 }));
        fireEvent.click(modeRadio('Permanen'));

        expect(put.mock.calls[0][0]).toBe('/staff/visits/12/dentition');
        expect(put.mock.calls[0][1]).toEqual({ dentition: 'permanent' });
        expect(put.mock.calls[0][2]).toMatchObject({
            only: ['odontogram_dentition'],
            preserveState: true,
        });
        expect(
            document.querySelector('[data-test="odontogram-dentition"]')
                ?.textContent,
        ).toContain('dipilih manual');

        // Satu antrean per panel: kiriman kedua berangkat sesudah yang pertama selesai.
        act(() => {
            put.mock.calls[0][2].onFinish();
        });
        fireEvent.click(
            screen.getByRole('button', { name: 'Kembali otomatis' }),
        );
        expect(put.mock.calls[1][1]).toEqual({ dentition: null });
        expect(modeRadio('Campuran').getAttribute('data-state')).toBe('on');
    });

    it('tanpa hak simpan: pilihan hanya untuk tampilan ini (tidak dikirim, ditandai "tidak disimpan")', () => {
        renderPanel(
            dentition({
                suggested: 'permanent',
                age_years: 40,
                can: { update: false },
            }),
        );
        fireEvent.click(modeRadio('Susu'));

        expect(put).not.toHaveBeenCalled();
        expect(
            document.querySelector('[data-test="odontogram-dentition"]')
                ?.textContent,
        ).toContain('(tidak disimpan)');
        expect(
            screen.queryByRole('button', { name: 'Kembali otomatis' }),
        ).toBeNull();
    });
});
