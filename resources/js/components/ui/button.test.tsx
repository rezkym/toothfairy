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
});
