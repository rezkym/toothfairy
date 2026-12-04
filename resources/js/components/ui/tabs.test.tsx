import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';

afterEach(() => cleanup());

function renderTabs(onValueChange = vi.fn()) {
    render(
        <Tabs value="a" onValueChange={onValueChange}>
            <TabsList aria-label="Uji">
                <TabsTrigger value="a">Satu</TabsTrigger>
                <TabsTrigger value="b">Dua</TabsTrigger>
            </TabsList>
            <TabsContent value="a">Isi satu</TabsContent>
            <TabsContent value="b">Isi dua</TabsContent>
        </Tabs>,
    );

    return onValueChange;
}

// Harapan: D-333 (tab bergaris bawah gaya shadcn: aktif teks foreground + garis bawah tebal, tidak aktif abu-abu, tanpa
// kotak/latar; target 44px di ponsel dan 32px mulai 768px; hanya token dan skala Tailwind).
describe('ui/tabs (D-333)', () => {
    it('peran ARIA: tablist bernama, dua tab satu terpilih, panel aktif saja yang tampil dan diberi nama oleh tabnya', () => {
        renderTabs();

        expect(screen.getByRole('tablist', { name: 'Uji' })).toBeTruthy();
        expect(
            screen.getByRole('tab', { name: 'Satu' }).getAttribute('aria-selected'),
        ).toBe('true');
        expect(
            screen.getByRole('tab', { name: 'Dua' }).getAttribute('aria-selected'),
        ).toBe('false');
        const panel = screen.getByRole('tabpanel', { name: 'Satu' });
        expect(panel.textContent).toBe('Isi satu');
        expect(screen.queryByText('Isi dua')).toBeNull();
    });

    it('slot data-slot seperti komponen kit lain', () => {
        renderTabs();

        expect(document.querySelector('[data-slot="tabs"]')).not.toBeNull();
        expect(document.querySelector('[data-slot="tabs-list"]')).not.toBeNull();
        expect(document.querySelectorAll('[data-slot="tabs-trigger"]')).toHaveLength(2);
        expect(document.querySelector('[data-slot="tabs-content"]')).not.toBeNull();
    });

    it('gaya garis bawah: list border-b tanpa latar; tab muted, aktif foreground dengan garis tebal; tanpa latar', () => {
        renderTabs();
        const list = screen.getByRole('tablist').className;
        const trigger = screen.getByRole('tab', { name: 'Satu' }).className;

        expect(list).toContain('border-b');
        expect(list).not.toMatch(/(^|\s)bg-/);
        expect(trigger).toContain('text-muted-foreground');
        expect(trigger).toContain('data-[state=active]:text-foreground');
        expect(trigger).toContain('after:h-0.75');
        expect(trigger).toContain('text-base');
        expect(trigger).toContain('font-medium');
        expect(trigger).toContain('gap-1.5');
        expect(list).toContain('gap-8');
        expect(trigger).toContain('data-[state=active]:after:bg-foreground');
        expect(trigger).not.toMatch(/(^|\s)(data-\[state=active\]:)?bg-/);
    });

    it('target 44px di ponsel dan 40px mulai 768px; cincin fokus kit', () => {
        renderTabs();
        const trigger = screen.getByRole('tab', { name: 'Satu' }).className;

        expect(trigger).toContain('h-11');
        expect(trigger).toContain('md:h-10');
        expect(trigger).toContain('focus-visible:outline-2');
        expect(trigger).toContain('focus-visible:outline-ring');
    });

    it('panel aktif tidak ikut urutan Tab (tabIndex -1): panel selalu diawali kolom cari, jadi Tab: tab aktif → isi panel (R6)', () => {
        renderTabs();

        expect(screen.getByRole('tabpanel', { name: 'Satu' }).getAttribute('tabindex')).toBe('-1');
    });

    it('tanpa nilai mentah: kelas list dan tab tanpa hex atau ukuran piksel arbitrer (atribut style Radix bukan milik kita)', () => {
        renderTabs();

        for (const element of [
            screen.getByRole('tablist'),
            screen.getByRole('tab', { name: 'Satu' }),
        ]) {
            expect(element.className).not.toMatch(/#[0-9a-fA-F]{3,8}\b/);
            expect(element.className).not.toMatch(/\[\d+px\]/);
        }
    });

    it('klik tab lain memanggil onValueChange; panah kanan memindah fokus ke tab berikutnya (Radix roving)', async () => {
        const onValueChange = renderTabs();
        const first = screen.getByRole('tab', { name: 'Satu' });

        first.focus();
        fireEvent.keyDown(first, { key: 'ArrowRight' });
        await waitFor(() =>
            expect(document.activeElement).toBe(
                screen.getByRole('tab', { name: 'Dua' }),
            ),
        );

        fireEvent.mouseDown(screen.getByRole('tab', { name: 'Dua' }));
        expect(onValueChange).toHaveBeenCalledWith('b');
    });
});
