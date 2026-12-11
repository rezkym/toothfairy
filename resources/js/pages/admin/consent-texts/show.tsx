import { Head, setLayoutProps, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { ConsentTextActivate } from '@/components/admin/consent-text-activate';
import { ConsentTextEditor } from '@/components/admin/consent-text-editor';
import { ConsentTextPreview } from '@/components/admin/consent-text-preview';
import type { ConsentTextRow } from '@/components/admin/consent-text-table';
import { Badge } from '@/components/ui/badge';
import { formatDateTime } from '@/lib/format-date';
import { dashboard } from '@/routes';
import { index, show } from '@/routes/admin/consent-texts';

type ConsentTextDetail = ConsentTextRow & { body: string };

/** Props kontrak D-216 (domains/11-admin-settings/backend.md §5): `consentText` memuat `body`. */
type Props = {
    consentText: ConsentTextDetail;
    consentTypes: { value: string; label: string }[];
};

/**
 * Isi halaman. Di-`key` per versi oleh pemanggil agar draf (judul + isi) mulai dari versi yang dibuka setiap kali versi
 * berganti, termasuk setelah "Simpan sebagai versi baru" (redirect ke versi baru).
 */
function ConsentTextShowContent({
    consentText,
}: {
    consentText: ConsentTextDetail;
}) {
    const { clinicTimezone } = usePage().props;
    const [title, setTitle] = useState(consentText.title);
    const [body, setBody] = useState(consentText.body);
    const changed = title !== consentText.title || body !== consentText.body;

    return (
        <div className="space-y-6">
            <header
                data-test="consent-text-header"
                className="flex flex-col gap-4 md:flex-row md:items-start md:justify-between"
            >
                <div className="grid gap-2">
                    <div className="flex flex-wrap items-center gap-3">
                        {/* <1024px h1 ada di top bar (D-46); h1 ini hanya ≥1024px. */}
                        <h1 className="hidden text-2xl font-semibold lg:block">
                            {`Teks persetujuan versi ${consentText.version}`}
                        </h1>
                        <Badge
                            tone={consentText.is_active ? 'success' : 'neutral'}
                        >
                            {consentText.is_active ? 'Aktif' : 'Nonaktif'}
                        </Badge>
                    </div>
                    <p
                        data-test="consent-text-meta"
                        className="text-sm text-muted-foreground"
                    >
                        {`Dibuat ${formatDateTime(consentText.created_at, clinicTimezone)}`}
                        {consentText.published_at &&
                            ` · Diterbitkan ${formatDateTime(consentText.published_at, clinicTimezone)}`}
                    </p>
                </div>

                {!consentText.is_active && (
                    <ConsentTextActivate
                        id={consentText.id}
                        version={consentText.version}
                        disabled={changed}
                        previouslyPublished={consentText.published_at !== null}
                    />
                )}
            </header>

            <div className="grid gap-6 xl:grid-cols-2 xl:items-start">
                <div data-test="consent-editor-column">
                    <ConsentTextEditor
                        consentType={consentText.consent_type}
                        title={title}
                        body={body}
                        changed={changed}
                        onTitleChange={setTitle}
                        onBodyChange={setBody}
                    />
                </div>
                <div data-test="consent-preview-column">
                    <ConsentTextPreview title={title} body={body} />
                </div>
            </div>
        </div>
    );
}

/**
 * `admin/consent-texts/show` (domains/11-admin-settings/ui.md §2, OPS-09; teks D-217): editor draf versi baru dari versi yang dibuka, pratinjau
 * seperti yang dilihat pasien (dua kolom ≥1280px, bertumpuk di bawahnya), tombol utama "Simpan sebagai versi baru" dan
 * "Aktifkan" (dialog) untuk versi yang tidak aktif — termasuk rollback ke versi lama (D-216).
 */
export default function ConsentTextShow({ consentText }: Props) {
    // Breadcrumb "Beranda › Teks persetujuan › Versi n"; h1 <1024px di top bar = judul breadcrumb terakhir (D-46).
    setLayoutProps({
        breadcrumbs: [
            { title: 'Beranda', href: dashboard() },
            { title: 'Teks persetujuan', href: index() },
            {
                title: `Versi ${consentText.version}`,
                href: show(consentText.id),
            },
        ],
    });

    return (
        <>
            <Head title={`Teks persetujuan versi ${consentText.version}`} />

            <ConsentTextShowContent
                key={consentText.id}
                consentText={consentText}
            />
        </>
    );
}
