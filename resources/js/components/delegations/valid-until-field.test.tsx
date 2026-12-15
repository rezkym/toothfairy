import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { ValidUntilField } from '@/components/delegations/delegation-form-fields';

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({
        props: {
            maxDelegationValidUntil: '2036-12-20T09:00:00.000000Z',
            clinicTimezone: 'Asia/Jakarta',
        },
    }),
}));

afterEach(cleanup);

function renderField(errors: Record<string, string>, timeZone: string | null) {
    return render(
        <ValidUntilField
            id="valid_until"
            value=""
            onChange={() => {}}
            timeZone={timeZone}
            errors={errors}
        />,
    );
}

// design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis: galat lalu bantuan; bantuan tidak hilang saat galat.
describe('ValidUntilField aria-describedby (urutan galat lalu bantuan)', () => {
    it('tanpa galat: hanya bantuan zona, tanpa aria-invalid', () => {
        renderField({}, 'Asia/Makassar');

        const input = screen.getByLabelText('Berlaku sampai');

        expect(input.getAttribute('aria-describedby')).toBe('valid_until-help');
        expect(input.hasAttribute('aria-invalid')).toBe(false);
    });

    it('dengan galat: galat lalu bantuan, bantuan tetap ada di DOM', () => {
        renderField({ valid_until: 'Tanggal tidak valid.' }, 'Asia/Makassar');

        const input = screen.getByLabelText('Berlaku sampai');

        expect(input.getAttribute('aria-describedby')).toBe(
            'valid_until-error valid_until-help',
        );
        expect(input.getAttribute('aria-invalid')).toBe('true');
        expect(document.getElementById('valid_until-help')).not.toBeNull();
    });

    it('tanpa pilihan cabang (tanpa bantuan): tanpa galat tanpa atribut, dengan galat hanya galat', () => {
        const { unmount } = renderField({}, null);

        expect(
            screen
                .getByLabelText('Berlaku sampai')
                .hasAttribute('aria-describedby'),
        ).toBe(false);
        unmount();

        renderField({ valid_until: 'Tanggal tidak valid.' }, null);

        expect(
            screen
                .getByLabelText('Berlaku sampai')
                .getAttribute('aria-describedby'),
        ).toBe('valid_until-error');
    });
});
