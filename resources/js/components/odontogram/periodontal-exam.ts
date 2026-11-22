import type {
    OdontogramDetail,
    PeriodontalMeasurement,
} from '@/components/odontogram/periodontal-data';

/** Data pemeriksaan periodontal gigi ini: dasar kartu "Periodontal", angka di gigi, dan aksi membuka panel probing. */
export type PeriodontalExam = {
    detail: OdontogramDetail;
    /** Baris draf gigi ini. */
    measurements: PeriodontalMeasurement[];
    onOpen: () => void;
};
