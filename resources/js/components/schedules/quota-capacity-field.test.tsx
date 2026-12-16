import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { QuotaCapacityField } from '@/components/schedules/quota-capacity-field';

afterEach(cleanup);

function renderField(
    errors: Record<string, string>,
    extra: { max?: number; hint?: string } = {},
) {
    return render(
        <QuotaCapacityField
            id="capacity"
            label="Kuota"
            value="5"
            onChange={() => {}}
            max={extra.max}
            hint={extra.hint}
            hintId="capacity-hint"
            errors={errors}
        />,
    );
}

// design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis: galat lalu bantuan; bantuan tidak hilang saat galat (D-626).
describe('QuotaCapacityField aria-describedby', () => {
    it('tanpa galat: bantuan tambahan lalu bantuan batas, tanpa aria-invalid', () => {
        renderField({}, { max: 10, hint: '3 pendaftar memakai kuota.' });

        const input = screen.getByLabelText('Kuota');

        expect(input.getAttribute('aria-describedby')).toBe(
            'capacity-hint capacity-max-help',
        );
        expect(input.hasAttribute('aria-invalid')).toBe(false);
    });

    it('dengan galat: galat, bantuan tambahan, lalu bantuan batas; semua bantuan tetap di DOM', () => {
        renderField(
            { capacity: 'Kuota melebihi batas.' },
            { max: 10, hint: '3 pendaftar memakai kuota.' },
        );

        const input = screen.getByLabelText('Kuota');

        expect(input.getAttribute('aria-describedby')).toBe(
            'capacity-error capacity-hint capacity-max-help',
        );
        expect(input.getAttribute('aria-invalid')).toBe('true');
        expect(document.getElementById('capacity-hint')).not.toBeNull();
        expect(document.getElementById('capacity-max-help')).not.toBeNull();
    });

    it('tanpa bantuan: tanpa galat tanpa atribut; dengan galat hanya galat', () => {
        const { unmount } = renderField({});

        expect(
            screen.getByLabelText('Kuota').hasAttribute('aria-describedby'),
        ).toBe(false);
        unmount();

        renderField({ capacity: 'Kuota wajib diisi.' });

        expect(
            screen.getByLabelText('Kuota').getAttribute('aria-describedby'),
        ).toBe('capacity-error');
    });
});
