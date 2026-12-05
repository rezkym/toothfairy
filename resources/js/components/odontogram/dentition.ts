import type { OdontogramMode } from '@/components/odontogram/odontogram-options';
import { toothInfo } from '@/components/odontogram/tooth-anatomy';

/** Props `odontogram_dentition` (OdontogramDentitionResource). */
export type OdontogramDentition = {
    /** Pilihan manual tersimpan per pasien; null = otomatis. */
    preference: OdontogramMode | null;
    /** Saran dari umur pada tanggal kunjungan; null = tanggal lahir kosong. */
    suggested: OdontogramMode | null;
    age_years: number | null;
    can: { update: boolean };
};

export type DentitionBasis = 'manual' | 'age' | 'entries' | 'default';

const isPrimary = (tooth: number) => toothInfo(tooth).primary;

function modeFor(
    needsPrimary: boolean,
    needsPermanent: boolean,
): OdontogramMode {
    if (needsPrimary && needsPermanent) {
        return 'mixed';
    }

    return needsPrimary ? 'primary' : 'permanent';
}

/**
 * Jenis gigi awal: pilihan manual menang; selain itu gabungan saran umur dan gigi yang sudah tercatat (gigi
 * susu persisten pada dewasa, molar permanen pada anak) sehingga tidak ada gigi tercatat yang tersembunyi; tanpa keduanya
 * Permanen.
 */
export function resolveDentition(
    dentition: OdontogramDentition | null | undefined,
    teeth: number[],
): { mode: OdontogramMode; basis: DentitionBasis } {
    if (dentition?.preference) {
        return { mode: dentition.preference, basis: 'manual' };
    }

    const suggested = dentition?.suggested ?? null;
    const needsPrimary =
        suggested === 'primary' ||
        suggested === 'mixed' ||
        teeth.some(isPrimary);
    const needsPermanent =
        suggested === 'permanent' ||
        suggested === 'mixed' ||
        teeth.some((tooth) => !isPrimary(tooth));

    if (!needsPrimary && !needsPermanent) {
        return { mode: 'permanent', basis: 'default' };
    }

    const mode = modeFor(needsPrimary, needsPermanent);

    return { mode, basis: suggested === mode ? 'age' : 'entries' };
}

/** Kalimat dasar pilihan di kepala grafik: "otomatis dari umur 8 tahun" / "dipilih manual". */
export function dentitionBasisText(
    basis: DentitionBasis,
    age: number | null,
): string {
    if (basis === 'manual') {
        return 'dipilih manual';
    }

    if (basis === 'age' && age !== null) {
        return `otomatis dari umur ${age} tahun`;
    }

    return basis === 'entries' ? 'otomatis dari gigi yang tercatat' : 'bawaan';
}
