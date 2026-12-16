import { cleanup, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { ExceptionSheet } from '@/components/schedules/exception-sheet';

const state = vi.hoisted(() => ({
    errors: {} as Record<string, string>,
}));

// `Form` Inertia diganti pembungkus sederhana agar galat server bisa disimulasikan.
vi.mock('@inertiajs/react', () => ({
    Form: ({
        children,
    }: {
        children: (props: {
            processing: boolean;
            errors: Record<string, string>;
        }) => ReactNode;
    }) => <form>{children({ processing: false, errors: state.errors })}</form>,
}));

vi.mock('@/hooks/use-is-phone', () => ({ useIsPhone: () => false }));

// Harapan dari D-220 butir 3 (keputusan user, 14 Nov 2026) dan D-225: petunjuk di bawah "Alasan (opsional)" sheet
// pengecualian, tertaut aria-describedby; galat server tetap tertaut (design/04-components/01-buttons-forms.md §5).
const HINT = 'Jangan menulis NIK, alamat, atau data medis.';

afterEach(() => {
    cleanup();
    state.errors = {};
});

function renderSheet() {
    return render(
        <ExceptionSheet
            exception={{
                id: 4,
                doctor_id: 1,
                branch_id: 1,
                date: '2036-11-11',
                reason: null,
            }}
            doctors={[]}
            open
            onOpenChange={() => {}}
            onCloseAutoFocus={() => {}}
            onSuccess={() => {}}
        />,
    );
}

describe('ExceptionSheet (D-220 butir 3)', () => {
    it('petunjuk tampil di bawah "Alasan (opsional)" dan dirujuk aria-describedby', () => {
        renderSheet();

        const hint = screen.getByText(HINT);
        expect(hint.id).toBe('reason-hint');
        expect(hint.className).toContain('text-muted-foreground');
        const field = document.getElementById('reason') as HTMLElement;
        expect(field.getAttribute('aria-describedby')).toBe('reason-hint');
        expect(
            field.compareDocumentPosition(hint) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
    });

    it('saat galat server, aria-describedby memuat id galat lalu petunjuk, dan petunjuk tetap tampil', () => {
        state.errors = { reason: 'Alasan terlalu panjang.' };
        renderSheet();

        expect(
            document.getElementById('reason')?.getAttribute('aria-describedby'),
        ).toBe('reason-error reason-hint');
        expect(screen.getByText('Alasan terlalu panjang.')).not.toBeNull();
        expect(screen.getByText(HINT).id).toBe('reason-hint');
    });
});
