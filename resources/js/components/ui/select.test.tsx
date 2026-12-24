import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
});

// D-238 butir 3, design/04-components/01-buttons-forms.md §4 (kolom isian 40px, ponsel 44px): trigger Select default sejajar dengan Input; sm tidak berubah.
function renderTrigger(size?: 'sm' | 'default') {
    render(
        <Select>
            <SelectTrigger aria-label="Role" size={size}>
                <SelectValue placeholder="Pilih" />
            </SelectTrigger>
        </Select>,
    );

    return screen.getByRole('combobox', { name: 'Role' });
}

describe('Select ukuran bawaan (D-238 butir 3)', () => {
    it('trigger default memuat h-11 dan md:h-10, bukan h-9', () => {
        const { className } = renderTrigger();

        expect(className).toContain('data-[size=default]:h-11');
        expect(className).toContain('md:data-[size=default]:h-10');
        expect(className).not.toContain('data-[size=default]:h-9');
    });

    it('trigger sm tetap h-8 (tidak berubah)', () => {
        const { className } = renderTrigger('sm');

        expect(className).toContain('data-[size=sm]:h-8');
    });
});

// D-334: nilai panjang tidak boleh melebarkan trigger melewati wadahnya (sheet bergeser ke samping): trigger `min-w-0`, nilai
// dipotong satu baris dengan "…" (`truncate`), bukan pasangan `line-clamp-1` + `flex` yang saling membatalkan; daftar pilihan
// membungkus teks panjang dan lebarnya dibatasi layar.
describe('Select nilai panjang (D-334)', () => {
    it('trigger min-w-0 dan elemen nilai truncate (bukan line-clamp-1 + flex yang saling membatalkan)', () => {
        const { className } = renderTrigger();

        expect(className).toContain('min-w-0');
        expect(className).toContain('*:data-[slot=select-value]:truncate');
        expect(className).not.toContain('*:data-[slot=select-value]:line-clamp-1');
        expect(className).not.toContain('*:data-[slot=select-value]:flex');
    });

    it('menimpa truncate di elemen nilai dengan text-clip menghilangkan pemotongan (dipakai pemilih Sesi antrean dan dialog Pulihkan, pengecualian D-334)', () => {
        render(
            <Select>
                <SelectTrigger
                    aria-label="Sesi"
                    className="whitespace-normal *:data-[slot=select-value]:text-clip *:data-[slot=select-value]:whitespace-normal"
                >
                    <SelectValue placeholder="Pilih" />
                </SelectTrigger>
            </Select>,
        );
        const { className } = screen.getByRole('combobox', { name: 'Sesi' });

        // twMerge: `text-clip` dan `truncate` satu grup (text-overflow), jadi truncate kit hilang dan tidak ada ellipsis/overflow-hidden.
        expect(className).toContain('*:data-[slot=select-value]:text-clip');
        expect(className).not.toContain('*:data-[slot=select-value]:truncate');
        expect(className).toContain('min-w-0');
    });

    it('nama aksesibel trigger memuat teks nilai lengkap walau dipotong tampilan', () => {
        const long = 'drg. Demo Fiktif Ani Hastuti M.Kom. · Cabang Utama Dengan Nama Sangat Panjang';
        render(
            <Select value="a">
                <SelectTrigger>
                    <SelectValue>{long}</SelectValue>
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="a">{long}</SelectItem>
                </SelectContent>
            </Select>,
        );

        expect(screen.getByRole('combobox').textContent).toContain(long);
    });

    it('SelectItem membungkus teks panjang (tanpa whitespace-nowrap dan tanpa truncate) dan boleh menyusut (min-w-0)', () => {
        render(
            <Select open value="a">
                <SelectTrigger aria-label="Dokter">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="a">Teks panjang sekali</SelectItem>
                </SelectContent>
            </Select>,
        );
        const item = document.querySelector('[data-slot="select-item"]') as HTMLElement;

        expect(item.className).not.toContain('whitespace-nowrap');
        expect(item.className).not.toContain('truncate');
        expect(item.className).toContain('min-w-0');
    });

    it('SelectContent dibatasi lebar yang tersedia di layar (var Radix, bukan nilai piksel mentah)', () => {
        render(
            <Select open value="a">
                <SelectTrigger aria-label="Dokter">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="a">Satu</SelectItem>
                </SelectContent>
            </Select>,
        );
        const content = document.querySelector('[data-slot="select-content"]') as HTMLElement;

        expect(content.className).toContain('max-w-(--radix-select-content-available-width)');
        expect(content.className).not.toMatch(/\[\d+px\]/);
    });
});

// D-1007, design/04-components/01-buttons-forms.md §4: Enter yang memilih butir tidak diteruskan ke elemen yang mendapat fokus sesudahnya.
describe('Select Enter (D-1007)', () => {
    function renderOpenList(onKeyDown = vi.fn(), onValueChange = vi.fn()) {
        vi.stubGlobal(
            'ResizeObserver',
            class {
                observe(): void {}
                unobserve(): void {}
                disconnect(): void {}
            },
        );
        // jsdom tidak punya scrollIntoView; Radix memanggilnya saat memindah fokus dengan panah.
        HTMLElement.prototype.scrollIntoView = vi.fn();
        render(
            <Select onValueChange={onValueChange}>
                <SelectTrigger aria-label="Masa">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent onKeyDown={onKeyDown}>
                    <SelectItem value="3">3 tahun</SelectItem>
                    <SelectItem value="5">5 tahun</SelectItem>
                </SelectContent>
            </Select>,
        );
        fireEvent.keyDown(screen.getByRole('combobox'), { key: 'Enter' });

        return { onKeyDown, onValueChange };
    }

    it('Enter pada butir memilih nilainya dan aksi bawaannya dicegah', () => {
        const { onKeyDown, onValueChange } = renderOpenList();

        const notPrevented = fireEvent.keyDown(screen.getByRole('option', { name: '3 tahun' }), { key: 'Enter' });

        expect(onValueChange).toHaveBeenCalledWith('3');
        expect(notPrevented).toBe(false);
        expect(onKeyDown).toHaveBeenCalledTimes(1);
    });

    it('tombol selain Enter tidak dicegah dan onKeyDown pemakai SelectContent tetap terpanggil', () => {
        const { onKeyDown } = renderOpenList();
        const content = screen.getByRole('listbox');
        // Panah, Home, End, dan Tab dicegah Radix sendiri, jadi tidak bisa membedakan kode kita; panah dibuktikan di test berikutnya.
        const keys = [' ', 'a', 'Shift', 'PageDown', 'F2'];

        const notPrevented = keys.map((key) => fireEvent.keyDown(content, { key }));

        expect(notPrevented).toEqual(keys.map(() => true));
        expect(onKeyDown).toHaveBeenCalledTimes(keys.length);
    });

    it('panah bawah tetap memindah fokus ke butir berikutnya', async () => {
        renderOpenList();
        const first = screen.getByRole('option', { name: '3 tahun' });
        first.focus();

        fireEvent.keyDown(first, { key: 'ArrowDown' });

        await vi.waitFor(() => expect(document.activeElement).toBe(screen.getByRole('option', { name: '5 tahun' })));
    });
});
