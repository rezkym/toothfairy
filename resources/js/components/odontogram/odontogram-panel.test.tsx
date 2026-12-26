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
import type { StaffOdontogram } from '@/components/odontogram/odontogram-options';
import { OdontogramPanel } from '@/components/odontogram/odontogram-panel';

type VisitOptions = {
    onSuccess?: () => void;
    onError?: (errors: Record<string, string>) => void;
    onFinish?: () => void;
};

const { put, post } = vi.hoisted(() => ({ put: vi.fn(), post: vi.fn() }));

vi.mock('@inertiajs/react', () => ({ router: { put, post } }));

// Harapan: domains/07-odontogram/ui.md §2.1 (pengalih Permanen/Susu/Campuran, singkatan + legenda, dokter "Simpan", asisten tanpa delegasi
// "Ajukan perubahan"), domains/07-odontogram/ui.md §3.7 (alert info "Perubahan perlu persetujuan dokter"), PRD ODONTO-04 (kondisi terakhir
// sebagai titik awal), kontrak D-178 (PUT body `{entries}` set lengkap; change request `proposed_values.odontogram` daftar
// lengkap; 422 `entries.N.*`), D-177 (dialog alasan), keputusan D-180 c/d/e/f/g (teks baru).
afterEach(() => {
    cleanup();
    put.mockReset();
    post.mockReset();
});

beforeEach(() => {
    // jsdom tidak punya ResizeObserver yang dipakai Radix Tooltip (pola link-account-dialog.test).
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe(): void {}
            unobserve(): void {}
            disconnect(): void {}
        },
    );
});

/** Elemen `[data-test]` (konvensi proyek, bukan `data-testid`). */
function byTest(id: string, root: ParentNode = document): HTMLElement {
    const element = root.querySelector<HTMLElement>(`[data-test="${id}"]`);

    if (element === null) {
        throw new Error(`data-test="${id}" tidak ditemukan`);
    }

    return element;
}

function queryByTest(id: string): HTMLElement | null {
    return document.querySelector<HTMLElement>(`[data-test="${id}"]`);
}

function renderPanel(
    odontogram: StaffOdontogram = staffOdontogram(),
    canRequestChange = false,
) {
    return render(
        <OdontogramPanel
            visitId={12}
            patientName="Siti Aminah"
            branchTimezone="Asia/Makassar"
            odontogram={odontogram}
            canRequestChange={canRequestChange}
        />,
    );
}

const tooth = (number: number) =>
    screen.getByRole('button', { name: new RegExp(`^Gigi ${number},`) });

/** Klik gigi → pilih kondisi + permukaan → "Terapkan". */
function applyCondition(number: number, condition: string, surface: string) {
    fireEvent.click(tooth(number));
    fireEvent.click(screen.getByRole('radio', { name: condition }));
    fireEvent.click(screen.getByRole('radio', { name: surface }));
    fireEvent.click(screen.getByRole('button', { name: 'Terapkan' }));
}

const latest = [
    {
        ...odontogramRow({
            tooth_number: 46,
            surface: null,
            surface_label: 'Seluruh gigi',
            tooth_condition_id: 14,
            condition_label: 'Goyang',
        }),
        recorded_on: '2036-11-03T02:00:00.000000Z',
    },
];

describe('OdontogramPanel', () => {
    it('pengalih "Jenis gigi" Permanen/Susu/Campuran, legenda "Keterangan", teks kosong', () => {
        renderPanel();

        const modes = screen.getByRole('radiogroup', { name: 'Jenis gigi' });
        expect(
            within(modes)
                .getAllByRole('radio')
                .map((item) => item.textContent),
        ).toEqual(['Permanen', 'Susu', 'Campuran']);
        expect(screen.getAllByRole('button', { name: /^Gigi / })).toHaveLength(
            32,
        );
        fireEvent.click(within(modes).getByRole('radio', { name: 'Campuran' }));
        expect(screen.getAllByRole('button', { name: /^Gigi / })).toHaveLength(
            52,
        );

        const legend = byTest('odontogram-legend');
        expect(within(legend).getByRole('heading').textContent).toBe(
            'Keterangan',
        );
        expect(legend.textContent).toContain('CAR');
        expect(legend.textContent).toContain('Karies (berlubang)');
        expect(within(legend).getAllByRole('listitem')).toHaveLength(15);
        expect(
            screen.getByText('Belum ada kondisi gigi yang dicatat.'),
        ).toBeTruthy();
    });

    it('ODONTO-04: kunjungan tanpa entri memakai kondisi terakhir sebagai titik awal + alert info + label asal', () => {
        renderPanel(staffOdontogram({ latest }));

        expect(byTest('odontogram-starting-point').textContent).toBe(
            'Odontogram kunjungan ini belum disimpan. Grafik menampilkan kondisi terakhir dari kunjungan sebelumnya sebagai titik awal.',
        );
        expect(tooth(46).textContent).toBe('GYG');
        expect(byTest('odontogram-entry-46-whole').textContent).toContain(
            'Kondisi terakhir · Senin, 3 November 2036',
        );
        expect(byTest('odontogram-dirty').textContent).toBe(
            'Ada perubahan yang belum disimpan.',
        );
    });

    it('entri kunjungan ini menang atas kondisi terakhir; tanpa alert titik awal dan tanpa status draf', () => {
        renderPanel(staffOdontogram({ entries: [odontogramRow()], latest }));

        expect(tooth(36).textContent).toBe('CAR');
        expect(tooth(46).textContent).toBe('');
        expect(queryByTest('odontogram-starting-point')).toBeNull();
        expect(queryByTest('odontogram-dirty')).toBeNull();
    });

    it('dokter: "Simpan" → PUT staff.visits.odontogram.update dengan set lengkap draf', () => {
        renderPanel(staffOdontogram({ entries: [odontogramRow()] }));
        applyCondition(11, 'SOU Sehat/normal', 'Seluruh gigi');
        fireEvent.click(screen.getByRole('button', { name: 'Simpan' }));

        expect(put).toHaveBeenCalledTimes(1);
        expect(put.mock.calls[0][0]).toBe('/staff/visits/12/odontogram');
        expect(put.mock.calls[0][1]).toEqual({
            base_version: 0,
            entries: [
                {
                    tooth_number: 11,
                    surface: null,
                    tooth_condition_id: 1,
                    note: null,
                },
                {
                    tooth_number: 36,
                    surface: 'occlusal',
                    tooth_condition_id: 2,
                    note: null,
                },
            ],
        });
        expect(
            screen.queryByRole('button', { name: 'Ajukan perubahan' }),
        ).toBeNull();
    });

    it('422 entries.N.* tampil di baris entri + alert danger', () => {
        renderPanel(staffOdontogram({ entries: [odontogramRow()] }));
        fireEvent.click(screen.getByRole('button', { name: 'Simpan' }));
        const options = put.mock.calls[0][2] as VisitOptions;
        act(() => {
            options.onError?.({
                'entries.0.tooth_condition_id':
                    'Kondisi gigi yang dipilih tidak tersedia.',
            });
            options.onFinish?.();
        });

        expect(byTest('odontogram-entry-36-occlusal-error').textContent).toBe(
            'Kondisi gigi yang dipilih tidak tersedia.',
        );
        expect(byTest('odontogram-error').textContent).toBe(
            'Kondisi gigi yang dipilih tidak tersedia.',
        );
    });

    it('D-178 temuan: kondisi nonaktif pada entri → badge "Tidak tersedia" + alert warning; legenda menandainya', () => {
        renderPanel(
            staffOdontogram({
                entries: [
                    odontogramRow({
                        tooth_condition_id: 99,
                        condition_label: 'Abrasi',
                    }),
                ],
            }),
        );

        expect(byTest('odontogram-inactive').textContent).toBe(
            'Kondisi Abrasi pada gigi 36 sudah tidak tersedia. Ganti kondisinya sebelum menyimpan.',
        );
        expect(byTest('odontogram-entry-36-occlusal').textContent).toContain(
            'Tidak tersedia',
        );
        expect(byTest('odontogram-legend').textContent).toContain(
            'Abrasi (tidak tersedia)',
        );
    });

    it('hanya-baca (tanpa hak): tanpa tombol aksi; titik awal tanpa kalimat simpan', () => {
        renderPanel(staffOdontogram({ latest, can: { update: false } }));

        expect(screen.queryByRole('button', { name: 'Simpan' })).toBeNull();
        expect(
            screen.queryByRole('button', { name: 'Ajukan perubahan' }),
        ).toBeNull();
        expect(byTest('odontogram-starting-point').textContent).toBe(
            'Grafik menampilkan kondisi terakhir dari kunjungan sebelumnya sebagai titik awal.',
        );
        fireEvent.click(tooth(46));
        expect(screen.queryByRole('button', { name: 'Terapkan' })).toBeNull();
    });

    it('asisten tanpa delegasi: tanpa perubahan → alert danger; ubah → dialog alasan D-177 chip "Odontogram" → POST daftar lengkap', () => {
        renderPanel(
            staffOdontogram({
                entries: [odontogramRow()],
                can: { update: false },
            }),
            true,
        );
        expect(screen.queryByRole('button', { name: 'Simpan' })).toBeNull();

        fireEvent.click(
            screen.getByRole('button', { name: 'Ajukan perubahan' }),
        );
        expect(byTest('odontogram-request-empty').textContent).toBe(
            'Tidak ada perubahan odontogram yang diajukan.',
        );
        expect(queryByTest('request-change-dialog')).toBeNull();

        applyCondition(11, 'SOU Sehat/normal', 'Seluruh gigi');
        fireEvent.click(
            screen.getByRole('button', { name: 'Ajukan perubahan' }),
        );
        const dialog = byTest('request-change-dialog');
        expect(byTest('request-change-fields', dialog).textContent).toBe(
            'Odontogram',
        );
        fireEvent.change(within(dialog).getByLabelText('Alasan perubahan'), {
            target: { value: 'Gigi 11 diperiksa ulang.' },
        });
        fireEvent.click(
            within(dialog).getByRole('button', { name: 'Ajukan perubahan' }),
        );

        expect(post).toHaveBeenCalledTimes(1);
        expect(post.mock.calls[0][0]).toBe(
            '/staff/visits/12/medical-record/change-requests',
        );
        expect(post.mock.calls[0][1]).toEqual({
            proposed_values: {
                odontogram: [
                    {
                        tooth_number: 11,
                        surface: null,
                        tooth_condition_id: 1,
                        note: null,
                    },
                    {
                        tooth_number: 36,
                        surface: 'occlusal',
                        tooth_condition_id: 2,
                        note: null,
                    },
                ],
            },
            reason: 'Gigi 11 diperiksa ulang.',
        });
    });
});
