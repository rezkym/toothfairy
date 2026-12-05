import { describe, expect, it } from 'vite-plus/test';

import {
    resolveDentition,
    type OdontogramDentition,
} from '@/components/odontogram/dentition';

function dentition(
    overrides: Partial<OdontogramDentition> = {},
): OdontogramDentition {
    return {
        preference: null,
        suggested: null,
        age_years: null,
        can: { update: true },
        ...overrides,
    };
}

describe('resolveDentition', () => {
    it('pilihan manual menang; tanpa itu gabungan saran umur dan gigi tercatat; tanpa keduanya Permanen', () => {
        expect(
            resolveDentition(
                dentition({ preference: 'primary', suggested: 'permanent' }),
                [36],
            ),
        ).toEqual({ mode: 'primary', basis: 'manual' });
        expect(
            resolveDentition(dentition({ suggested: 'mixed' }), [36]),
        ).toEqual({ mode: 'mixed', basis: 'age' });
        expect(
            resolveDentition(dentition({ suggested: 'permanent' }), [53, 36]),
        ).toEqual({ mode: 'mixed', basis: 'entries' });
        expect(
            resolveDentition(dentition({ suggested: 'primary' }), []),
        ).toEqual({ mode: 'primary', basis: 'age' });
        expect(resolveDentition(null, [55])).toEqual({
            mode: 'primary',
            basis: 'entries',
        });
        expect(resolveDentition(null, [])).toEqual({
            mode: 'permanent',
            basis: 'default',
        });
    });
});
