import type { ReactNode } from 'react';

/**
 * Bagian Tindakan hanya-baca (domains/06-clinical-records/ui.md §3, D-1032): nama pilihan satu per baris lalu catatannya,
 * tanpa label tambahan; "—" hanya bila keduanya kosong. Nama berbobot medium sebagai daftar, catatan berbobot biasa.
 * `note` sudah dibentuk pemanggil (mis. dengan `ExpandableText`) dan `null` bila catatannya kosong.
 */
export function TreatmentSummary({
    names,
    note,
}: {
    names: string[];
    note: ReactNode;
}) {
    if (names.length === 0 && note === null) {
        return <p>—</p>;
    }

    return (
        <div className="grid min-w-0 gap-2 break-words">
            {names.length > 0 && (
                <ul className="grid gap-1 font-medium">
                    {names.map((name, index) => (
                        // Nama tindakan boleh sama (dua cabang), jadi urutan ikut menjadi kunci.
                        <li key={`${index}-${name}`}>{name}</li>
                    ))}
                </ul>
            )}
            {note}
        </div>
    );
}
