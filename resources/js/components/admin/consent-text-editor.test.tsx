import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { ConsentTextEditor } from '@/components/admin/consent-text-editor';

const mocks = vi.hoisted(() => ({
    errors: {} as Record<string, string>,
    processing: false,
    formProps: null as null | Record<string, unknown>,
}));

vi.mock('@inertiajs/react', () => ({
    Form: ({
        children,
        ...props
    }: {
        children: (state: {
            processing: boolean;
            errors: Record<string, string>;
        }) => ReactNode;
    }) => {
        mocks.formProps = props;

        return (
            <form data-test="form">
                {children({
                    processing: mocks.processing,
                    errors: mocks.errors,
                })}
            </form>
        );
    },
}));

// Harapan: kontrak D-216 (a) (`POST /admin/consent-texts` body {consent_type, title, body}; galat key `consent_type`/
// `title`/`body`), design/04-components/01-buttons-forms.md §3, §5 (label di atas field, galat di bawah field + `aria-invalid` + `aria-describedby`, fokus ke
// galat pertama, textarea 16px), §1 (nonaktif harus ada alasan terlihat), §2.2 (tombol utama di bawah form) dan keputusan
// D-217 (b)/(d): Alert info immutable, label "Judul" + "Isi teks", bantuan format, tombol utama "Simpan sebagai versi
// baru" NONAKTIF + bantuan "Ubah judul atau isi untuk menyimpan versi baru." selama judul/isi sama dengan versi dibuka.
afterEach(() => {
    cleanup();
    mocks.errors = {};
    mocks.processing = false;
    mocks.formProps = null;
});

function renderEditor(
    overrides: Partial<React.ComponentProps<typeof ConsentTextEditor>> = {},
) {
    const onTitleChange = vi.fn();
    const onBodyChange = vi.fn();

    render(
        <ConsentTextEditor
            consentType="privacy_notice"
            title="Judul Awal"
            body={'Isi awal.\n\n1. Satu'}
            changed
            onTitleChange={onTitleChange}
            onBodyChange={onBodyChange}
            {...overrides}
        />,
    );

    return { onTitleChange, onBodyChange };
}

describe('ConsentTextEditor (D-217 b, d)', () => {
    it('Alert info immutable, label Judul dan Isi teks terisi, bantuan format, dan jenis tersembunyi', () => {
        const { container } = render(
            <ConsentTextEditor
                consentType="privacy_notice"
                title="Judul Awal"
                body={'Isi awal.\n\n1. Satu'}
                changed
                onTitleChange={() => {}}
                onBodyChange={() => {}}
            />,
        );

        expect(
            screen.getByText(
                'Versi yang sudah tersimpan tidak dapat diubah. Perubahan di bawah disimpan sebagai versi baru dan berlaku setelah Anda mengaktifkannya.',
            ),
        ).not.toBeNull();
        expect((screen.getByLabelText('Judul') as HTMLInputElement).value).toBe(
            'Judul Awal',
        );
        const body = screen.getByLabelText('Isi teks') as HTMLTextAreaElement;
        expect(body.value).toBe('Isi awal.\n\n1. Satu');
        expect(body.getAttribute('name')).toBe('body');
        expect(
            screen.getByText(
                'Format sederhana: pisahkan paragraf dengan baris kosong, awali baris dengan 1. untuk daftar bernomor, dan tulis **tebal** dengan dua tanda bintang.',
            ),
        ).not.toBeNull();
        expect(
            container
                .querySelector('input[name="consent_type"]')
                ?.getAttribute('value'),
        ).toBe('privacy_notice');
        expect(container.querySelector('input[name="title"]')).not.toBeNull();
    });

    it('mengetik memanggil onTitleChange/onBodyChange (pratinjau hidup dari state halaman)', () => {
        const { onTitleChange, onBodyChange } = renderEditor();

        fireEvent.change(screen.getByLabelText('Judul'), {
            target: { value: 'Judul Baru' },
        });
        fireEvent.change(screen.getByLabelText('Isi teks'), {
            target: { value: 'Isi baru' },
        });

        expect(onTitleChange).toHaveBeenCalledWith('Judul Baru');
        expect(onBodyChange).toHaveBeenCalledWith('Isi baru');
    });

    it('ada perubahan: "Simpan sebagai versi baru" aktif tanpa bantuan nonaktif', () => {
        renderEditor({ changed: true });
        const save = screen.getByRole('button', {
            name: 'Simpan sebagai versi baru',
        }) as HTMLButtonElement;

        expect(save.disabled).toBe(false);
        expect(save.getAttribute('type')).toBe('submit');
        expect(save.getAttribute('data-test')).toBe('save-consent-text-button');
        expect(
            screen.queryByText(
                'Ubah judul atau isi untuk menyimpan versi baru.',
            ),
        ).toBeNull();
    });

    it('tanpa perubahan: tombol nonaktif dan alasannya terlihat serta terhubung lewat aria-describedby', () => {
        renderEditor({ changed: false });
        const save = screen.getByRole('button', {
            name: 'Simpan sebagai versi baru',
        }) as HTMLButtonElement;
        const help = screen.getByText(
            'Ubah judul atau isi untuk menyimpan versi baru.',
        );

        expect(save.disabled).toBe(true);
        expect(save.getAttribute('aria-describedby')).toBe(help.id);
        expect(help.className).toContain('text-muted-foreground');
    });

    it('galat title/body tampil di bawah field dengan aria-invalid dan aria-describedby; fokus ke galat pertama', () => {
        mocks.errors = {
            title: 'Judul wajib diisi.',
            body: 'Isi teks wajib diisi.',
        };
        renderEditor();
        const title = screen.getByLabelText('Judul');
        const body = screen.getByLabelText('Isi teks');

        expect(screen.getByText('Judul wajib diisi.').closest('p')?.id).toBe(
            'title-error',
        );
        expect(screen.getByText('Isi teks wajib diisi.').closest('p')?.id).toBe(
            'body-error',
        );
        expect(title.getAttribute('aria-invalid')).toBe('true');
        expect(title.getAttribute('aria-describedby')).toBe('title-error');
        expect(body.getAttribute('aria-invalid')).toBe('true');
        expect(body.getAttribute('aria-describedby')).toBe('body-error');
        expect(document.activeElement).toBe(title);
    });

    it('hanya galat isi: fokus ke Isi teks; galat consent_type tampil sebagai alert danger', () => {
        mocks.errors = {
            body: 'Isi teks tidak boleh lebih dari 20000 karakter.',
            consent_type: 'Jenis persetujuan tidak dikenal.',
        };
        renderEditor();

        expect(document.activeElement).toBe(screen.getByLabelText('Isi teks'));
        expect(screen.getByRole('alert').textContent).toContain(
            'Jenis persetujuan tidak dikenal.',
        );
    });

    it('form mengirim POST ke store (wayfinder) dengan scroll terjaga', () => {
        renderEditor();

        expect(mocks.formProps).toMatchObject({
            action: '/admin/consent-texts',
            method: 'post',
            options: { preserveScroll: true },
        });
    });
});
