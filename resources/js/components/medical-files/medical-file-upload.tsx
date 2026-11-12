import { router } from '@inertiajs/react';
import { Upload } from 'lucide-react';
import { useRef, useState } from 'react';

import MedicalFileController from '@/actions/App/Http/Controllers/Staff/MedicalFileController';
import { CONTROL_SIZE } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import {
    ACCEPTED_FILE_TYPES,
    UPLOAD_HELP,
} from '@/components/medical-files/medical-file';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';

const ERRORS_ID = 'medical-file-upload-errors';
const HELP_ID = 'medical-file-upload-help';
const NOTE_ID = 'medical-file-upload-note';

/** Pesan 422 unggah (D-184): key `files` lebih dulu, lalu `files.N` urut nomor file. */
function uploadErrors(errors: Record<string, string>): string[] {
    const order = (key: string) =>
        key === 'files' ? -1 : Number(key.slice('files.'.length));

    return Object.keys(errors)
        .filter((key) => key === 'files' || key.startsWith('files.'))
        .sort((a, b) => order(a) - order(b))
        .map((key) => errors[key]);
}

/**
 * Kartu "Unggah lampiran" tab Lampiran `staff/visits/show` (design/06 §4, FILE-01/02, D-184, D-187 a/d): input multi-file
 * berlabel + teks bantuan dari PRD FILE-01 + catatan penggantian (FILE-07); tombol utama nonaktif sampai ada file dipilih;
 * memuat = spinner + nonaktif (design/04 §1). Sukses: pilihan dikosongkan, toast + baris baru dari server. Galat 422
 * per file di bawah field + `aria-invalid` + fokus ke field (design/04 §2.1), tanpa toast. Tanpa drag-and-drop.
 */
export function MedicalFileUpload({ visitId }: { visitId: number }) {
    const input = useRef<HTMLInputElement>(null);
    const [files, setFiles] = useState<File[]>([]);
    const [errors, setErrors] = useState<string[]>([]);
    const [processing, setProcessing] = useState(false);

    function submit(event: React.FormEvent<HTMLFormElement>) {
        event.preventDefault();

        router.post(
            MedicalFileController.store.url(visitId),
            { files },
            {
                forceFormData: true,
                preserveScroll: true,
                onStart: () => {
                    setProcessing(true);
                    setErrors([]);
                },
                onSuccess: () => {
                    setFiles([]);

                    if (input.current !== null) {
                        input.current.value = '';
                    }
                },
                onError: (response) => {
                    setErrors(uploadErrors(response));
                    input.current?.focus();
                },
                onFinish: () => setProcessing(false),
            },
        );
    }

    const describedBy = [errors.length > 0 ? ERRORS_ID : null, HELP_ID, NOTE_ID]
        .filter((id) => id !== null)
        .join(' ');

    return (
        <section
            data-test="medical-file-upload"
            aria-labelledby="medical-file-upload-title"
            className="rounded-2xl border border-border bg-card p-4 md:p-5"
        >
            <h2
                id="medical-file-upload-title"
                className="text-base font-semibold"
            >
                Unggah lampiran
            </h2>

            <form onSubmit={submit} className="mt-4 grid gap-4">
                <div className="grid gap-2">
                    <Label htmlFor="medical-files">File</Label>
                    <Input
                        ref={input}
                        id="medical-files"
                        type="file"
                        multiple
                        accept={ACCEPTED_FILE_TYPES}
                        aria-invalid={errors.length > 0 || undefined}
                        aria-describedby={describedBy}
                        onChange={(event) =>
                            setFiles(Array.from(event.target.files ?? []))
                        }
                        className={`${CONTROL_SIZE} cursor-pointer rounded-lg bg-card py-1.5 file:mr-3 file:cursor-pointer`}
                    />
                    {errors.length > 0 && (
                        <div id={ERRORS_ID} className="grid gap-1">
                            {errors.map((message) => (
                                <InputError
                                    key={message}
                                    message={message}
                                    data-test="medical-file-upload-error"
                                />
                            ))}
                        </div>
                    )}
                    <p id={HELP_ID} className="text-sm text-muted-foreground">
                        {UPLOAD_HELP}
                    </p>
                    <p id={NOTE_ID} className="text-sm text-muted-foreground">
                        Lampiran tidak dapat dihapus. Untuk mengganti, unggah
                        file baru lalu sembunyikan yang lama.
                    </p>
                </div>

                <div className="flex md:justify-end">
                    <Button
                        type="submit"
                        disabled={files.length === 0 || processing}
                        data-test="medical-file-upload-button"
                        className={`${CONTROL_SIZE} w-full rounded-lg md:w-fit`}
                    >
                        {processing ? (
                            <Spinner aria-hidden />
                        ) : (
                            <Upload aria-hidden />
                        )}
                        Unggah lampiran
                    </Button>
                </div>
            </form>
        </section>
    );
}
