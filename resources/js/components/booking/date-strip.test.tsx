import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { useState } from 'react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import {
    DateStrip,
    type BookingWindow,
    type DateStripDate,
} from '@/components/booking/date-strip';

// Harapan dari domains/04-booking/ui.md §3.1 dan D-106 (jawaban Orca atas ask MT-T3.5-02), bukan dari perilaku kode.
// Horizon [domains/04-booking/spec.md §4.1 (dulu Q46)]: hari ini 2026-11-09 (Senin) s.d. 2027-11-09, tanggal lokal cabang.
const WINDOW: BookingWindow = {
    min_date: '2026-11-09',
    max_date: '2027-11-09',
    branch_timezone: 'Asia/Jakarta',
    horizon_months: 12,
};

function isoDate(offset: number): string {
    return new Date(Date.UTC(2026, 10, 9 + offset)).toISOString().slice(0, 10);
}

// Satu entri per hari dalam horizon (kontrak D-105). Override per tanggal untuk skenario.
function makeDates(
    overrides: Record<string, Partial<DateStripDate>> = {},
): DateStripDate[] {
    return Array.from({ length: 366 }, (_, offset) => {
        const date = isoDate(offset);

        return {
            date,
            has_sessions: true,
            remaining_capacity: 8,
            ...overrides[date],
        };
    });
}

const DEFAULT_OVERRIDES = {
    '2026-11-10': { remaining_capacity: 0 }, // Penuh
    '2026-11-11': { has_sessions: false, remaining_capacity: 0 }, // Tidak ada sesi
};

type Props = {
    value?: string;
    dates?: DateStripDate[];
    onChange?: (date: string) => void;
};

function renderStrip({
    value = '2026-11-09',
    dates = makeDates(DEFAULT_OVERRIDES),
    onChange = () => {},
}: Props = {}) {
    return render(
        <DateStrip
            dates={dates}
            bookingWindow={WINDOW}
            value={value}
            onChange={onChange}
        />,
    );
}

// Parent terkontrol: value mengikuti onChange seperti halaman sebenarnya.
function ControlledStrip({
    initial,
    onChange,
}: {
    initial: string;
    onChange: (date: string) => void;
}) {
    const [value, setValue] = useState(initial);

    return (
        <DateStrip
            dates={makeDates(DEFAULT_OVERRIDES)}
            bookingWindow={WINDOW}
            value={value}
            onChange={(date) => {
                setValue(date);
                onChange(date);
            }}
        />
    );
}

function radios(): HTMLElement[] {
    return screen.getAllByRole('radio');
}

function radioFor(day: number): HTMLElement {
    const found = radios().find(
        (radio) =>
            radio.querySelector('[data-slot="date-number"]')?.textContent ===
            String(day),
    );

    if (!found) {
        throw new Error(`Kartu tanggal ${day} tidak tampil`);
    }

    return found;
}

beforeEach(() => {
    // Radix Select membutuhkan API ini yang tidak ada di jsdom.
    Element.prototype.hasPointerCapture = () => false;
    Element.prototype.scrollIntoView = () => {};
});

afterEach(() => {
    cleanup();
    vi.restoreAllMocks();
});

describe('DateStrip — tampilan kartu (domains/04-booking/ui.md §3.1)', () => {
    it('berupa radiogroup bernama "Pilih tanggal" berisi tujuh kartu mulai hari ini', () => {
        renderStrip();

        expect(
            screen.getByRole('radiogroup', { name: 'Pilih tanggal' }),
        ).toBeTruthy();
        expect(radios()).toHaveLength(7);
        expect(
            radios().map(
                (radio) =>
                    radio.querySelector('[data-slot="date-number"]')
                        ?.textContent,
            ),
        ).toEqual(['9', '10', '11', '12', '13', '14', '15']);
    });

    it('menampilkan nama hari singkat dan keterangan sisa / Penuh / Tidak ada sesi', () => {
        renderStrip();

        expect(radioFor(9).textContent).toContain('Sen');
        expect(radioFor(9).textContent).toContain('8 sisa');
        expect(radioFor(10).textContent).toContain('Sel');
        expect(radioFor(10).textContent).toContain('Penuh');
        expect(radioFor(11).textContent).toContain('Tidak ada sesi');
    });

    it('menyebut Penuh bila ada sesi tetapi sisa kuota nol atau negatif (D-106 butir 5)', () => {
        renderStrip({
            dates: makeDates({
                '2026-11-12': { remaining_capacity: 0 },
                '2026-11-13': { remaining_capacity: -1 },
            }),
        });

        expect(radioFor(12).textContent).toContain('Penuh');
        expect(radioFor(13).textContent).toContain('Penuh');
    });

    it('menandai tanggal terpilih dengan aria-checked dan isi --primary', () => {
        renderStrip({ value: '2026-11-12' });

        expect(radioFor(12).getAttribute('aria-checked')).toBe('true');
        expect(radioFor(12).classList.contains('bg-primary')).toBe(true);
        expect(radioFor(9).getAttribute('aria-checked')).toBe('false');
        expect(radioFor(9).classList.contains('bg-primary')).toBe(false);
    });

    it('menandai hanya hari ini dengan penanda aria-label "Hari ini" (titik --brand-pink)', () => {
        renderStrip({ value: '2026-11-12' });

        const markers = screen.getAllByLabelText('Hari ini');

        expect(markers).toHaveLength(1);
        expect(radioFor(9).contains(markers[0])).toBe(true);
        expect(markers[0].classList.contains('bg-brand-pink')).toBe(true);
    });

    it('menandai tanggal tanpa sesi dengan aria-disabled dan latar --muted', () => {
        renderStrip();

        expect(radioFor(11).getAttribute('aria-disabled')).toBe('true');
        expect(radioFor(11).classList.contains('bg-muted')).toBe(true);
        expect(radioFor(9).getAttribute('aria-disabled')).not.toBe('true');
        expect(radioFor(10).getAttribute('aria-disabled')).not.toBe('true');
    });

    it('tidak membuat kartu bila dates kosong (belum ada dokter)', () => {
        renderStrip({ dates: [] });

        expect(screen.queryAllByRole('radio')).toHaveLength(0);
    });
});

describe('DateStrip — memilih dengan klik', () => {
    it('memanggil onChange dengan tanggal Y-m-d saat kartu diklik', () => {
        const onChange = vi.fn();
        renderStrip({ onChange });

        fireEvent.click(radioFor(12));

        expect(onChange).toHaveBeenCalledWith('2026-11-12');
    });

    it('kartu Penuh tetap bisa dipilih', () => {
        const onChange = vi.fn();
        renderStrip({ onChange });

        fireEvent.click(radioFor(10));

        expect(onChange).toHaveBeenCalledWith('2026-11-10');
    });

    it('kartu tanpa sesi tidak memanggil onChange', () => {
        const onChange = vi.fn();
        renderStrip({ onChange });

        fireEvent.click(radioFor(11));

        expect(onChange).not.toHaveBeenCalled();
    });
});

describe('DateStrip — keyboard (domains/04-booking/ui.md §3.1)', () => {
    it('hanya kartu terpilih yang ada di urutan Tab (roving tabindex)', () => {
        renderStrip({ value: '2026-11-12' });

        expect(radioFor(12).getAttribute('tabindex')).toBe('0');
        expect(radioFor(9).getAttribute('tabindex')).toBe('-1');
        expect(radioFor(13).getAttribute('tabindex')).toBe('-1');
    });

    it('panah kanan memilih tanggal berikutnya dan memindahkan fokus', () => {
        const onChange = vi.fn();
        render(<ControlledStrip initial="2026-11-09" onChange={onChange} />);

        radioFor(9).focus();
        fireEvent.keyDown(radioFor(9), { key: 'ArrowRight' });

        // 10 Nov berstatus Penuh tetapi tetap bisa dipilih.
        expect(onChange).toHaveBeenCalledWith('2026-11-10');
        expect(document.activeElement).toBe(radioFor(10));
    });

    it('panah kiri memilih tanggal sebelumnya', () => {
        const onChange = vi.fn();
        render(<ControlledStrip initial="2026-11-12" onChange={onChange} />);

        radioFor(12).focus();
        fireEvent.keyDown(radioFor(12), { key: 'ArrowLeft' });

        // 11 Nov tanpa sesi dilewati.
        expect(onChange).toHaveBeenCalledWith('2026-11-10');
        expect(document.activeElement).toBe(radioFor(10));
    });

    it('panah kanan melewati tanggal tanpa sesi', () => {
        const onChange = vi.fn();
        render(<ControlledStrip initial="2026-11-10" onChange={onChange} />);

        radioFor(10).focus();
        fireEvent.keyDown(radioFor(10), { key: 'ArrowRight' });

        expect(onChange).toHaveBeenCalledWith('2026-11-12');
    });

    it('panah kiri di tanggal pertama horizon tidak melakukan apa-apa', () => {
        const onChange = vi.fn();
        renderStrip({ onChange });

        radioFor(9).focus();
        fireEvent.keyDown(radioFor(9), { key: 'ArrowLeft' });

        expect(onChange).not.toHaveBeenCalled();
    });

    it('panah kanan di kartu terakhir menggeser jendela dan memfokuskan tanggal berikutnya', () => {
        const onChange = vi.fn();
        render(<ControlledStrip initial="2026-11-15" onChange={onChange} />);

        radioFor(15).focus();
        fireEvent.keyDown(radioFor(15), { key: 'ArrowRight' });

        expect(onChange).toHaveBeenCalledWith('2026-11-16');
        expect(radioFor(16).getAttribute('aria-checked')).toBe('true');
        expect(document.activeElement).toBe(radioFor(16));
    });

    it('tidak menangani tombol selain panah kiri/kanan', () => {
        const onChange = vi.fn();
        renderStrip({ onChange });

        radioFor(9).focus();
        fireEvent.keyDown(radioFor(9), { key: 'ArrowDown' });
        fireEvent.keyDown(radioFor(9), { key: 'a' });

        expect(onChange).not.toHaveBeenCalled();
    });
});

describe('DateStrip — panah geser 7 hari dan batas 12 bulan (domains/04-booking/spec.md §4.1 (dulu Q46))', () => {
    const PREVIOUS = 'Pekan sebelumnya';
    const NEXT = 'Pekan berikutnya';
    const LIMIT_TEXT = 'Pendaftaran paling jauh 12 bulan ke depan';

    it('panah berikutnya menggeser tujuh hari tanpa mengubah tanggal terpilih', () => {
        const onChange = vi.fn();
        renderStrip({ onChange });

        fireEvent.click(screen.getByRole('button', { name: NEXT }));

        expect(
            radios().map(
                (radio) =>
                    radio.querySelector('[data-slot="date-number"]')
                        ?.textContent,
            ),
        ).toEqual(['16', '17', '18', '19', '20', '21', '22']);
        expect(onChange).not.toHaveBeenCalled();
    });

    it('panah sebelumnya dinonaktifkan di awal horizon dan aktif setelah menggeser', () => {
        renderStrip();

        const previous = screen.getByRole('button', {
            name: PREVIOUS,
        }) as HTMLButtonElement;
        expect(previous.disabled).toBe(true);

        fireEvent.click(screen.getByRole('button', { name: NEXT }));
        expect(previous.disabled).toBe(false);

        fireEvent.click(previous);
        expect(radioFor(9)).toBeTruthy();
        expect(previous.disabled).toBe(true);
    });

    it('teks batas 12 bulan tidak tampil di awal horizon', () => {
        renderStrip();

        expect(screen.queryByText(LIMIT_TEXT)).toBeNull();
    });

    it('di akhir horizon panah berikutnya nonaktif dan teks batas tampil terhubung lewat aria-describedby', () => {
        renderStrip({ value: '2027-11-09' });

        const next = screen.getByRole('button', {
            name: NEXT,
        }) as HTMLButtonElement;
        const help = screen.getByText(LIMIT_TEXT);

        expect(next.disabled).toBe(true);
        expect(next.getAttribute('aria-describedby')).toBe(help.id);
        expect(help.id).not.toBe('');
        expect(radios().at(-1)?.textContent).toContain('9');
        expect(radios()).toHaveLength(7);
    });

    it('D-278 (2): angka bulan pada teks batas mengikuti bookingWindow.horizon_months, bukan 12 tertulis', () => {
        render(
            <DateStrip
                dates={makeDates(DEFAULT_OVERRIDES)}
                bookingWindow={{ ...WINDOW, horizon_months: 6 }}
                value="2027-11-09"
                onChange={() => {}}
            />,
        );

        expect(
            screen.getByText('Pendaftaran paling jauh 6 bulan ke depan'),
        ).toBeTruthy();
        expect(screen.queryByText(LIMIT_TEXT)).toBeNull();
    });
});

describe('DateStrip — pemilih bulan (domains/04-booking/ui.md §3.1)', () => {
    it('berlabel "Bulan" dan menampilkan bulan kartu pertama', () => {
        renderStrip();

        const trigger = screen.getByRole('combobox', { name: 'Bulan' });

        expect(trigger.textContent).toContain('November 2026');
    });

    it('memuat bulan dari hari ini sampai batas horizon saja', () => {
        renderStrip();

        fireEvent.keyDown(screen.getByRole('combobox', { name: 'Bulan' }), {
            key: 'ArrowDown',
        });

        const options = screen.getAllByRole('option');

        expect(options[0].textContent).toBe('November 2026');
        expect(options.at(-1)?.textContent).toBe('November 2027');
        expect(options).toHaveLength(13);
    });

    it('memilih bulan menggeser jendela ke tanggal 1 bulan itu tanpa mengubah tanggal terpilih', () => {
        const onChange = vi.fn();
        renderStrip({ onChange });

        fireEvent.keyDown(screen.getByRole('combobox', { name: 'Bulan' }), {
            key: 'ArrowDown',
        });
        fireEvent.click(screen.getByRole('option', { name: 'Januari 2027' }));

        expect(
            radios().map(
                (radio) =>
                    radio.querySelector('[data-slot="date-number"]')
                        ?.textContent,
            ),
        ).toEqual(['1', '2', '3', '4', '5', '6', '7']);
        expect(
            screen
                .getByRole('combobox', { name: 'Bulan' })
                .textContent?.includes('Januari 2027'),
        ).toBe(true);
        expect(onChange).not.toHaveBeenCalled();
    });
});
