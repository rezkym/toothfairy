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

import { staffOdontogram } from '@/components/odontogram/odontogram-fixture';
import { OdontogramPanel } from '@/components/odontogram/odontogram-panel';
import type { OdontogramDetail } from '@/components/odontogram/periodontal-data';
import type { SavedVersion } from '@/types/ui';

// Harapan: domains/06-clinical-records/spec.md §4.18 (kirim `base_version`, versi yang dibuka), domains/07-odontogram/spec.md
// §4.11 (versi periodontal per gigi), domains/06-clinical-records/backend.md §3.5 (flash `saved_version`).

type Page = { flash: { saved_version?: SavedVersion } };
type VisitOptions = {
    onStart?: () => void;
    onSuccess?: (page: Page) => void;
    onError?: (errors: Record<string, string>) => void;
    onNetworkError?: () => void;
    onFinish?: () => void;
};
type VisitCall = [string, Record<string, unknown>, VisitOptions];

const { put, post, visit } = vi.hoisted(() => ({
    put: vi.fn(),
    post: vi.fn(),
    visit: vi.fn(),
}));
vi.mock('@inertiajs/react', () => ({ router: { put, post, visit } }));

beforeEach(() => {
    vi.useFakeTimers();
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
    put.mockReset();
    post.mockReset();
    visit.mockReset();
    vi.useRealTimers();
});

const SITES: OdontogramDetail['periodontal']['sites'] = [
    'disto_lingual',
    'mid_lingual',
    'mesio_lingual',
    'disto_buccal',
    'mid_buccal',
    'mesio_buccal',
].map((value) => ({
    value: value as OdontogramDetail['periodontal']['sites'][number]['value'],
    label_upper: value,
    label_lower: value,
}));

function detail(
    versions: { tooth_number: number; version: number }[] = [],
): OdontogramDetail {
    return {
        additional_surfaces: [],
        periodontal: {
            sites: SITES,
            measurements: [],
            limits: {
                probing_depth_max: 12,
                probing_depth_over: 13,
                recession_min: -5,
                recession_max: 12,
            },
            can: { update: true },
            versions,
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

function probingPanel(): HTMLElement {
    return document.querySelector<HTMLElement>(
        '[data-test="periodontal-probing"]',
    )!;
}

/** Buka panel probing; urutan klinis dimulai dari gigi 18. */
function openProbing() {
    fireEvent.click(
        screen.getByRole('radio', { name: 'Pemeriksaan Periodontal' }),
    );
}

/** Pindah ke gigi berikutnya sampai judul panel menyebut `tooth`. */
function moveTo(tooth: number) {
    for (let step = 0; step < 16; step++) {
        const heading = within(probingPanel()).getByRole('heading').textContent;

        if (heading === `Gigi ${tooth}`) {
            return;
        }

        fireEvent.click(
            within(probingPanel()).getByRole('button', {
                name: /Gigi berikutnya/,
            }),
        );
    }

    throw new Error(`Gigi ${tooth} tidak ditemukan`);
}

/** Isi satu angka kedalaman poket pada situs aktif. */
function pick(value: string) {
    fireEvent.click(
        within(probingPanel()).getByRole('button', { name: value }),
    );
}

function wait(milliseconds = 800) {
    act(() => {
        vi.advanceTimersByTime(milliseconds);
    });
}

const callFor = (index: number) => put.mock.calls[index] as VisitCall;

function periodontalPage(tooth: number, version: number): Page {
    return {
        flash: {
            saved_version: {
                kind: 'periodontal',
                visit_id: 12,
                tooth_number: tooth,
                follow_up_id: null,
                version,
            },
        },
    };
}

/** Jawab sukses kiriman ke-`index` dengan `saved_version` gigi itu. */
function succeed(index: number, page: Page) {
    act(() => {
        callFor(index)[2].onSuccess?.(page);
        callFor(index)[2].onFinish?.();
    });
}

describe('versi periodontal yang dipegang (PK-40)', () => {
    it('versi awal per gigi dari props; gigi yang tidak ada di daftar dikirim 0', () => {
        renderPanel(detail([{ tooth_number: 17, version: 4 }]));
        openProbing();
        pick('3');
        wait();
        succeed(0, periodontalPage(18, 1));
        moveTo(17);
        pick('3');
        wait();

        expect(callFor(0)[0]).toBe('/staff/visits/12/periodontal/18');
        expect(callFor(0)[1]).toMatchObject({ base_version: 0 });
        expect(callFor(1)[0]).toBe('/staff/visits/12/periodontal/17');
        expect(callFor(1)[1]).toMatchObject({ base_version: 4 });
    });

    it('tiga simpan berturut-turut di gigi yang sama memakai versi 0, 1, 2 dari flash', () => {
        renderPanel();
        openProbing();

        for (const version of [1, 2, 3]) {
            pick('3');
            wait();
            succeed(version - 1, periodontalPage(18, version));
        }

        expect(
            put.mock.calls.map((call) => (call as VisitCall)[1].base_version),
        ).toEqual([0, 1, 2]);
    });

    it('saved_version gigi 17 tidak dipakai untuk gigi 16', () => {
        renderPanel();
        openProbing();
        moveTo(16);
        pick('3');
        wait();
        succeed(0, periodontalPage(17, 9));
        pick('4');
        wait();

        expect(callFor(1)[1]).toMatchObject({ base_version: 0 });
    });
});
