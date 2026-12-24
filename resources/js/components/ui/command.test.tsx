import { cleanup, render, screen } from '@testing-library/react';
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vite-plus/test';

import * as kit from '@/components/ui/command';
import {
    Command,
    CommandInput,
    CommandItem,
    CommandList,
} from '@/components/ui/command';

// Harapan: design/04-components/01-buttons-forms.md §12 (Kotak pilihan banyak) dan D-1006.
beforeAll(() => {
    HTMLElement.prototype.scrollIntoView = () => {};
});

afterAll(() => {
    Reflect.deleteProperty(HTMLElement.prototype, 'scrollIntoView');
});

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
    vi.unstubAllGlobals();
});

function renderCommand() {
    render(
        <Command label="Cari tindakan">
            <CommandInput placeholder="Cari tindakan" />
            <CommandList label="Tindakan">
                <CommandItem value="4">Scaling</CommandItem>
                <CommandItem value="8">Tambal sementara</CommandItem>
            </CommandList>
        </Command>,
    );
}

describe('Command (D-1006)', () => {
    it('hanya mengekspor empat bagian yang dipakai', () => {
        expect(Object.keys(kit).sort()).toEqual([
            'Command',
            'CommandInput',
            'CommandItem',
            'CommandList',
        ]);
    });

    it('kotak cari memakai Input kit (tinggi 44/40 px) dengan ikon cari dekoratif, dan bernama dari label Command', () => {
        renderCommand();
        const input = screen.getByRole('combobox', { name: 'Cari tindakan' });

        expect(input.getAttribute('data-slot')).toBe('command-input');
        expect(input.classList).toContain('h-11');
        expect(input.classList).toContain('md:h-10');
        expect(
            input.parentElement
                ?.querySelector('svg.lucide-search')
                ?.getAttribute('aria-hidden'),
        ).toBe('true');
    });

    it('butir bersorot memakai accent, tingginya 44/40 px, dan tidak menjadi pudar oleh data-disabled="false" bawaan cmdk', () => {
        renderCommand();
        const [first] = screen.getAllByRole('option');

        expect(first!.getAttribute('data-disabled')).toBe('false');
        expect([...first!.classList]).toEqual(
            expect.arrayContaining([
                'min-h-11',
                'md:min-h-10',
                'text-base',
                'data-[selected=true]:bg-accent',
                'data-[selected=true]:text-accent-foreground',
            ]),
        );
        expect(
            [...first!.classList].filter((name) =>
                /data-\[(disabled|selected)\]:/.test(name),
            ),
        ).toEqual([]);
    });
});
