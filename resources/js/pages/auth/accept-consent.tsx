import { Form, Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import ConsentTextBody from '@/components/consents/consent-text-body';
import InputError from '@/components/input-error';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatLongDate } from '@/lib/format-date';
import { logout } from '@/routes';
import { store } from '@/routes/consent';

type Props = {
    consentText: {
        id: number;
        title: string;
        body: string;
        version: number;
        published_at: string | null;
    };
    hasPreviousConsent: boolean;
};

/**
 * Kontrak [D-64, domains/01-auth-account/backend.md §2, §7]: `errors.consent_accepted` = centang wajib;
 * `errors.consent_text_id` = versi basi. Teks halaman D-65.
 */
export default function AcceptConsent({
    consentText,
    hasPreviousConsent,
}: Props) {
    const { clinicTimezone } = usePage().props;
    const [accepted, setAccepted] = useState(false);
    const publishedDate = consentText.published_at
        ? formatLongDate(consentText.published_at, clinicTimezone)
        : null;

    return (
        <>
            <Head title="Persetujuan data" />

            <Form
                {...store.form()}
                disableWhileProcessing
                className="flex flex-col gap-6"
            >
                {({ processing, errors }) => (
                    <>
                        <FocusConsentError
                            error={errors.consent_accepted}
                            processing={processing}
                        />
                        <div className="grid gap-4">
                            {hasPreviousConsent && (
                                <Alert variant="info">
                                    <AlertDescription>
                                        {publishedDate
                                            ? `Teks persetujuan diperbarui pada ${publishedDate}.`
                                            : 'Teks persetujuan telah diperbarui.'}
                                    </AlertDescription>
                                </Alert>
                            )}

                            {errors.consent_text_id && (
                                <Alert variant="danger">
                                    <AlertDescription>
                                        {errors.consent_text_id}
                                    </AlertDescription>
                                </Alert>
                            )}

                            <input
                                type="hidden"
                                name="consent_text_id"
                                value={consentText.id}
                            />

                            <div className="grid gap-1">
                                <h2
                                    data-test="consent-title"
                                    className="text-lg font-semibold"
                                >
                                    {consentText.title}
                                </h2>
                                <p
                                    data-test="consent-meta"
                                    className="text-sm text-muted-foreground"
                                >
                                    Versi {consentText.version}
                                    {publishedDate &&
                                        ` · Berlaku sejak ${publishedDate}`}
                                </p>
                            </div>

                            <div
                                data-test="consent-body"
                                tabIndex={0}
                                aria-label={consentText.title}
                                className="max-h-80 overflow-y-auto rounded-lg border border-border p-4 text-base text-foreground outline-hidden focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring focus-visible:outline-solid"
                            >
                                <ConsentTextBody
                                    body={consentText.body}
                                    className="max-w-prose"
                                />
                            </div>

                            <div className="grid gap-2">
                                <div className="flex items-start gap-3">
                                    <Checkbox
                                        id="consent_accepted"
                                        name="consent_accepted"
                                        value="1"
                                        checked={accepted}
                                        onCheckedChange={(checked) =>
                                            setAccepted(checked === true)
                                        }
                                        className="mt-0.5"
                                        aria-invalid={
                                            errors.consent_accepted
                                                ? true
                                                : undefined
                                        }
                                        aria-describedby={
                                            errors.consent_accepted
                                                ? 'consent_accepted-error'
                                                : undefined
                                        }
                                    />
                                    <Label
                                        htmlFor="consent_accepted"
                                        className="block text-sm leading-normal font-normal"
                                    >
                                        Saya telah membaca dan menyetujui
                                    </Label>
                                </div>
                                <InputError
                                    id="consent_accepted-error"
                                    message={errors.consent_accepted}
                                />
                            </div>

                            <div className="mt-2 grid gap-2">
                                <Button
                                    type="submit"
                                    className="w-full"
                                    disabled={!accepted || processing}
                                    aria-describedby={
                                        accepted
                                            ? undefined
                                            : 'consent-submit-help'
                                    }
                                    data-test="accept-consent-button"
                                >
                                    {processing && <Spinner />}
                                    Setuju dan lanjutkan
                                </Button>
                                {!accepted && (
                                    <p
                                        id="consent-submit-help"
                                        className="text-center text-sm text-muted-foreground"
                                    >
                                        Centang persetujuan di atas untuk
                                        melanjutkan.
                                    </p>
                                )}
                            </div>
                        </div>
                    </>
                )}
            </Form>

            <div className="text-center text-sm">
                <Link
                    href={logout()}
                    as="button"
                    onClick={() => router.flushAll()}
                    className="rounded-sm text-muted-foreground underline underline-offset-4 outline-hidden hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring focus-visible:outline-solid"
                    data-test="consent-logout-button"
                >
                    Keluar
                </Link>
            </div>
        </>
    );
}

/** Setelah submit gagal, fokus pindah ke centang (design/04-components/01-buttons-forms.md §5); menunggu form selesai memproses. */
function FocusConsentError({
    error,
    processing,
}: {
    error: string | undefined;
    processing: boolean;
}) {
    useEffect(() => {
        if (!processing && error) {
            document.getElementById('consent_accepted')?.focus();
        }
    }, [error, processing]);

    return null;
}

AcceptConsent.layout = {
    title: 'Persetujuan data',
};
