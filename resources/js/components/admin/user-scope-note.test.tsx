import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';
import { UserScopeNote } from '@/components/admin/user-scope-note';

afterEach(cleanup);

/** MT-T10.4-03, D-242 butir 3c: kalimat lingkup hanya untuk Admin cabang (daftar lebih sempit dari Superadmin). */
describe('UserScopeNote', () => {
    it('Admin cabang: menampilkan kalimat lingkup', () => {
        render(<UserScopeNote scoped />);

        expect(
            screen.getByText(
                'Menampilkan akun dokter dan asisten di cabang Anda.',
            ),
        ).not.toBeNull();
    });

    it('Superadmin dan pemegang non-Admin: tidak menampilkan apa pun', () => {
        const { container } = render(<UserScopeNote scoped={false} />);

        expect(container.childElementCount).toBe(0);
    });
});
