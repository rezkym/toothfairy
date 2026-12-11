import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { MedicalFileUpload } from '@/components/medical-files/medical-file-upload';

type PostOptions = {
    forceFormData?: boolean;
    preserveScroll?: boolean;
    onStart?: () => void;
    onError?: (errors: Record<string, string>) => void;
    onSuccess?: () => void;
    onFinish?: () => void;
};

const { post } = vi.hoisted(() => ({ post: vi.fn() }));

vi.mock('@inertiajs/react', () => ({ router: { post } }));

// Harapan: domains/06-clinical-records/ui.md §2.2 `staff/visits/show` (unggah multi-file), kontrak D-184 (POST `staff.visits.files.store` body
// `files[]`, 422 key `files` / `files.N`), design/04-components/01-buttons-forms.md §1 (memuat: spinner, nonaktif) dan design/04-components/01-buttons-forms.md §5 (galat di bawah field,
// aria-invalid + aria-describedby, fokus ke field), teks D-187 (a)/(d).
afterEach(() => {
    cleanup();
    post.mockReset();
});

const HELP =
    'JPG, JPEG, PNG, atau PDF. Maksimal 10 MB per file. Bisa memilih beberapa file sekaligus.';
const NOTE =
    'Lampiran tidak dapat dihapus. Untuk mengganti, unggah file baru lalu sembunyikan yang lama.';

function files(): File[] {
    return [
        new File(['a'], 'rontgen.png', { type: 'image/png' }),
        new File(['b'], 'rujukan.pdf', { type: 'application/pdf' }),
    ];
}

function choose(input: HTMLElement, chosen: File[]) {
    fireEvent.change(input, { target: { files: chosen } });
}

function lastOptions(): PostOptions {
    return post.mock.calls.at(-1)?.[2] as PostOptions;
}

/** Elemen ber-`data-test` (pola Vitest proyek). */
function byTest(id: string): HTMLElement {
    const element = document.querySelector<HTMLElement>(`[data-test="${id}"]`);

    if (element === null) {
        throw new Error(`data-test="${id}" tidak ditemukan`);
    }

    return element;
}

describe('MedicalFileUpload (D-184, D-187 a/d)', () => {
    it('judul, label "File", input multi-file JPG/JPEG/PNG/PDF, teks bantuan + catatan penggantian; tombol nonaktif sebelum memilih', () => {
        render(<MedicalFileUpload visitId={12} />);

        expect(
            screen.getByRole('heading', { name: 'Unggah lampiran' }),
        ).toBeTruthy();

        const input = screen.getByLabelText('File') as HTMLInputElement;

        expect(input.type).toBe('file');
        expect(input.multiple).toBe(true);
        expect(input.accept).toBe('.jpg,.jpeg,.png,.pdf');
        expect(screen.getByText(HELP)).toBeTruthy();
        expect(screen.getByText(NOTE)).toBeTruthy();
        expect(input.getAttribute('aria-describedby')).toContain(
            screen.getByText(HELP).id,
        );

        const button = screen.getByRole('button', { name: 'Unggah lampiran' });

        expect((button as HTMLButtonElement).disabled).toBe(true);
    });

    it('memilih beberapa file lalu "Unggah lampiran" → POST files[] ke staff.visits.files.store (FormData, preserveScroll)', () => {
        render(<MedicalFileUpload visitId={12} />);
        const chosen = files();

        choose(screen.getByLabelText('File'), chosen);
        const button = screen.getByRole('button', { name: 'Unggah lampiran' });

        expect((button as HTMLButtonElement).disabled).toBe(false);
        fireEvent.click(button);

        expect(post).toHaveBeenCalledTimes(1);
        expect(post.mock.calls[0][0]).toBe('/staff/visits/12/files');
        expect(post.mock.calls[0][1]).toEqual({ files: chosen });
        expect(lastOptions().forceFormData).toBe(true);
        expect(lastOptions().preserveScroll).toBe(true);
    });

    it('selama mengunggah tombol nonaktif + spinner; sukses mengosongkan pilihan', () => {
        render(<MedicalFileUpload visitId={12} />);
        const input = screen.getByLabelText('File') as HTMLInputElement;

        choose(input, files());
        fireEvent.click(
            screen.getByRole('button', { name: 'Unggah lampiran' }),
        );
        act(() => lastOptions().onStart?.());

        const button = screen.getByRole('button', { name: 'Unggah lampiran' });

        expect((button as HTMLButtonElement).disabled).toBe(true);
        expect(button.querySelector('svg.animate-spin')).not.toBeNull();

        act(() => {
            lastOptions().onSuccess?.();
            lastOptions().onFinish?.();
        });

        expect(input.value).toBe('');
        expect(
            (
                screen.getByRole('button', {
                    name: 'Unggah lampiran',
                }) as HTMLButtonElement
            ).disabled,
        ).toBe(true);
    });

    it('galat 422 per file tampil di bawah field urut nomor file, aria-invalid + aria-describedby, fokus ke field, tanpa toast', () => {
        render(<MedicalFileUpload visitId={12} />);
        const input = screen.getByLabelText('File');

        choose(input, files());
        fireEvent.click(
            screen.getByRole('button', { name: 'Unggah lampiran' }),
        );
        act(() => {
            lastOptions().onError?.({
                'files.1': 'File ke-2 harus berupa JPG, JPEG, PNG, atau PDF.',
                'files.0': 'File ke-1 tidak boleh lebih dari 10 MB.',
            });
            lastOptions().onFinish?.();
        });

        const messages = [
            ...document.querySelectorAll<HTMLElement>(
                '[data-test="medical-file-upload-error"]',
            ),
        ];

        expect(messages.map((message) => message.textContent)).toEqual([
            'File ke-1 tidak boleh lebih dari 10 MB.',
            'File ke-2 harus berupa JPG, JPEG, PNG, atau PDF.',
        ]);
        expect(input.getAttribute('aria-invalid')).toBe('true');
        expect(input.getAttribute('aria-describedby')).toContain(
            'medical-file-upload-errors',
        );
        expect(document.activeElement).toBe(input);
    });

    it('galat key "files" (tanpa file) juga tampil', () => {
        render(<MedicalFileUpload visitId={12} />);

        choose(screen.getByLabelText('File'), files());
        fireEvent.click(
            screen.getByRole('button', { name: 'Unggah lampiran' }),
        );
        act(() =>
            lastOptions().onError?.({
                files: 'Pilih minimal satu file untuk diunggah.',
            }),
        );

        expect(byTest('medical-file-upload-error').textContent).toBe(
            'Pilih minimal satu file untuk diunggah.',
        );
    });
});
