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

import type {
    Session,
    SessionDoctor,
} from '@/components/sessions/session-options';
import { SessionSheet } from '@/components/sessions/session-sheet';
import { stubMatchMedia } from '@/hooks/stub-match-media';

vi.mock('@inertiajs/react', () => ({
    // Zona klinik Jakarta; cabang uji di Jayapura (UTC+9) supaya zona yang dipakai terbukti dari tanggal "hari ini".
    usePage: () => ({ props: { clinicTimezone: 'Asia/Jakarta' } }),
    Form: ({
        children,
    }: {
        children: (props: {
            processing: boolean;
            errors: Record<string, string>;
        }) => ReactNode;
    }) => <form>{children({ processing: false, errors: {} })}</form>,
}));

vi.mock('@/hooks/use-is-phone', () => ({ useIsPhone: () => false }));

beforeEach(() => {
    stubMatchMedia();
    // 2026-12-17 15:30 UTC: Jakarta (UTC+7) 22.30 masih Kamis 17 Desember, Jayapura (UTC+9) 00.30 sudah Jumat 18 Desember.
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(new Date('2026-12-17T15:30:00Z'));
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe(): void {}
            unobserve(): void {}
            disconnect(): void {}
        },
    );
    window.HTMLElement.prototype.scrollIntoView = () => {};
    window.HTMLElement.prototype.hasPointerCapture = () => false;
});

afterEach(() => {
    cleanup();
    vi.useRealTimers();
    vi.unstubAllGlobals();
});

const BRANCH = { id: 1, name: 'Cabang Cempaka', timezone: 'Asia/Jayapura' };
const DOCTORS: SessionDoctor[] = [
    { id: 1, display_name: 'drg. Heidi', branches: [BRANCH] },
    {
        id: 2,
        display_name: 'drg. Dua Cabang',
        branches: [
            BRANCH,
            { id: 2, name: 'Cabang Dahlia', timezone: 'Asia/Jakarta' },
        ],
    },
];

function session(): Session {
    return {
        id: 7,
        doctor_id: 1,
        branch_id: 1,
        // 2026-12-20 00.30 WIT = 2026-12-19 15:30 UTC: tanggal lokal cabang 20 Desember.
        starts_at: '2026-12-19T15:30:00.000000Z',
        ends_at: '2026-12-19T16:00:00.000000Z',
        branch_timezone: 'Asia/Jayapura',
        capacity: 5,
        filled_capacity: 0,
        remaining_capacity: 5,
        state: 'open',
        state_label: 'Dibuka',
        affected_appointments: [],
    };
}

function renderSheet(
    editing: Session | null,
    doctors = DOCTORS,
    defaultDate = '2036-11-10',
) {
    return render(
        <SessionSheet
            session={editing}
            doctors={doctors}
            states={[{ value: 'open', label: 'Dibuka' }]}
            defaultDate={defaultDate}
            branchQuotas={[]}
            open
            onOpenChange={() => {}}
            onCloseAutoFocus={() => {}}
            onSaved={() => {}}
        />,
    );
}

function dateButton(): HTMLButtonElement {
    return document.getElementById('date') as HTMLButtonElement;
}

function hiddenDate(): HTMLInputElement {
    return document.querySelector<HTMLInputElement>(
        'input[type="hidden"][name="date"]',
    )!;
}

function dayButton(label: string): HTMLButtonElement {
    return screen.getAllByRole('button', {
        name: new RegExp(`(^|, )${label}(,|$)`),
    })[0] as HTMLButtonElement;
}

function today(): string | null | undefined {
    return document
        .querySelector('td[data-today="true"]')
        ?.getAttribute('data-day');
}

// PK-65b, design/04-components/01-buttons-forms.md §9 dan D-761: "Tanggal" sheet sesi adalah `DateField` tak terkendali. Ubah memakai zona cabang
// sesi; Buat memakai zona cabang terpilih, dan zona klinik selama belum ada cabang terpilih (zona tidak pernah kosong).
describe('SessionSheet isian tanggal (PK-65b)', () => {
    it('PK-65b: Buat: tombol kalender ber-id date, label "Tanggal", nilai awal dari tanggal filter, isian tersembunyi Y-m-d', () => {
        renderSheet(null, [DOCTORS[0]]);

        expect(dateButton().tagName).toBe('BUTTON');
        expect(document.querySelector('label[for="date"]')?.textContent).toBe(
            'Tanggal',
        );
        expect(dateButton().textContent).toBe('10 Nov 2036');
        expect(hiddenDate().value).toBe('2036-11-10');
        expect(document.querySelector('input[type="date"]')).toBeNull();
    });

    it('PK-65b: Ubah: tanggal lokal cabang sesi (20 Des 2026 di Jayapura) dan "hari ini" mengikuti zona cabang sesi (Jumat 18)', () => {
        renderSheet(session());

        expect(dateButton().textContent).toBe('20 Des 2026');
        expect(hiddenDate().value).toBe('2026-12-20');

        fireEvent.click(dateButton());

        expect(today()).toBe('2026-12-18');
    });

    it('PK-65b: Buat dengan satu dokter dan satu cabang: cabang terpilih otomatis dan "hari ini" mengikuti zona cabang itu (Jayapura Jumat 18)', () => {
        renderSheet(null, [DOCTORS[0]], '2026-12-22');
        fireEvent.click(dateButton());

        expect(today()).toBe('2026-12-18');
    });

    it('PK-65b: Buat tanpa cabang terpilih memakai zona klinik, bukan zona kosong (Jakarta masih Kamis 17)', () => {
        renderSheet(null, [DOCTORS[1]], '2026-12-22');
        fireEvent.click(dateButton());

        expect(today()).toBe('2026-12-17');
    });

    it('PK-65b: memilih hari mengubah teks dan isian tersembunyi menjadi Y-m-d yang sama dengan isian lama; tanpa "Hapus tanggal"', () => {
        renderSheet(session());

        fireEvent.click(dateButton());
        fireEvent.click(dayButton('24 Desember 2026'));

        expect(dateButton().textContent).toBe('24 Des 2026');
        expect(hiddenDate().value).toBe('2026-12-24');

        fireEvent.click(dateButton());

        expect(screen.queryByText('Hapus tanggal')).toBeNull();
    });
});
