import { cleanup, render, screen } from '@testing-library/react';
import type { ComponentProps } from 'react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import type {
    AssistantDelegation,
    DelegationRequest,
} from '@/components/delegations/delegation-options';
import { AssistantDelegationTable } from '@/components/delegations/assistant-delegation-table';
import { DelegationRequestTable } from '@/components/delegations/delegation-request-table';
import { DelegationTable } from '@/components/delegations/delegation-table';
import { MyDelegationRequestList } from '@/components/delegations/my-delegation-request-list';
import { singlePage } from '@/components/paginated';

vi.mock('@inertiajs/react', () => ({
    router: { get: vi.fn() },
    usePage: () => ({ url: '/staff/delegations' }),
    Link: ({ href, children, ...props }: ComponentProps<'a'>) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
}));

// D-255: tabel delegasi memakai ui/table; nama di tabel permintaan = Button kit (bukan <button> native); alasan dan catatan
// penolakan panjang memakai "Tampilkan selengkapnya" (hanya bila terpotong, aksesibel).
const REQUEST: DelegationRequest = {
    id: 3,
    doctor_id: 5,
    doctor_name: 'drg. Rina',
    assistant_name: 'Sari Asisten',
    branch_id: 2,
    branch_name: 'Cabang Makassar',
    branch_timezone: 'Asia/Makassar',
    requested_fields: [{ value: 'diagnosis', label: 'Diagnosis' }],
    requested_valid_until: '2036-11-20T09:00:00.000000Z',
    can_manage_visibility: false,
    reason: 'Alasan panjang '.repeat(20),
    status: 'pending',
    status_label: 'Menunggu',
    review_note: null,
};

const DELEGATION: AssistantDelegation = {
    id: 8,
    assistant_name: 'Sari Asisten',
    doctor_id: 5,
    doctor_name: 'drg. Rina',
    branch_id: 2,
    branch_name: 'Cabang Makassar',
    branch_timezone: 'Asia/Makassar',
    allowed_fields: [{ value: 'diagnosis', label: 'Diagnosis' }],
    can_manage_visibility: false,
    valid_until: '2036-11-20T09:00:00.000000Z',
    status: 'active',
    status_label: 'Aktif',
};

function truncateText(): void {
    Object.defineProperty(HTMLElement.prototype, 'scrollHeight', {
        configurable: true,
        get: () => 100,
    });
    Object.defineProperty(HTMLElement.prototype, 'clientHeight', {
        configurable: true,
        get: () => 40,
    });
}

beforeEach(() => {
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe() {}
            unobserve() {}
            disconnect() {}
        },
    );
});

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
    Reflect.deleteProperty(HTMLElement.prototype, 'scrollHeight');
    Reflect.deleteProperty(HTMLElement.prototype, 'clientHeight');
});

describe('Tabel delegasi memakai ui/table (D-255)', () => {
    it('DelegationTable dokter dan asisten memakai tabel kit', () => {
        render(
            <DelegationTable
                onDetail={vi.fn()}
                delegations={singlePage([DELEGATION])}
                onRevoke={vi.fn()}
                isFiltered={false}
            />,
        );

        expect(screen.getByRole('table').getAttribute('data-slot')).toBe(
            'table',
        );
        cleanup();

        render(
            <AssistantDelegationTable
                onDetail={vi.fn()}
                delegations={singlePage([DELEGATION])}
                isFiltered={false}
            />,
        );

        expect(screen.getByRole('table').getAttribute('data-slot')).toBe(
            'table',
        );
    });

    it('DelegationRequestTable: tabel kit dan nama permintaan adalah Button kit', () => {
        render(
            <DelegationRequestTable
                isFiltered={false}
                requests={singlePage([REQUEST])}
                onOpen={vi.fn()}
            />,
        );

        expect(screen.getByRole('table').getAttribute('data-slot')).toBe(
            'table',
        );
        expect(
            screen
                .getByRole('button', { name: 'Lihat permintaan Sari Asisten' })
                .getAttribute('data-slot'),
        ).toBe('button');
    });

    it('MyDelegationRequestList: tabel kit', () => {
        render(
            <MyDelegationRequestList
                onDetail={vi.fn()}
                requests={singlePage([REQUEST])}
            />,
        );

        expect(screen.getByRole('table').getAttribute('data-slot')).toBe(
            'table',
        );
    });
});

describe('Teks panjang memakai "Tampilkan selengkapnya" (D-255)', () => {
    it('alasan permintaan terpotong → tombol aksesibel muncul', () => {
        truncateText();
        render(
            <DelegationRequestTable
                isFiltered={false}
                requests={singlePage([REQUEST])}
                onOpen={vi.fn()}
            />,
        );

        const toggle = screen.getByRole('button', {
            name: 'Tampilkan selengkapnya',
        });

        expect(toggle.getAttribute('aria-expanded')).toBe('false');
    });

    it('catatan penolakan pada daftar permintaan saya ikut dipotong', () => {
        truncateText();
        render(
            <MyDelegationRequestList
                onDetail={vi.fn()}
                requests={singlePage([
                    {
                        ...REQUEST,
                        status: 'rejected',
                        status_label: 'Ditolak',
                        review_note: 'Catatan panjang '.repeat(20),
                    },
                ])}
            />,
        );

        expect(
            screen.getByRole('button', { name: 'Tampilkan selengkapnya' }),
        ).toBeTruthy();
    });

    it('teks pendek tidak menampilkan tombol', () => {
        render(
            <DelegationRequestTable
                isFiltered={false}
                requests={singlePage([{ ...REQUEST, reason: 'Singkat.' }])}
                onOpen={vi.fn()}
            />,
        );

        expect(screen.queryByText('Tampilkan selengkapnya')).toBeNull();
    });
});
