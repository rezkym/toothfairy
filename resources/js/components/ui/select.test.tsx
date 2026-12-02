import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

afterEach(() => cleanup());

// D-238 butir 3, design/04 §2 (kolom isian 40px, ponsel 44px): trigger Select default sejajar dengan Input; sm tidak berubah.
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

    it('trigger tidak memakai nilai mentah (hex atau [..px]) pada kelas baru', () => {
        const { className } = renderTrigger();

        expect(className).not.toMatch(/#[0-9a-fA-F]{3,8}\b/);
        expect(className).not.toMatch(/\[\d+px\]/);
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
