import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';
import { AuditLogScopeNote } from '@/components/admin/audit-log-scope-note';

afterEach(cleanup);

/** MT-T10.4-04, D-244 (5) Q4: kalimat penjelas hanya untuk Admin cabang (daftar lebih sempit dari Superadmin). */
describe('AuditLogScopeNote', () => {
    it('Admin cabang: menampilkan kalimat penjelas lingkup cabang', () => {
        render(<AuditLogScopeNote scoped />);

        expect(
            screen.getByText(
                'Menampilkan catatan yang berkaitan dengan cabang Anda.',
            ),
        ).not.toBeNull();
    });

    it('Superadmin dan pemegang non-Admin: tidak menampilkan apa pun', () => {
        const { container } = render(<AuditLogScopeNote scoped={false} />);

        expect(container.childElementCount).toBe(0);
    });
});
