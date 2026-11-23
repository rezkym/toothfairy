import { cleanup, fireEvent, render } from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { ApprovalFilters } from '@/components/appointments/approval-filters';

// Sumber harapan: D-265 + jawaban orchestrator 23 Nov (urutan pilihan pengguna terbawa saat filter diganti, seperti `q`;
// `page` dibuang), D-121/D-122 butir 3 (filter langsung diterapkan).
const { get, pageState } = vi.hoisted(() => ({
    get: vi.fn(),
    pageState: { url: '/staff/approvals' },
}));

vi.mock('@inertiajs/react', () => ({
    router: { get },
    usePage: () => ({ url: pageState.url }),
}));

beforeEach(() => {
    get.mockReset();
    pageState.url = '/staff/approvals';
});

afterEach(() => cleanup());

function renderFilters(q: string | null = null) {
    render(
        <ApprovalFilters
            filters={{ doctor_id: null, branch_id: null, date: null, q }}
            doctors={[]}
            errors={{}}
        />,
    );
}

describe('ApprovalFilters membawa urutan (D-265)', () => {
    it('mengganti tanggal membawa sort, direction, dan q; halaman dibuang', () => {
        pageState.url =
            '/staff/approvals?q=Siti&page=3&sort=session&direction=desc';
        renderFilters('Siti');

        fireEvent.change(document.querySelector('#filter-date')!, {
            target: { value: '2036-11-10' },
        });

        const [url] = get.mock.calls[0];

        expect(url).toContain('date=2036-11-10');
        expect(url).toContain('q=Siti');
        expect(url).toContain('sort=session');
        expect(url).toContain('direction=desc');
        expect(url).not.toContain('page=');
    });

    it('tanpa urutan di URL, tidak ada sort di URL baru', () => {
        renderFilters();

        fireEvent.change(document.querySelector('#filter-date')!, {
            target: { value: '2036-11-10' },
        });

        expect(get.mock.calls[0][0]).toBe('/staff/approvals?date=2036-11-10');
    });
});
