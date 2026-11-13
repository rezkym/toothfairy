import { Form } from '@inertiajs/react';
import {
    CONTROL_SIZE,
    errorProps,
    FocusFirstError,
} from '@/components/form-sheet';
import InputError from '@/components/input-error';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { store } from '@/routes/admin/consent-texts';

const FIELDS = ['title', 'body'];

/**
 * Editor draf versi baru (design/06 §5, teks D-217 b/d): isian Judul + Isi teks (terkendali; keadaannya dimiliki halaman
 * agar pratinjau berubah saat mengetik) dan satu tombol utama "Simpan sebagai versi baru". Versi yang dibuka tidak pernah
 * diubah (immutable, D-216): `POST /admin/consent-texts` selalu membuat versi baru. Tombol nonaktif + alasan terlihat
 * selama judul dan isi sama dengan versi yang dibuka (`changed` = false). Galat `title`/`body` di bawah field
 * (design/04 §2.1) dan `consent_type` sebagai alert.
 */
export function ConsentTextEditor({
    consentType,
    title,
    body,
    changed,
    onTitleChange,
    onBodyChange,
}: {
    consentType: string;
    title: string;
    body: string;
    changed: boolean;
    onTitleChange: (value: string) => void;
    onBodyChange: (value: string) => void;
}) {
    return (
        <Form
            {...store.form()}
            options={{ preserveScroll: true }}
            data-test="consent-text-editor"
            className="grid gap-4"
        >
            {({ processing, errors }) => (
                <>
                    <FocusFirstError
                        errors={errors}
                        processing={processing}
                        fields={FIELDS}
                    />

                    <Alert variant="info">
                        <AlertDescription>
                            Versi yang sudah tersimpan tidak dapat diubah.
                            Perubahan di bawah disimpan sebagai versi baru dan
                            berlaku setelah Anda mengaktifkannya.
                        </AlertDescription>
                    </Alert>

                    {errors.consent_type && (
                        <Alert variant="danger">
                            <AlertDescription>
                                {errors.consent_type}
                            </AlertDescription>
                        </Alert>
                    )}

                    <input
                        type="hidden"
                        name="consent_type"
                        value={consentType}
                    />

                    <div className="grid gap-2">
                        <Label htmlFor="title">Judul</Label>
                        <Input
                            id="title"
                            name="title"
                            autoComplete="off"
                            value={title}
                            onChange={(event) =>
                                onTitleChange(event.target.value)
                            }
                            className={`${CONTROL_SIZE} bg-card`}
                            {...errorProps(errors, 'title')}
                        />
                        <InputError id="title-error" message={errors.title} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="body">Isi teks</Label>
                        <Textarea
                            id="body"
                            name="body"
                            rows={16}
                            value={body}
                            onChange={(event) =>
                                onBodyChange(event.target.value)
                            }
                            {...errorProps(errors, 'body')}
                        />
                        <p className="text-sm text-muted-foreground">
                            Format sederhana: pisahkan paragraf dengan baris
                            kosong, awali baris dengan 1. untuk daftar bernomor,
                            dan tulis **tebal** dengan dua tanda bintang.
                        </p>
                        <InputError id="body-error" message={errors.body} />
                    </div>

                    <div className="grid gap-2 md:justify-items-end">
                        <Button
                            type="submit"
                            disabled={!changed || processing}
                            aria-describedby={
                                changed ? undefined : 'save-consent-help'
                            }
                            data-test="save-consent-text-button"
                            className={`${CONTROL_SIZE} w-full md:w-auto`}
                        >
                            {processing && <Spinner />}
                            Simpan sebagai versi baru
                        </Button>
                        {!changed && (
                            <p
                                id="save-consent-help"
                                className="text-sm text-muted-foreground"
                            >
                                Ubah judul atau isi untuk menyimpan versi baru.
                            </p>
                        )}
                    </div>
                </>
            )}
        </Form>
    );
}
