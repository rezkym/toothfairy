import ConsentTextBody from '@/components/consents/consent-text-body';

/**
 * Pratinjau teks persetujuan "seperti yang dilihat pasien" (design/06 §5, D-217 b). Isi dirender oleh komponen yang sama
 * dengan halaman pasien (`ConsentTextBody`, D-59); bingkainya meniru `auth/accept-consent` (D-65): kartu selebar 440px
 * (agar pemenggalan baris sama dengan kartu auth pasien), judul h2, meta, dan kotak isi bergulir `max-h-80` yang dapat
 * difokus keyboard. Meta "Versi baru" tanpa nomor (nomor versi berikutnya tidak ada di props) dan tanpa "Berlaku sejak".
 *
 * Temuan terbuka (D-217): bingkai ini duplikat kelas dari `pages/auth/accept-consent.tsx`; ekstraksi bersama di luar izin file
 * tiket ini.
 */
export function ConsentTextPreview({
    title,
    body,
}: {
    title: string;
    body: string;
}) {
    const heading = title.trim();

    return (
        <section
            data-test="consent-text-preview"
            aria-labelledby="consent-preview-heading"
            className="grid w-full max-w-110 gap-4"
        >
            <div className="grid gap-1">
                <h2
                    id="consent-preview-heading"
                    className="text-xl font-semibold"
                >
                    Pratinjau
                </h2>
                <p className="text-sm text-muted-foreground">
                    Tampilan untuk pasien. Berubah saat Anda mengetik.
                </p>
            </div>

            <div className="grid gap-4 rounded-2xl border border-border bg-card p-4 md:p-5">
                <div className="grid gap-1">
                    <h2
                        data-test="consent-preview-title"
                        className="text-lg font-semibold break-words"
                    >
                        {heading === '' ? (
                            <span className="text-muted-foreground">
                                Judul belum diisi
                            </span>
                        ) : (
                            title
                        )}
                    </h2>
                    <p className="text-sm text-muted-foreground">Versi baru</p>
                </div>

                <div
                    data-test="consent-preview-body"
                    tabIndex={0}
                    aria-label={heading === '' ? 'Isi teks' : heading}
                    className="max-h-80 overflow-y-auto rounded-lg border border-border p-4 text-base text-foreground outline-hidden focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring focus-visible:outline-solid"
                >
                    {body.trim() === '' ? (
                        <p className="text-muted-foreground">
                            Isi teks belum diisi.
                        </p>
                    ) : (
                        <ConsentTextBody body={body} className="max-w-prose" />
                    )}
                </div>
            </div>
        </section>
    );
}
