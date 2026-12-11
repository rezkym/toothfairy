import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import ConsentTextBody from '@/components/consents/consent-text-body';

afterEach(() => {
    cleanup();
});

const body = [
    '**Judul Fiktif**',
    '',
    'Paragraf pembuka.',
    '',
    '1. **Butir satu.** Isi satu.',
    '2. Isi dua.',
].join('\n');

describe('ConsentTextBody (domains/11-admin-settings/data.md §1: Markdown sederhana, D-59)', () => {
    it('merender paragraf dan teks tebal', () => {
        const { container } = render(<ConsentTextBody body={body} />);

        const paragraphs = container.querySelectorAll('p');
        expect(paragraphs).toHaveLength(2);
        expect(paragraphs[1].textContent).toBe('Paragraf pembuka.');
        expect(screen.getByText('Judul Fiktif').tagName).toBe('STRONG');
    });

    it('merender daftar bernomor sebagai ol', () => {
        const { container } = render(<ConsentTextBody body={body} />);

        const items = container.querySelectorAll('ol > li');
        expect(items).toHaveLength(2);
        expect(items[0].textContent).toBe('Butir satu. Isi satu.');
        expect(items[0].querySelector('strong')?.textContent).toBe(
            'Butir satu.',
        );
        expect(items[1].textContent).toBe('Isi dua.');
    });

    it('menampilkan HTML mentah sebagai teks biasa', () => {
        const { container } = render(
            <ConsentTextBody body={'<img src=x onerror="alert(1)"> aman'} />,
        );

        expect(container.querySelector('img')).toBeNull();
        expect(container.textContent).toBe(
            '<img src=x onerror="alert(1)"> aman',
        );
    });
});
