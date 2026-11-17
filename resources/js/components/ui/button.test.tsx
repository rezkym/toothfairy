import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { Button } from '@/components/ui/button';

afterEach(() => {
    cleanup();
});

describe('Button (D-37)', () => {
    it('menampilkan teksnya', () => {
        render(<Button>Daftar</Button>);

        expect(screen.getByRole('button', { name: 'Daftar' }).textContent).toBe(
            'Daftar',
        );
    });

    it('bisa difokus', () => {
        render(<Button>Daftar</Button>);
        const button = screen.getByRole('button', { name: 'Daftar' });

        button.focus();

        expect(document.activeElement).toBe(button);
    });

    // DL-57 (b7), design/04 §1: outline = latar putih (--card), border --input.
    it('varian outline berlatar --card (putih), bukan --background (mint)', () => {
        render(<Button variant="outline">Batal</Button>);
        const { className } = screen.getByRole('button', { name: 'Batal' });

        expect(className).toContain('bg-card');
        expect(className).not.toContain('bg-background');
        expect(className).toContain('border-input');
    });
});

// D-238 butir 3, design/04 §1, DL-52: ukuran bawaan tombol = 44px di ponsel, 40px ≥768px (bawaan kit 36px diperbaiki).
describe('Button ukuran bawaan (D-238 butir 3)', () => {
    it('size default memuat h-11 md:h-10, bukan h-9', () => {
        render(<Button>Masuk</Button>);
        const { className } = screen.getByRole('button', { name: 'Masuk' });

        expect(className).toContain('h-11');
        expect(className).toContain('md:h-10');
        expect(className).not.toContain('h-9');
    });

    it('size sm dan lg tidak berubah (sm hanya baris tabel desktop)', () => {
        render(
            <>
                <Button size="sm">Kecil</Button>
                <Button size="lg">Besar</Button>
            </>,
        );

        expect(screen.getByRole('button', { name: 'Kecil' }).className).toContain('h-8');
        expect(screen.getByRole('button', { name: 'Besar' }).className).toContain('h-10');
    });
});

// D-245 (dasar design/04 §1 dan DESIGN.md aturan 10): tombol ikon 44×44 di ponsel, 40×40 mulai 768px (bawaan kit size-9 = 36px).
describe('Button size icon (D-245)', () => {
    it('size icon memuat size-11 dan md:size-10, bukan size-9', () => {
        render(<Button size="icon" aria-label="Menu" />);
        const { className } = screen.getByRole('button', { name: 'Menu' });

        expect(className).toContain('size-11');
        expect(className).toContain('md:size-10');
        expect(className).not.toMatch(/(^| )size-9( |$)/);
    });
});
