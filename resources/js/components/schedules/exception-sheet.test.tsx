import {
    cleanup,
    fireEvent,
    render,
    screen,
    waitFor,
} from '@testing-library/react';
import type { ReactNode } from 'react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { ExceptionSheet } from '@/components/schedules/exception-sheet';
import { stubMatchMedia } from '@/test-support/hooks/stub-match-media';

const state = vi.hoisted(() => ({
    errors: {} as Record<string, string>,
}));

// `Form` Inertia diganti pembungkus sederhana agar galat server bisa disimulasikan.
vi.mock('@inertiajs/react', () => ({
    // Zona klinik untuk "hari ini" di isian tanggal (PK-65b); Makassar sudah Jumat 18 Desember saat Jakarta masih Kamis 17.
    usePage: () => ({ props: { clinicTimezone: 'Asia/Makassar' } }),
    Form: ({
        children,
    }: {
        children: (props: {
            processing: boolean;
            errors: Record<string, string>;
        }) => ReactNode;
    }) => <form>{children({ processing: false, errors: state.errors })}</form>,
}));

vi.mock('@/hooks/use-is-phone', () => ({ useIsPhone: () => false }));

// Harapan dari D-220 butir 3 (keputusan user, 14 Nov 2026) dan D-225: petunjuk di bawah "Alasan (opsional)" sheet
// pengecualian, tertaut aria-describedby; galat server tetap tertaut (design/04-components/01-buttons-forms.md §5).
const HINT = 'Jangan menulis NIK, alamat, atau data medis.';

beforeEach(() => {
    stubMatchMedia();
    // 2026-12-17 20:00 UTC = Jumat 18 Desember 2026 04.00 WITA.
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(new Date('2026-12-17T20:00:00Z'));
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
    state.errors = {};
    vi.useRealTimers();
    vi.unstubAllGlobals();
});

const onOpenChange = vi.fn();

function renderSheet(date: string | null = '2036-11-11') {
    return render(
        <ExceptionSheet
            exception={
                date === null
                    ? null
                    : {
                          id: 4,
                          doctor_id: 1,
                          branch_id: 1,
                          date,
                          reason: null,
                      }
            }
            doctors={[]}
            open
            onOpenChange={onOpenChange}
            onCloseAutoFocus={() => {}}
            onSuccess={() => {}}
        />,
    );
}

describe('ExceptionSheet (D-220 butir 3)', () => {
    it('petunjuk tampil di bawah "Alasan (opsional)" dan dirujuk aria-describedby', () => {
        renderSheet();

        const hint = screen.getByText(HINT);
        expect(hint.id).toBe('reason-hint');
        expect(hint.className).toContain('text-muted-foreground');
        const field = document.getElementById('reason') as HTMLElement;
        expect(field.getAttribute('aria-describedby')).toBe('reason-hint');
        expect(
            field.compareDocumentPosition(hint) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
    });

    it('saat galat server, aria-describedby memuat id galat lalu petunjuk, dan petunjuk tetap tampil', () => {
        state.errors = { reason: 'Alasan terlalu panjang.' };
        renderSheet();

        expect(
            document.getElementById('reason')?.getAttribute('aria-describedby'),
        ).toBe('reason-error reason-hint');
        expect(screen.getByText('Alasan terlalu panjang.')).not.toBeNull();
        expect(screen.getByText(HINT).id).toBe('reason-hint');
    });
});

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

// PK-65b, design/04-components/01-buttons-forms.md §9 dan D-761: "Tanggal" sheet libur adalah `DateField` tak terkendali (nama `date`, nilai awal dari
// baris, zona = zona klinik karena cabang dipilih di dalam sheet). Nilai terkirim tetap `Y-m-d`, label dan galat tidak berubah.
describe('ExceptionSheet isian tanggal (PK-65b)', () => {
    it('PK-65b: ubah: tombol kalender ber-id date, label "Tanggal", teks "d MMM yyyy" dan isian tersembunyi Y-m-d', () => {
        renderSheet('2036-11-11');

        expect(dateButton().tagName).toBe('BUTTON');
        expect(document.querySelector('label[for="date"]')?.textContent).toBe(
            'Tanggal',
        );
        expect(dateButton().textContent).toBe('11 Nov 2036');
        expect(hiddenDate().value).toBe('2036-11-11');
        expect(document.querySelector('input[type="date"]')).toBeNull();
    });

    it('PK-65b: tambah: "Pilih tanggal" dan isian tersembunyi kosong', () => {
        renderSheet(null);

        expect(dateButton().textContent).toBe('Pilih tanggal');
        expect(hiddenDate().value).toBe('');
    });

    it('PK-65b: memilih hari mengubah teks tombol dan isian tersembunyi menjadi Y-m-d yang sama dengan isian lama', () => {
        renderSheet(null);

        fireEvent.click(dateButton());
        fireEvent.click(dayButton('25 Desember 2026'));

        expect(dateButton().textContent).toBe('25 Des 2026');
        expect(hiddenDate().value).toBe('2026-12-25');
    });

    it('PK-65b: tanpa batas baru dan bukan opsional: hari kemarin bisa dipilih dan tidak ada "Hapus tanggal"', () => {
        renderSheet('2026-12-20');

        fireEvent.click(dateButton());

        expect(dayButton('1 Desember 2026').disabled).toBe(false);
        expect(screen.queryByText('Hapus tanggal')).toBeNull();
    });

    it('PK-65b: "hari ini" kalender mengikuti zona klinik (Makassar: Jumat 18, bukan Kamis 17)', () => {
        renderSheet('2026-12-20');

        fireEvent.click(dateButton());

        expect(
            document
                .querySelector('td[data-today="true"]')
                ?.getAttribute('data-day'),
        ).toBe('2026-12-18');
    });

    it('PK-65b: galat server memberi aria-invalid dan aria-describedby date-error pada tombol', () => {
        state.errors = { date: 'Tanggal wajib diisi.' };
        renderSheet(null);

        expect(dateButton().getAttribute('aria-invalid')).toBe('true');
        expect(dateButton().getAttribute('aria-describedby')).toBe(
            'date-error',
        );
        expect(document.getElementById('date-error')?.textContent).toBe(
            'Tanggal wajib diisi.',
        );
    });

    it('PK-65b: Esc menutup kalender saja: sheet tetap terbuka dan fokus kembali ke tombol tanggal', async () => {
        renderSheet('2026-12-20');

        fireEvent.click(dateButton());
        expect(
            document.querySelector('[data-slot="popover-content"]'),
        ).not.toBeNull();

        fireEvent.keyDown(document.activeElement ?? document.body, {
            key: 'Escape',
        });

        expect(
            document.querySelector('[data-slot="popover-content"]'),
        ).toBeNull();
        expect(document.querySelector('[role="dialog"]')).not.toBeNull();
        expect(onOpenChange).not.toHaveBeenCalled();
        await waitFor(() => expect(document.activeElement).toBe(dateButton()));
    });
});
