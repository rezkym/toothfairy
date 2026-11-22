import { toothInfo } from '@/components/odontogram/tooth-anatomy';
import type { ToothView } from '@/components/odontogram/tooth-anatomy';

/** Tiga tampak layar detail: bukal (atas), oklusal (tengah), lingual (bawah, dibalik); `cell` = sel grid CSS. */
export const DETAIL_VIEWS: { view: ToothView; flipY: boolean; cell: string }[] =
    [
        { view: 'buccal', flipY: false, cell: 'odo-cell-vb' },
        { view: 'occlusal', flipY: false, cell: 'odo-cell-vo' },
        { view: 'lingual', flipY: true, cell: 'odo-cell-vl' },
    ];

/** Nama tampak untuk gigi ini: depan bernama Insisal/Labial, belakang Oklusal/Bukal; lingual rahang atas = Palatal. */
export function viewCaption(tooth: number, view: ToothView): string {
    const info = toothInfo(tooth);

    if (view === 'occlusal') {
        return info.anterior ? 'Insisal' : 'Oklusal';
    }

    if (view === 'lingual') {
        return info.jaw === 'upper' ? 'Palatal' : 'Lingual';
    }

    return info.anterior ? 'Labial' : 'Bukal';
}
