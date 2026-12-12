import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { ExpandableText } from '@/components/expandable-text';

const LONG_TEXT =
    'Pasien mengeluh nyeri pada gigi belakang kanan bawah sejak tiga hari lalu dan sulit mengunyah makanan keras.';

// jsdom tidak punya layout: tinggi dipalsukan. Teks "terpotong" bila scrollHeight > clientHeight.
function mockHeights(scrollHeight: number, clientHeight: number): void {
    vi.spyOn(HTMLElement.prototype, 'scrollHeight', 'get').mockReturnValue(
        scrollHeight,
    );
    vi.spyOn(HTMLElement.prototype, 'clientHeight', 'get').mockReturnValue(
        clientHeight,
    );
}

beforeEach(() => {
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
    vi.restoreAllMocks();
    vi.unstubAllGlobals();
});

// Harapan: D-255 (aksi "Tampilkan selengkapnya" aksesibel untuk sel panjang), jawaban orchestrator Q7 (dipotong 2 baris,
// tombol hanya bila benar-benar terpotong, aria-expanded + aria-controls, teks "Tampilkan selengkapnya"/"Tampilkan lebih
// sedikit"), design/06-accessibility.md §Fokus keyboard, §Tabel, kontrol, dan pemilih tanggal (keyboard, target sentuh 44px, fokus terlihat), design/05-ux-writing.md §4 (bahasa Indonesia).
describe('ExpandableText teks terpotong', () => {
    it('teks dipotong dua baris (line-clamp-2) dan tombol muncul bila terpotong', () => {
        mockHeights(80, 40);
        render(<ExpandableText>{LONG_TEXT}</ExpandableText>);

        expect(
            screen.getByText(LONG_TEXT).classList.contains('line-clamp-2'),
        ).toBe(true);
        expect(
            screen.getByRole('button', { name: 'Tampilkan selengkapnya' }),
        ).toBeTruthy();
    });

    it('tanpa tombol bila teks muat (tidak terpotong)', () => {
        mockHeights(40, 40);
        render(<ExpandableText>Gigi 36</ExpandableText>);

        expect(screen.queryByRole('button')).toBeNull();
    });

    it('tombol bertipe button, aria-expanded=false dan aria-controls menunjuk teks', () => {
        mockHeights(80, 40);
        render(<ExpandableText>{LONG_TEXT}</ExpandableText>);
        const button = screen.getByRole('button');
        const text = screen.getByText(LONG_TEXT);

        expect(button.getAttribute('type')).toBe('button');
        expect(button.getAttribute('aria-expanded')).toBe('false');
        expect(button.getAttribute('aria-controls')).toBe(text.id);
        expect(text.id).not.toBe('');
    });

    it('target sentuh: tombol memakai Button kit (tinggi 44px di ponsel)', () => {
        mockHeights(80, 40);
        render(<ExpandableText>{LONG_TEXT}</ExpandableText>);
        const button = screen.getByRole('button');

        expect(button.getAttribute('data-slot')).toBe('button');
        expect(button.classList.contains('h-11')).toBe(true);
    });
});

describe('ExpandableText dibuka dan ditutup', () => {
    it('klik membuka: potongan hilang, aria-expanded=true, teks tombol "Tampilkan lebih sedikit"', () => {
        mockHeights(80, 40);
        render(<ExpandableText>{LONG_TEXT}</ExpandableText>);
        fireEvent.click(screen.getByRole('button'));
        const button = screen.getByRole('button', {
            name: 'Tampilkan lebih sedikit',
        });

        expect(button.getAttribute('aria-expanded')).toBe('true');
        expect(
            screen.getByText(LONG_TEXT).classList.contains('line-clamp-2'),
        ).toBe(false);
    });

    it('saat terbuka tombol tetap ada walau teks tidak lagi terpotong', () => {
        mockHeights(80, 40);
        render(<ExpandableText>{LONG_TEXT}</ExpandableText>);
        mockHeights(80, 80);
        fireEvent.click(screen.getByRole('button'));

        expect(
            screen.getByRole('button', { name: 'Tampilkan lebih sedikit' }),
        ).toBeTruthy();
    });

    it('klik kedua menutup kembali', () => {
        mockHeights(80, 40);
        render(<ExpandableText>{LONG_TEXT}</ExpandableText>);
        fireEvent.click(screen.getByRole('button'));
        fireEvent.click(screen.getByRole('button'));

        expect(
            screen.getByRole('button', { name: 'Tampilkan selengkapnya' }),
        ).toBeTruthy();
        expect(
            screen.getByText(LONG_TEXT).classList.contains('line-clamp-2'),
        ).toBe(true);
    });

    it('teks lengkap selalu ada di DOM (pembaca layar tidak kehilangan isi)', () => {
        mockHeights(80, 40);
        render(<ExpandableText>{LONG_TEXT}</ExpandableText>);

        expect(screen.getByText(LONG_TEXT).textContent).toBe(LONG_TEXT);
    });
});

// design/06-accessibility.md §Fokus keyboard (2.4.7): "tidak ada `outline: none` tanpa pengganti" — elemen ber-`outline-none` wajib punya outline fokus.
function outlineRemovedWithoutReplacement(elements: Element[]): Element[] {
    return elements.filter(
        (element) =>
            element.classList.contains('outline-none') &&
            !element.classList.contains('focus-visible:outline-ring'),
    );
}

describe('ExpandableText token dan fokus', () => {
    it('tanpa warna mentah atau hex', () => {
        mockHeights(80, 40);
        const { container } = render(
            <ExpandableText>{LONG_TEXT}</ExpandableText>,
        );
        const tokens = Array.from(container.querySelectorAll('*')).flatMap(
            (element) => Array.from(element.classList),
        );
        const rawColor =
            /(^|:)(text|bg|border|ring|outline)-(white|black|(slate|gray|zinc|neutral|red|green|blue|pink)-\d+)/;

        expect(
            tokens.filter(
                (token) =>
                    rawColor.test(token) || /#[0-9a-fA-F]{3,8}/.test(token),
            ),
        ).toEqual([]);
    });

    it('fokus keyboard terlihat: tidak ada outline yang dihilangkan tanpa pengganti', () => {
        mockHeights(80, 40);
        const { container } = render(
            <ExpandableText>{LONG_TEXT}</ExpandableText>,
        );
        const elements = Array.from(container.querySelectorAll('*'));

        expect(outlineRemovedWithoutReplacement(elements)).toEqual([]);
    });
});
