import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { approvalFixture } from '@/components/appointments/approval-fixture';
import { ApprovalTableHarness } from '@/components/appointments/approval-table-harness';

// Sumber harapan: D-265 (Data Table: urut kolom di server, pilih baris, kunci query bawaan, dua tabel berbagi urutan dari URL
// dengan pilihan terpisah), m13-fase-4.md MT-T13.3-02 (kolom dapat diurutkan: Pasien, Sesi, Diajukan; Sumber, Status, Aksi
// tidak; kotak pilih tidak membuka sheet; Setujui nonaktif bila !canApprove), design/04 §7.1a, D-122 butir 5 dan 8.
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

const SITI = approvalFixture();
const BUDI = approvalFixture({
    id: 6,
    patient: {
        id: 2,
        name: 'Budi Santoso',
        medical_record_number: 'RM-2036-00002',
    },
});

function renderTable(
    approvals = [SITI, BUDI],
    props: Partial<Parameters<typeof ApprovalTableHarness>[0]> = {},
) {
    const handlers = { onOpen: vi.fn(), onApprove: vi.fn() };

    render(
        <ApprovalTableHarness
            testId="approval-table"
            approvals={approvals}
            processingId={null}
            {...handlers}
            {...props}
        />,
    );

    return handlers;
}

describe('kolom dan urut (D-265)', () => {
    it('judul kolom: kotak pilih, Pasien, Sumber, Sesi, Diajukan, Status, Aksi (hanya pembaca layar)', () => {
        renderTable();

        // Judul yang dapat diurutkan tertulis dua kali di DOM (tombol ≥md, teks <md), jadi dicocokkan dari awal teks.
        const titles = [
            '',
            'Pasien',
            'Sumber',
            'Sesi',
            'Diajukan',
            'Status',
            'Aksi',
        ];
        const headers = [...document.querySelectorAll('thead th')];

        expect(headers).toHaveLength(titles.length);
        titles.forEach((title, index) => {
            expect(headers[index].textContent?.startsWith(title)).toBe(true);
        });
        expect(headers[0].textContent).toBe('');
        expect(
            document.querySelector('thead th:last-child span')?.className,
        ).toContain('sr-only');
    });

    it('hanya Pasien, Sesi, dan Diajukan yang dapat diurutkan', () => {
        renderTable();

        for (const title of ['Pasien', 'Sesi', 'Diajukan']) {
            expect(
                screen.getByRole('button', { name: `Urutkan ${title}` }),
            ).toBeTruthy();
        }

        for (const title of ['Sumber', 'Status', 'Aksi']) {
            expect(
                screen.queryByRole('button', { name: `Urutkan ${title}` }),
            ).toBeNull();
        }
        expect(document.querySelectorAll('th[aria-sort]')).toHaveLength(3);
    });

    it('klik judul mengurutkan lewat router.get dengan sort dan direction bawaan', () => {
        renderTable();

        fireEvent.click(screen.getByRole('button', { name: 'Urutkan Sesi' }));

        expect(get).toHaveBeenCalledWith(
            '/staff/approvals',
            { sort: 'session', direction: 'asc' },
            { preserveState: true, preserveScroll: true },
        );
    });

    it('filter dan kata cari di URL terbawa, halaman kembali ke 1', () => {
        pageState.url =
            '/staff/approvals?doctor_id=3&q=Siti&page=4&sort=patient&direction=asc';
        renderTable();

        fireEvent.click(screen.getByRole('button', { name: 'Urutkan Pasien' }));

        expect(get.mock.calls[0][1]).toEqual({
            doctor_id: '3',
            q: 'Siti',
            sort: 'patient',
            direction: 'desc',
        });
    });

    it('aria-sort mengikuti URL', () => {
        pageState.url = '/staff/approvals?sort=submitted&direction=desc';
        renderTable();

        expect(
            screen
                .getByRole('columnheader', { name: /Diajukan/ })
                .getAttribute('aria-sort'),
        ).toBe('descending');
        expect(
            screen
                .getByRole('columnheader', { name: /Pasien/ })
                .getAttribute('aria-sort'),
        ).toBe('none');
    });
});

describe('baris dan aksi (D-122 butir 5, 8)', () => {
    it('data-test baris, nama, aksi, dan sel dipertahankan', () => {
        renderTable([SITI]);

        const tr = document.querySelector('[data-test="approval-5"]');

        expect(tr).not.toBeNull();
        expect(
            document.querySelector('[data-test="view-approval-5"]')
                ?.textContent,
        ).toBe('Siti Aminah');
        expect(tr?.textContent).toContain('RM-2036-00001');
        expect(tr?.textContent).toContain('Online');
        expect(tr?.textContent).toContain(
            'drg. Heidi Mariska · Cabang Cempaka',
        );
        expect(tr?.querySelector('[data-slot="badge"]')?.textContent).toBe(
            'Menunggu Persetujuan',
        );
    });

    it('klik baris dan klik nama membuka sheet; klik kotak pilih tidak', () => {
        const { onOpen } = renderTable([SITI]);

        fireEvent.click(
            screen.getByRole('checkbox', { name: 'Pilih Siti Aminah' }),
        );
        expect(onOpen).not.toHaveBeenCalled();

        fireEvent.click(
            document.querySelector('[data-test="approval-5"] td:nth-child(3)')!,
        );
        expect(onOpen).toHaveBeenCalledTimes(1);

        fireEvent.click(
            screen.getByRole('button', {
                name: 'Lihat pendaftaran Siti Aminah',
            }),
        );
        expect(onOpen).toHaveBeenCalledTimes(2);
    });

    it('Setujui memanggil onApprove dan tidak membuka sheet; nonaktif bila sesi tidak Open atau sedang diproses', () => {
        const closed = approvalFixture({
            id: 7,
            patient: { id: 3, name: 'Cici', medical_record_number: 'RM-3' },
            session: { ...SITI.session, state: 'closed' },
        });
        const { onApprove, onOpen } = renderTable([SITI, closed, BUDI], {
            processingId: 6,
        });

        fireEvent.click(
            screen.getByRole('button', {
                name: 'Setujui pendaftaran Siti Aminah',
            }),
        );

        expect(onApprove).toHaveBeenCalledWith(SITI);
        expect(onOpen).not.toHaveBeenCalled();
        // design/04 §1: "Setujui" per baris = varian outline (ui/button tidak memberi atribut varian; kelas `border-input`).
        // Asersi kelas (`border-input` = tombol outline, design/04 §1): Button tanpa atribut varian, jadi diusulkan sebagai pengecualian 06 §E di luar D-385 (2), menunggu keputusan orchestrator (OQ-110).
        expect(
            screen.getByRole('button', {
                name: 'Setujui pendaftaran Siti Aminah',
            }).className,
        ).toContain('border-input');
        expect(
            (
                screen.getByRole('button', {
                    name: 'Setujui pendaftaran Cici',
                }) as HTMLButtonElement
            ).disabled,
        ).toBe(true);
        expect(
            (
                screen.getByRole('button', {
                    name: 'Setujui pendaftaran Budi Santoso',
                }) as HTMLButtonElement
            ).disabled,
        ).toBe(true);
    });
});

describe('pilih baris (D-265)', () => {
    it('ringkasan "n dari m baris dipilih" ber-data-test {tabel}-selection', () => {
        renderTable();

        fireEvent.click(
            screen.getByRole('checkbox', { name: 'Pilih Budi Santoso' }),
        );

        expect(
            document.querySelector('[data-test="approval-table-selection"]')
                ?.textContent,
        ).toBe('1 dari 2 baris dipilih');
    });
});

describe('dua tabel dengan kolom dan urutan bersama (D-265)', () => {
    function renderTwo(showSortSelect: boolean) {
        render(
            <>
                <ApprovalTableHarness
                    testId="approval-priority-table"
                    approvals={[SITI]}
                    processingId={null}
                    onOpen={vi.fn()}
                    onApprove={vi.fn()}
                />
                <ApprovalTableHarness
                    testId="approval-table"
                    approvals={[BUDI]}
                    processingId={null}
                    onOpen={vi.fn()}
                    onApprove={vi.fn()}
                    showSortSelect={showSortSelect}
                />
            </>,
        );
    }

    it('urutan dari URL yang sama tampil di kedua tabel; pilihan terpisah', () => {
        pageState.url = '/staff/approvals?sort=patient&direction=asc';
        renderTwo(false);

        expect(
            screen
                .getAllByRole('columnheader', { name: /Pasien/ })
                .map((th) => th.getAttribute('aria-sort')),
        ).toEqual(['ascending', 'ascending']);

        fireEvent.click(
            screen.getByRole('checkbox', { name: 'Pilih Siti Aminah' }),
        );

        expect(
            document.querySelector(
                '[data-test="approval-priority-table-selection"]',
            )?.textContent,
        ).toBe('1 dari 1 baris dipilih');
        expect(
            document.querySelector('[data-test="approval-table-selection"]')
                ?.textContent,
        ).toBe('0 dari 1 baris dipilih');
    });

    it('showSortSelect={false} pada tabel kedua: "Urutkan menurut" tampil sekali', () => {
        renderTwo(false);

        expect(
            screen.getAllByRole('combobox', { name: 'Urutkan menurut' }),
        ).toHaveLength(1);
        cleanup();

        renderTwo(true);

        expect(
            screen.getAllByRole('combobox', { name: 'Urutkan menurut' }),
        ).toHaveLength(2);
    });
});
