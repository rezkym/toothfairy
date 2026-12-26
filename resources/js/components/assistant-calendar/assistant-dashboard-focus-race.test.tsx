import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import type { ComponentProps } from 'react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import {
    makeAppointment,
    makeCalendar,
    makeColumn,
    makeSession,
} from '@/test-support/assistant-calendar/calendar-fixtures';
import { PanelHeader } from '@/components/assistant-calendar/panels/panel-layer';
import AssistantDashboard from '@/pages/staff/assistant-dashboard';
import type { AssistantDashboardProps } from '@/types/assistant-calendar';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({
        href,
        children,
        ...props
    }: Omit<ComponentProps<'a'>, 'href'> & {
        href: string | { url: string };
    }) => (
        <a href={typeof href === 'string' ? href : href.url} {...props}>
            {children}
        </a>
    ),
    router: { get: vi.fn(), reload: vi.fn(), post: vi.fn() },
    usePage: () => ({ url: '/staff/dashboard' }),
}));

// Hanya isi panel walk-in yang diganti (form dan POST-nya diuji di `walk-in-panel.test.tsx`): "Stub daftar" = 201 sukses
// (`onChanged(id baru)`), "Stub selesai" = tombol "Selesai" ringkasan sukses (`onClose`). Radix Dialog, `PanelLayer`,
// `useCalendarPanels.close` dan `returnFocus` yang dipakai halaman adalah kode asli.
vi.mock('@/components/assistant-calendar/panels/walk-in-panel', () => ({
    WalkInPanel: (props: {
        isFirst: boolean;
        onClose: () => void;
        onChanged: (id?: number) => void;
    }) => (
        <>
            <PanelHeader
                title="Daftarkan pasien"
                isFirst={props.isFirst}
                onClose={props.onClose}
            />
            <button type="button" onClick={() => props.onChanged(3)}>
                Stub daftar
            </button>
            <button type="button" onClick={props.onClose}>
                Stub selesai
            </button>
        </>
    ),
}));

// Harapan: domains/08-assistant-calendar/ui.md §3.8 (fokus dikembalikan ke pemicu hanya bila fokus hilang; perpindahan fokus yang disengaja aplikasi
// tidak ditimpa) dan pengecualian walk-in sukses N2 (fokus akhir = kartu baru, tidak bergantung kapan reload tiba), keputusan
// user 5 Des 2026 (D-399). Urutan dikunci dengan timer palsu hanya untuk `setTimeout` (pengirim `onCloseAutoFocus` Radix
// setelah animasi keluar): S = klik "Selesai", R = props kalender baru tiba (reload), F = fokus-kembali Radix.
const scrollIntoView = vi.fn();

beforeEach(() => {
    vi.stubGlobal('matchMedia', () => ({
        matches: false,
        addEventListener: () => {},
        removeEventListener: () => {},
    }));
    HTMLElement.prototype.scrollIntoView = scrollIntoView;
    vi.useFakeTimers({ toFake: ['setTimeout'] });
});

afterEach(() => {
    cleanup();
    vi.useRealTimers();
    vi.unstubAllGlobals();
    scrollIntoView.mockReset();
});

const APPOINTMENTS = [
    makeAppointment({ id: 1, queue_number: 1, patient_name: 'Ani' }),
    makeAppointment({ id: 2, queue_number: 2, patient_name: 'Citra' }),
];

function dashboardProps(withNewCard: boolean): AssistantDashboardProps {
    return {
        pendingApprovalsReminderCount: 0,
        calendarFilters: { date: '2026-11-30', view: 'day', doctor_id: null },
        calendarDoctors: [{ id: 7, display_name: 'drg. Rina', branches: [] }],
        familyRelationships: [],
        bookingRules: { self_cancellation_cutoff_minutes: 120 },
        calendar: makeCalendar({
            appointment_count: withNewCard ? 3 : 2,
            columns: [
                makeColumn({
                    sessions: [
                        makeSession({
                            appointments: withNewCard
                                ? [
                                      ...APPOINTMENTS,
                                      makeAppointment({
                                          id: 3,
                                          queue_number: 3,
                                          patient_name: 'Dewi',
                                      }),
                                  ]
                                : APPOINTMENTS,
                        }),
                    ],
                    patient_count: withNewCard ? 3 : 2,
                }),
            ],
        }),
    };
}

const card = (id: number): HTMLElement =>
    document.querySelector<HTMLElement>(
        `[data-test="calendar-card-${id}"]`,
    ) as HTMLElement;

const freeSpace = (): HTMLElement =>
    screen.getByRole('button', { name: /Daftarkan pasien walk-in/ });

const click = (name: string) =>
    fireEvent.click(screen.getByRole('button', { name }));

/** Microtask `close()` (fokus ke pemicu) jalan; timer belum. */
const flushMicrotasks = () => act(async () => {});

/** Fokus-kembali Radix datang (`setTimeout(0)` FocusScope). */
function runRadixTimers(): void {
    act(() => {
        vi.runAllTimers();
    });
}

describe('assistant-dashboard — fokus akhir walk-in sukses tidak bergantung waktu tiba reload (N2, D-399)', () => {
    it('S < R < F: reload tiba setelah "Selesai" dan sebelum fokus-kembali Radix: fokus tetap di kartu baru, bukan "Daftarkan" lama', async () => {
        const { rerender } = render(
            <AssistantDashboard {...dashboardProps(false)} />,
        );
        const free = freeSpace();

        fireEvent.click(free);
        click('Stub daftar');
        click('Stub selesai');
        await flushMicrotasks();
        expect(document.activeElement).toBe(free);

        rerender(<AssistantDashboard {...dashboardProps(true)} />);
        expect(document.activeElement).toBe(card(3));

        runRadixTimers();

        expect(document.activeElement).toBe(card(3));
        expect(document.activeElement).not.toBe(free);
    });

    it('R < S: reload tiba sebelum "Selesai": fokus akhir kartu baru', async () => {
        const { rerender } = render(
            <AssistantDashboard {...dashboardProps(false)} />,
        );

        fireEvent.click(freeSpace());
        click('Stub daftar');
        rerender(<AssistantDashboard {...dashboardProps(true)} />);
        click('Stub selesai');
        await flushMicrotasks();
        runRadixTimers();

        expect(document.activeElement).toBe(card(3));
    });

    it('R > F: reload tiba setelah fokus-kembali Radix: fokus akhir kartu baru', async () => {
        const { rerender } = render(
            <AssistantDashboard {...dashboardProps(false)} />,
        );

        fireEvent.click(freeSpace());
        click('Stub daftar');
        click('Stub selesai');
        await flushMicrotasks();
        runRadixTimers();
        rerender(<AssistantDashboard {...dashboardProps(true)} />);

        expect(document.activeElement).toBe(card(3));
    });

    it('penutupan biasa tanpa walk-in sukses: fokus kembali ke ruang kosong pemicu dan tetap di sana', async () => {
        render(<AssistantDashboard {...dashboardProps(false)} />);
        const free = freeSpace();

        fireEvent.click(free);
        click('Stub selesai');
        await flushMicrotasks();
        runRadixTimers();

        expect(document.activeElement).toBe(free);
    });
});
