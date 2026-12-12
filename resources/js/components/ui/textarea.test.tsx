import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { Textarea } from '@/components/ui/textarea';

afterEach(() => cleanup());

// Harapan dari design/04-components/01-buttons-forms.md §3 (isian: latar putih, border `--input`, radius kontrol, teks 16px, galat border
// `--danger-solid`), design/02-design-tokens.md §4 (`--ring` D-114: outline 2px berjarak 2px) dan D-168 (komponen shadcn standar, token
// sama dengan `ui/input`).
describe('Textarea (design/04-components/01-buttons-forms.md §3, D-114, D-168)', () => {
    it('merender <textarea> dengan token isian design/04-components/01-buttons-forms.md §3', () => {
        render(<Textarea aria-label="Keluhan" defaultValue="Nyeri" />);

        const field = screen.getByLabelText('Keluhan');

        expect(field.tagName).toBe('TEXTAREA');
        expect(field.getAttribute('data-slot')).toBe('textarea');
        expect((field as HTMLTextAreaElement).value).toBe('Nyeri');

        for (const token of [
            'border-input',
            'bg-card',
            'rounded-lg',
            'text-base',
            'placeholder:text-placeholder',
        ]) {
            expect(field.className).toContain(token);
        }
    });

    it('fokus keyboard memakai outline D-114 dan galat memakai border danger', () => {
        render(<Textarea aria-label="Keluhan" aria-invalid />);

        const field = screen.getByLabelText('Keluhan');

        for (const token of [
            'focus-visible:outline-solid',
            'focus-visible:outline-2',
            'focus-visible:outline-offset-2',
            'focus-visible:outline-ring',
            'aria-invalid:border-destructive',
        ]) {
            expect(field.className).toContain(token);
        }
    });

    it('menerima className tambahan', () => {
        render(<Textarea aria-label="Keluhan" className="min-h-32" />);

        expect(screen.getByLabelText('Keluhan').className).toContain(
            'min-h-32',
        );
    });
});
